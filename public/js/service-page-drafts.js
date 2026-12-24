/* Browser recovery for the existing Service section form. No draft request reaches Laravel. */
document.addEventListener('DOMContentLoaded', () => {
    const form = document.getElementById('cms-page-form');
    if (!form?.dataset.draftRoute) return;

    const sections = document.getElementById('cms-sections');
    const status = document.getElementById('cms-draft-status');
    const recovery = document.getElementById('cms-draft-recovery');
    const recoveryMessage = document.getElementById('cms-draft-recovery-message');
    const restoreButton = document.getElementById('cms-restore-draft');
    const discardButton = document.getElementById('cms-discard-draft');
    const revisionInput = document.getElementById('cms-draft-revision');
    const finalSave = document.getElementById('cms-final-save');
    const addSection = document.getElementById('add-section');
    const editRegions = [...form.querySelectorAll(':scope > .card:not(.cms-draft-panel), :scope > .cms-section-toolbar, :scope > .cms-editor-layout')];
    const prefix = 'bridgeway:service-page-draft:v1';
    const scope = owner => `${prefix}:${form.dataset.draftUser}:${form.dataset.draftRoute}:${owner}`;
    const key = scope(form.dataset.draftOwner);
    const currentPreset = form.dataset.draftPreset || '';
    const restoreIntentKey = `${key}:restore-intent`;
    const savedRevision = form.dataset.draftSavedRevision;
    const writer = `${Date.now()}-${Math.random().toString(36).slice(2)}`;
    const ignored = new Set(['_token', '_method', 'add_section_type', 'draft_revision']);
    let activeBaseRevision = savedRevision;
    let seenRevision = null;
    let lastSavedSignature = null;
    let pending = null;
    let pendingMode = null;
    let suspended = false;
    let submitting = false;
    let timer;

    const cards = () => [...sections.querySelectorAll(':scope > .cms-section')];
    cards().forEach((card, index) => {
        const sectionKey = card.querySelector('input[name$="[id]"]')?.value || '';
        card.dataset.draftCard = form.dataset.draftOwner === 'new' ? `new:${index}` : sectionKey;
    });

    const originalPreset = draft => {
        if (form.dataset.draftOwner !== 'new' || !draft) return null;
        if (draft.preset === 'development' || draft.preset === '') return draft.preset;
        // Version 1 drafts made before presets were recorded still contain
        // positional card IDs. Extra IDs on the blank create form identify the
        // Development preset, the only preset using browser-local drafts.
        if (draft.preset === undefined && draft.snapshot?.cards?.some(id => !cards().some(card => card.dataset.draftCard === id))) {
            return 'development';
        }
        return null;
    };

    const read = storageKey => {
        try {
            const raw = localStorage.getItem(storageKey);
            if (!raw) return null;
            const draft = JSON.parse(raw);
            const content = draft?.snapshot;
            return draft?.version === 1 && draft.scope === storageKey && content
                && (draft.preset === undefined || draft.preset === '' || draft.preset === 'development')
                && Array.isArray(content.cards) && content.cards.length <= 80
                && new Set(content.cards).size === content.cards.length
                && Array.isArray(content.fields) && content.fields.length <= 5000
                && Array.isArray(content.repeaters) && content.repeaters.length <= 2000
                && content.repeaters.every(item => Number.isInteger(item.count) && item.count >= 0 && item.count <= 200)
                ? draft : null;
        } catch (_error) {
            return null;
        }
    };
    const dateLabel = value => new Date(value).toLocaleString();
    const setStatus = (message, tone = 'muted') => {
        status.className = `small mt-1 text-${tone}`;
        status.textContent = message;
    };
    const snapshot = () => ({
        cards: cards().map(card => card.dataset.draftCard),
        repeaters: [...sections.querySelectorAll('.cms-repeater[data-repeater-name]')].map(repeater => ({
            name: repeater.dataset.repeaterName,
            count: repeater.querySelectorAll(':scope > .cms-repeater-item').length,
        })),
        fields: [...form.querySelectorAll('input[name],textarea[name],select[name]')]
            .filter(field => !ignored.has(field.name) && field.type !== 'file')
            .map(field => ({
                name: field.name,
                type: field.type,
                value: field.multiple ? [...field.selectedOptions].map(option => option.value) : field.value,
                checked: field.type === 'checkbox' || field.type === 'radio' ? field.checked : undefined,
            })),
    });
    const signature = value => JSON.stringify(value);
    const baselineSignature = signature(snapshot());

    const showPending = (draft, mode) => {
        pending = draft;
        pendingMode = mode;
        recovery.hidden = false;
        editRegions.forEach(region => { region.inert = true; });
        if (mode === 'conflict') {
            recoveryMessage.textContent = draft
                ? `Another tab updated this browser draft at ${dateLabel(draft.updatedAt)}. Autosave is paused. Choose which version to keep.`
                : 'Another tab cleared this browser draft. Autosave is paused. Continue here to start a new draft.';
            restoreButton.hidden = !draft;
            restoreButton.textContent = 'Use latest draft';
            discardButton.textContent = 'Keep this tab';
        } else {
            const age = Date.now() - draft.updatedAt;
            const changed = draft.baseRevision !== savedRevision;
            const sourcePreset = originalPreset(draft);
            const reopen = sourcePreset !== null && sourcePreset !== currentPreset
                ? `Restore will reopen the ${sourcePreset === 'development' ? 'Development Template' : 'blank page builder'} first. ` : '';
            recoveryMessage.textContent = `Recoverable draft from ${dateLabel(draft.updatedAt)}. ${reopen}${changed ? 'The saved page changed since this draft began; review carefully after restoring. ' : ''}${age > 30 * 86400000 ? 'This draft is over 30 days old. ' : ''}Restore it or discard it before editing.`;
            restoreButton.hidden = false;
            restoreButton.textContent = 'Restore draft';
            discardButton.textContent = 'Discard draft';
        }
        setStatus('Autosave paused until you choose a draft version.', 'warning');
    };
    const clearPending = () => {
        pending = null;
        pendingMode = null;
        recovery.hidden = true;
        editRegions.forEach(region => { region.inert = false; });
    };

    // All mutations are synchronous, so visibilitychange/pagehide can checkpoint the full form.
    const persist = (force = false, takeover = false) => {
        if (suspended || submitting || (pendingMode && !takeover)) return false;
        const stored = read(key);
        if (!takeover && (stored?.revision || null) !== seenRevision) {
            showPending(stored, 'conflict');
            return false;
        }
        const current = snapshot();
        const currentSignature = signature(current);
        if (!force && currentSignature === lastSavedSignature) return true;
        if (!force && currentSignature === baselineSignature && activeBaseRevision === savedRevision) {
            if (stored?.revision === seenRevision) {
                try { localStorage.removeItem(key); } catch (_error) { /* storage may be disabled */ }
            }
            seenRevision = null;
            lastSavedSignature = null;
            setStatus('Current form matches the saved page; no draft is needed.');
            return true;
        }
        const draft = {
            version: 1,
            scope: key,
            preset: currentPreset,
            baseRevision: activeBaseRevision,
            revision: `${Date.now()}-${Math.random().toString(36).slice(2)}`,
            writer,
            updatedAt: Date.now(),
            snapshot: current,
        };
        try {
            localStorage.setItem(key, JSON.stringify(draft));
            seenRevision = draft.revision;
            lastSavedSignature = currentSignature;
            setStatus(`Draft saved in this browser at ${dateLabel(draft.updatedAt)}. The live page is unchanged.`, 'success');
            return true;
        } catch (_error) {
            setStatus('Could not save the draft in this browser. Check available browser storage before leaving this page.', 'danger');
            return false;
        }
    };
    const schedule = () => {
        if (suspended || submitting || pendingMode) return;
        clearTimeout(timer);
        setStatus('Unsaved edits; saving draft shortly...', 'warning');
        timer = setTimeout(() => persist(), 700);
    };

    const apply = draft => {
        const sourcePreset = originalPreset(draft);
        if (sourcePreset !== null && sourcePreset !== currentPreset) {
            const destination = new URL(window.location.href);
            if (sourcePreset) destination.searchParams.set('preset', sourcePreset);
            else destination.searchParams.delete('preset');
            try { sessionStorage.setItem(restoreIntentKey, draft.revision); } catch (_error) { /* recovery prompt remains */ }
            setStatus('Opening the original section structure for this draft...', 'info');
            window.location.assign(destination.href);
            return false;
        }
        const byId = new Map(cards().map(card => [card.dataset.draftCard, card]));
        if (draft.snapshot.cards.some(id => !byId.has(id))) {
            setStatus('This draft refers to sections no longer in the saved page. The draft was kept; restore requires the original section structure.', 'danger');
            return false;
        }
        suspended = true;
        try {
            draft.snapshot.cards.forEach(id => sections.append(byId.get(id)));
            cards().filter(card => !draft.snapshot.cards.includes(card.dataset.draftCard)).forEach(card => card.remove());
            window.cmsSectionEditor.renumberSections();

            // Parent repeaters are created first, exposing any nested repeaters below them.
            const repeaters = [...(draft.snapshot.repeaters || [])].sort((a, b) => a.name.split('[').length - b.name.split('[').length);
            let missing = 0;
            repeaters.forEach(saved => {
                const repeater = [...sections.querySelectorAll('.cms-repeater[data-repeater-name]')]
                    .find(element => element.dataset.repeaterName === saved.name);
                if (!repeater) { missing++; return; }
                const itemCount = () => repeater.querySelectorAll(':scope > .cms-repeater-item').length;
                const add = repeater.querySelector(':scope > .add-repeater-item');
                while (itemCount() < saved.count && add) {
                    const before = itemCount();
                    add.click();
                    if (itemCount() === before) break;
                }
                while (itemCount() > saved.count && itemCount() > 1) {
                    const last = [...repeater.querySelectorAll(':scope > .cms-repeater-item')].at(-1);
                    if (!last) break;
                    last.remove();
                }
                if (itemCount() !== saved.count) missing++;
            });

            const fieldMap = new Map();
            draft.snapshot.fields.forEach(field => {
                const id = `${field.name}\u0000${field.type}`;
                if (!fieldMap.has(id)) fieldMap.set(id, []);
                fieldMap.get(id).push(field);
            });
            [...form.querySelectorAll('input[name],textarea[name],select[name]')].forEach(field => {
                if (ignored.has(field.name) || field.type === 'file') return;
                const saved = fieldMap.get(`${field.name}\u0000${field.type}`)?.shift();
                if (!saved) { missing++; return; }
                if (field.type === 'checkbox' || field.type === 'radio') field.checked = !!saved.checked;
                else if (field.multiple && Array.isArray(saved.value)) [...field.options].forEach(option => { option.selected = saved.value.includes(option.value); });
                else field.value = saved.value;
            });
            form.querySelectorAll('.js-cms-img-src,.js-cms-scalar-input').forEach(field => field.dispatchEvent(new Event('input', { bubbles: true })));
            window.cmsSectionEditor.syncPlacement();
            activeBaseRevision = draft.baseRevision;
            seenRevision = draft.revision;
            lastSavedSignature = signature(snapshot());
            const warning = draft.baseRevision !== savedRevision ? ' The saved page changed since this draft began; review every section before saving.' : '';
            if (missing) {
                showPending(draft, 'conflict');
                restoreButton.hidden = true;
                discardButton.textContent = 'Continue with matched fields';
                recoveryMessage.textContent = `${missing} draft field(s) could not be matched to the current form. The original draft is still stored. Continue only after reviewing the recovered fields.`;
                setStatus('Draft restoration was partial; autosave is paused.', 'warning');
            } else {
                clearPending();
                setStatus(`Draft restored from ${dateLabel(draft.updatedAt)}. The live page is unchanged.${warning}`, 'success');
            }
            return true;
        } finally {
            suspended = false;
        }
    };

    // Only the exact draft revision submitted in a successful Laravel transaction is removed.
    if (form.dataset.draftCommitRoute === form.dataset.draftRoute && form.dataset.draftCommitRevision) {
        const committedKey = scope(form.dataset.draftCommitOwner);
        const committed = read(committedKey);
        if (committed?.revision === form.dataset.draftCommitRevision) {
            try { localStorage.removeItem(committedKey); } catch (_error) { /* draft stays recoverable */ }
        }
    }

    const existing = read(key);
    let restoreIntent = null;
    try {
        restoreIntent = sessionStorage.getItem(restoreIntentKey);
        sessionStorage.removeItem(restoreIntentKey);
    } catch (_error) { /* the recovery prompt still works without session storage */ }
    if (existing && signature(existing.snapshot) === baselineSignature && existing.baseRevision === savedRevision) {
        try { localStorage.removeItem(key); } catch (_error) { /* harmless duplicate */ }
        setStatus('Current form matches the saved page; no draft is needed.');
    } else if (existing && form.dataset.draftValidationErrors === '1' && revisionInput.value === existing.revision) {
        seenRevision = existing.revision;
        activeBaseRevision = existing.baseRevision;
        lastSavedSignature = signature(existing.snapshot);
        setStatus('Validation returned your edits to the form. The browser draft remains saved.', 'warning');
        schedule();
    } else if (existing && restoreIntent === existing.revision) {
        showPending(existing, 'recovery');
        apply(existing);
    } else if (existing) {
        showPending(existing, 'recovery');
    } else {
        setStatus(form.dataset.draftOwner === 'new' ? 'No draft yet. Edits will be saved in this browser.' : 'Saved page loaded. Edits will be saved in this browser.');
        if (form.dataset.draftValidationErrors === '1') persist(true);
    }

    restoreButton.addEventListener('click', () => {
        const latest = read(key);
        if (!latest) { showPending(null, 'conflict'); return; }
        apply(latest);
    });
    discardButton.addEventListener('click', () => {
        if (pendingMode === 'conflict') {
            clearPending();
            seenRevision = read(key)?.revision || null;
            persist(true, true);
            return;
        }
        const latest = read(key);
        if (latest?.revision !== pending?.revision) { showPending(latest, 'conflict'); return; }
        try { localStorage.removeItem(key); } catch (_error) {
            setStatus('Could not discard this browser draft.', 'danger');
            return;
        }
        seenRevision = null;
        activeBaseRevision = savedRevision;
        lastSavedSignature = null;
        clearPending();
        setStatus('Draft discarded. The saved page is still unchanged.');
        persist();
    });
    document.getElementById('cms-save-draft').addEventListener('click', () => {
        if (pendingMode) { setStatus('Choose which draft to use before saving a new one.', 'warning'); return; }
        clearTimeout(timer);
        persist(true);
    });
    form.addEventListener('input', schedule);
    form.addEventListener('change', schedule);
    sections.addEventListener('click', event => {
        if (event.target.closest('.remove-section,.move-section-up,.move-section-down,.add-repeater-item,.remove-repeater-item')) setTimeout(schedule, 0);
    });
    const observer = new MutationObserver(() => schedule());
    observer.observe(sections, { childList: true, subtree: true });
    form.addEventListener('submit', event => {
        if (submitting || pendingMode) {
            event.preventDefault();
            setStatus(pendingMode ? 'Restore or discard the draft before saving this page.' : 'This page is already being submitted.', 'warning');
            return;
        }
        if (activeBaseRevision !== savedRevision && !window.confirm('The saved page changed after this draft began. Review the restored sections before replacing the saved page. Save anyway?')) {
            event.preventDefault();
            return;
        }
        clearTimeout(timer);
        const saved = persist(true);
        revisionInput.value = saved ? seenRevision || '' : '';
        submitting = true;
        finalSave.disabled = true;
        addSection.disabled = true;
    });
    document.addEventListener('visibilitychange', () => { if (document.visibilityState === 'hidden') persist(); });
    window.addEventListener('pagehide', () => persist());
    window.addEventListener('storage', event => {
        if (event.key !== key || submitting) return;
        const latest = read(key);
        if ((latest?.revision || null) !== seenRevision) showPending(latest, 'conflict');
    });
    setInterval(() => persist(), 10000);
});
