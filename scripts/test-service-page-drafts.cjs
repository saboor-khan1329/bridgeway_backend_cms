// Browser regression for the real section-editor script and local draft script.
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const { chromium } = require('playwright-core');

const backend = path.resolve(__dirname, '..');
const blade = fs.readFileSync(path.join(backend, 'resources/views/admin/section-pages/form.blade.php'), 'utf8');
const editorScript = blade.match(/@push\('scripts'\)\s*<script>([\s\S]*?)<\/script>/)?.[1];
assert(editorScript, 'Could not find the shared editor script');
const draftsScript = fs.readFileSync(path.join(backend, 'public/js/service-page-drafts.js'), 'utf8');
const browsers = [
    process.env.PLAYWRIGHT_CHROMIUM_EXECUTABLE_PATH,
    'C:\\Program Files\\Google\\Chrome\\Application\\chrome.exe',
    'C:\\Program Files (x86)\\Microsoft\\Edge\\Application\\msedge.exe',
    '/usr/bin/google-chrome', '/usr/bin/chromium',
];
const executablePath = browsers.find(candidate => candidate && fs.existsSync(candidate));
assert(executablePath, 'Set PLAYWRIGHT_CHROMIUM_EXECUTABLE_PATH to a Chrome/Chromium executable');

const origin = 'http://127.0.0.1:31337';
const draftKey = owner => `bridgeway:service-page-draft:v1:7:admin.service-pages:${owner}`;
const card = (index, type, id, value) => `
<div class="cms-section" data-section-type="${type}">
  <div class="cms-section-header"><button type="button" class="cms-section-toggle" aria-expanded="false" aria-controls="cms-section-body-${index}"><span class="cms-section-position">${index + 1}</span><span class="cms-section-heading"><strong>${type}</strong><small class="cms-section-key-label">${id}</small></span></button>
  <button type="button" class="move-section-up">Up</button><button type="button" class="move-section-down">Down</button><button type="button" class="remove-section">Remove</button></div>
  <div class="cms-section-body" id="cms-section-body-${index}" hidden>
    <input type="hidden" name="sections[${index}][type]" value="${type}">
    <input name="sections[${index}][id]" value="${id}" required>
    <input type="hidden" name="sections[${index}][enabled]" value="0"><input type="checkbox" name="sections[${index}][enabled]" value="1" checked>
    <fieldset class="cms-repeater" data-repeater-name="sections[${index}][data][items]">
      <div class="cms-repeater-item"><button type="button" class="remove-repeater-item">Remove row</button><input name="sections[${index}][data][items][0][title]" value="${value}"></div>
      <button type="button" class="add-repeater-item">Add row</button>
    </fieldset>
    <div class="js-cms-scalar-image-group"><input class="js-cms-scalar-input" name="sections[${index}][data][image]" value=""><div class="js-cms-scalar-preview-wrap"><img class="js-cms-scalar-preview"></div></div>
  </div>
</div>`;
const html = ({ owner = '12', savedRevision = 'server-1', commitOwner = '', commitRevision = '', title = 'Published title', preset = '' } = {}) => `<!doctype html><html><body>
<form id="cms-page-form" action="${origin}/save" method="POST" data-draft-user="7" data-draft-route="admin.service-pages" data-draft-owner="${owner}" data-draft-preset="${preset}" data-draft-saved-revision="${savedRevision}" data-draft-validation-errors="0" data-draft-commit-route="${commitRevision ? 'admin.service-pages' : ''}" data-draft-commit-owner="${commitOwner}" data-draft-commit-revision="${commitRevision}">
  <input type="hidden" name="_token" value="csrf"><input type="hidden" name="draft_revision" id="cms-draft-revision"><input type="hidden" name="add_section_type" id="add-section-type">
  <div id="cms-draft-status"></div><div id="cms-draft-recovery" hidden><p id="cms-draft-recovery-message"></p><button type="button" id="cms-restore-draft">Restore</button><button type="button" id="cms-discard-draft">Discard</button></div><button type="button" id="cms-save-draft">Save draft now</button>
  <div class="card"><input name="title" value="${title}" required><input name="slug" value="example-service" required></div>
  <div class="cms-section-toolbar"><select id="section-type-picker"><option value="serviceHero">Hero</option></select><button type="button" id="add-section">Add section</button></div>
  <div class="cms-editor-layout"><div id="cms-sections">${card(0, 'serviceHero', 'hero', 'First')}${owner === 'new' && preset !== 'development' ? '' : card(1, 'serFaq', 'faq', 'Second')}</div><ol id="cms-placement-list"></ol></div><div class="card"><button id="cms-final-save">Save page</button></div>
</form>
<script>${editorScript}</script><script src="${origin}/js/service-page-drafts.js"></script></body></html>`;

(async () => {
    const browser = await chromium.launch({ executablePath, headless: true });
    try {
        const context = await browser.newContext();
        let submittedRevision = '';
        await context.route(`${origin}/**`, route => {
            const request = route.request();
            const pathname = new URL(request.url()).pathname;
            if (pathname === '/js/service-page-drafts.js') return route.fulfill({ contentType: 'application/javascript', body: draftsScript });
            if (pathname === '/save') {
                const body = new URLSearchParams(request.postData() || '');
                submittedRevision = body.get('draft_revision') || '';
                return route.fulfill({ contentType: 'text/html', body: html({ savedRevision: 'server-2', commitOwner: '12', commitRevision: submittedRevision, title: body.get('title') || '' }) });
            }
            return route.fulfill({ contentType: 'text/html', body: html() });
        });

        const page = await context.newPage();
        await page.goto(`${origin}/editor`);
        await page.locator('input[name="title"]').fill('Unpublished edit');
        await page.locator('.cms-section').first().locator('.cms-section-toggle').click();
        await page.locator('.cms-section').first().locator('.add-repeater-item').click();
        await page.locator('input[name="sections[0][data][items][1][title]"]').fill('Nested draft row');
        await page.locator('input[name="sections[0][data][image]"]').fill('/storage/recovered-image.webp');
        await page.locator('.cms-section').last().locator('.move-section-up').click();
        await page.waitForFunction(key => {
            const draft = JSON.parse(localStorage.getItem(key) || 'null');
            return draft?.snapshot.cards[0] === 'faq' && draft.snapshot.fields.some(field => field.value === 'Nested draft row');
        }, draftKey('12'));
        const firstDraft = await page.evaluate(key => JSON.parse(localStorage.getItem(key)), draftKey('12'));
        assert.deepEqual(firstDraft.snapshot.cards, ['faq', 'hero']);
        assert(firstDraft.snapshot.fields.some(field => field.value === 'Nested draft row'));

        await page.reload();
        assert.equal(await page.locator('#cms-draft-recovery').isVisible(), true);
        assert.equal(await page.locator('.cms-editor-layout').getAttribute('inert'), '');
        assert.equal(await page.locator('input[name="title"]').inputValue(), 'Published title');
        await page.locator('#cms-restore-draft').click();
        assert.equal(await page.locator('input[name="title"]').inputValue(), 'Unpublished edit');
        assert.equal(await page.locator('.cms-section').first().getAttribute('data-draft-card'), 'faq');
        assert.equal(await page.locator('.cms-section').last().locator('.cms-repeater-item').count(), 2);
        assert.equal(await page.locator('input[name="sections[1][data][items][1][title]"]').inputValue(), 'Nested draft row');
        assert.equal(await page.locator('input[name="sections[1][data][image]"]').inputValue(), '/storage/recovered-image.webp');
        assert((await page.locator('.cms-section').last().locator('.js-cms-scalar-preview').getAttribute('src')).includes('recovered-image.webp'));

        const otherTab = await context.newPage();
        await otherTab.goto(`${origin}/editor`);
        await otherTab.locator('#cms-restore-draft').click();
        await page.locator('input[name="title"]').fill('Edited again in first tab');
        await otherTab.waitForFunction(() => document.getElementById('cms-draft-recovery').hidden === false);
        assert((await otherTab.locator('#cms-draft-recovery-message').textContent()).includes('Another tab updated'));
        await otherTab.locator('#cms-restore-draft').click();
        assert.equal(await otherTab.locator('input[name="title"]').inputValue(), 'Edited again in first tab');
        await otherTab.close();

        await page.evaluate(key => {
            const draft = JSON.parse(localStorage.getItem(key));
            draft.baseRevision = 'older-server-version';
            localStorage.setItem(key, JSON.stringify(draft));
        }, draftKey('12'));
        await page.reload();
        assert((await page.locator('#cms-draft-recovery-message').textContent()).includes('saved page changed'));
        await page.locator('#cms-restore-draft').click();
        page.on('dialog', dialog => dialog.accept());

        await page.locator('#cms-final-save').click();
        await page.waitForURL(`${origin}/save`);
        assert(submittedRevision, 'Normal save did not submit the saved draft revision');
        assert.equal(await page.evaluate(key => localStorage.getItem(key), draftKey('12')), null);

        const create = await context.newPage();
        await context.unroute(`${origin}/**`);
        await context.route(`${origin}/**`, route => {
            const request = route.request();
            const pathname = new URL(request.url()).pathname;
            if (pathname.endsWith('.js')) return route.fulfill({ contentType: 'application/javascript', body: draftsScript });
            if (pathname === '/save') {
                const body = new URLSearchParams(request.postData() || '');
                return route.fulfill({ contentType: 'text/html', body: html({ owner: '42', savedRevision: 'created-server-page', commitOwner: 'new', commitRevision: body.get('draft_revision') || '', title: body.get('title') || '' }) });
            }
            return route.fulfill({ contentType: 'text/html', body: html({ owner: 'new', preset: new URL(request.url()).searchParams.get('preset') || '' }) });
        });
        await create.goto(`${origin}/editor-new`);
        await create.locator('input[name="title"]').fill('Brand new unsaved service');
        await create.waitForFunction(key => !!localStorage.getItem(key), draftKey('new'));
        await create.reload();
        await create.locator('#cms-restore-draft').click();
        assert.equal(await create.locator('input[name="title"]').inputValue(), 'Brand new unsaved service');
        await create.locator('#cms-save-draft').click();
        await create.reload();
        await create.locator('#cms-discard-draft').click();
        assert.equal(await create.evaluate(key => localStorage.getItem(key), draftKey('new')), null);
        await create.locator('input[name="title"]').fill('Created service page');
        await create.waitForFunction(key => !!localStorage.getItem(key), draftKey('new'));
        await create.locator('#cms-final-save').click();
        await create.waitForURL(`${origin}/save`);
        assert.equal(await create.evaluate(key => localStorage.getItem(key), draftKey('new')), null);
        assert.equal(await create.locator('#cms-page-form').getAttribute('data-draft-owner'), '42');

        // A draft made on the preset must recover when the admin returns via
        // the plain Add New URL. Existing v1 drafts have no preset marker.
        const presetPage = await context.newPage();
        await presetPage.goto(`${origin}/editor-new?preset=development`);
        await presetPage.locator('input[name="title"]').fill('Unpublished preset page');
        await presetPage.locator('.cms-section').last().locator('.cms-section-toggle').click();
        await presetPage.locator('input[name="sections[1][data][items][0][title]"]').fill('Second section content');
        await presetPage.locator('#cms-save-draft').click();
        const storedPreset = await presetPage.evaluate(key => {
            const draft = JSON.parse(localStorage.getItem(key));
            const preset = draft.preset;
            delete draft.preset;
            localStorage.setItem(key, JSON.stringify(draft));
            return preset;
        }, draftKey('new'));
        assert.equal(storedPreset, 'development');
        await presetPage.goto(`${origin}/editor-new`);
        assert((await presetPage.locator('#cms-draft-recovery-message').textContent()).includes('Development Template'));
        await presetPage.locator('#cms-restore-draft').click();
        await presetPage.waitForURL(`${origin}/editor-new?preset=development`);
        await presetPage.waitForFunction(() => document.getElementById('cms-draft-recovery').hidden);
        assert.equal(await presetPage.locator('.cms-section').count(), 2);
        assert.equal(await presetPage.locator('input[name="title"]').inputValue(), 'Unpublished preset page');
        assert.equal(await presetPage.locator('input[name="sections[1][data][items][0][title]"]').inputValue(), 'Second section content');
        assert(await presetPage.evaluate(key => !!localStorage.getItem(key), draftKey('new')));
        await presetPage.locator('#cms-save-draft').click();
        assert.equal(await presetPage.evaluate(key => JSON.parse(localStorage.getItem(key)).preset, draftKey('new')), 'development');
        await presetPage.goto(`${origin}/editor-new`);
        await presetPage.locator('#cms-restore-draft').click();
        await presetPage.waitForURL(`${origin}/editor-new?preset=development`);
        await presetPage.waitForFunction(() => document.getElementById('cms-draft-recovery').hidden);
        assert.equal(await presetPage.locator('input[name="sections[1][data][items][0][title]"]').inputValue(), 'Second section content');
        await context.close();
        console.log('Service page draft browser regression passed.');
    } finally {
        await browser.close();
    }
})().catch(error => { console.error(error); process.exitCode = 1; });
