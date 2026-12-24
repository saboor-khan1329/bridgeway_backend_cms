@extends('template.main')
@section('title', $title)

@section('content')
@php
    $serviceDraftEnabled = in_array($routeName, ['admin.service-pages', 'admin.development-services'], true);
    $serviceDraftCommit = session('service_draft_commit', []);
@endphp
<x-layouts.page-wrapper :title="$title" :breadcrumbs="[$title => null]">
    <div class="col-12">
        @if($errors->any())
            <div class="alert alert-danger"><strong>Please fix the highlighted fields.</strong><ul class="mb-0 mt-2">@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>
        @endif

        <form method="POST" action="{{ $item->exists ? route($routeName.'.update', $item) : route($routeName.'.store') }}" id="cms-page-form" @if($serviceDraftEnabled) data-draft-user="{{ auth()->id() }}" data-draft-route="{{ $routeName }}" data-draft-owner="{{ $item->exists ? $item->getKey() : 'new' }}" data-draft-preset="{{ $selectedPreset ?? '' }}" data-draft-saved-revision="{{ $savedRevision }}" data-draft-validation-errors="{{ $errors->any() ? '1' : '0' }}" data-draft-commit-route="{{ $serviceDraftCommit['route'] ?? '' }}" data-draft-commit-owner="{{ $serviceDraftCommit['owner'] ?? '' }}" data-draft-commit-revision="{{ $serviceDraftCommit['revision'] ?? '' }}" @endif>
            @csrf
            @if($item->exists) @method('PUT') @endif
            <input type="hidden" name="add_section_type" id="add-section-type" value="">
            @if($serviceDraftEnabled)
                <input type="hidden" name="draft_revision" id="cms-draft-revision" value="{{ old('draft_revision') }}">
                <div class="card mb-3 cms-draft-panel" aria-label="Service page draft controls">
                    <div class="card-body">
                        <div class="cms-draft-row">
                            <div>
                                <strong>{{ $item->exists ? 'Saved page' : 'New page' }}</strong>
                                <div class="small text-muted">{{ $item->exists ? ($item->status ? 'Published content is loaded.' : 'Unpublished saved content is loaded.') : 'This page has not been created yet.' }} Drafts are stored in this browser and never change the live page.</div>
                                <div id="cms-draft-status" class="small mt-1" role="status" aria-live="polite">Checking for a recoverable draft...</div>
                            </div>
                            <button type="button" id="cms-save-draft" class="btn btn-outline-primary btn-sm">Save draft now</button>
                        </div>
                        <div id="cms-draft-recovery" class="cms-draft-recovery mt-3" hidden>
                            <p id="cms-draft-recovery-message" class="mb-2"></p>
                            <div class="cms-draft-actions"><button type="button" id="cms-restore-draft" class="btn btn-primary btn-sm">Restore draft</button><button type="button" id="cms-discard-draft" class="btn btn-outline-danger btn-sm">Discard draft</button></div>
                        </div>
                    </div>
                </div>
            @endif

            @unless($item->exists)
                <div class="card mb-3" aria-label="Template preset selection">
                    <div class="card-header"><h3 class="card-title mb-0">Template preset</h3></div>
                    <div class="card-body">
                        <p class="text-muted mb-3">Choose a preset to start with its section structure. You can edit every section below. The template is assigned when the page is created.</p>
                        <div class="row g-2">
                            <div class="col-md-6 mb-2">
                                <a href="{{ route('admin.development-services.create', ['preset' => 'development']) }}" class="btn {{ ($selectedPreset ?? null) === 'development' ? 'btn-primary' : 'btn-outline-primary' }} w-100 text-start" @if(($selectedPreset ?? null) === 'development') aria-current="page" @endif>
                                    <strong>Development Template</strong><span class="d-block small">{{ count(\App\Support\PageTemplatePresets::sections('development')) }} editable sections · /{slug}</span>
                                </a>
                            </div>
                            <div class="col-md-6 mb-2">
                                <a href="{{ route('admin.amazon-services.create', ['preset' => 'amazon']) }}" class="btn {{ ($selectedPreset ?? null) === 'amazon' ? 'btn-primary' : 'btn-outline-primary' }} w-100 text-start" @if(($selectedPreset ?? null) === 'amazon') aria-current="page" @endif>
                                    <strong>Amazon Template</strong><span class="d-block small">{{ count(\App\Support\PageTemplatePresets::sections('amazon')) }} editable sections · /{slug}</span>
                                </a>
                            </div>
                        </div>
                        @if(($selectedPreset ?? null) === null)
                            <p class="small text-muted mb-0">The existing blank page builder is available below.</p>
                        @else
                            <a class="small" href="{{ route($routeName.'.create') }}">Start with the blank page builder</a>
                        @endif
                    </div>
                </div>
            @endunless

            <div class="card mb-3">
                <div class="card-header"><h3 class="card-title">Page settings</h3></div>
                <div class="card-body"><div class="row">
                    <div class="col-md-6 mb-3"><label class="form-label">Title</label><input name="title" class="form-control" value="{{ old('title', $item->title) }}" required></div>
                    <div class="col-md-6 mb-3"><label class="form-label">Slug</label><input name="slug" class="form-control" value="{{ old('slug', $item instanceof \App\Models\ContentPage ? $item->slug : $item->slug?->slug) }}" required pattern="[a-z0-9]+(?:-[a-z0-9]+)*"></div>
                    @if($item instanceof \App\Models\ContentPage)
                        @if($item->exists)
                            <div class="col-md-6 mb-3"><label class="form-label">Assigned template</label><div class="form-control bg-light" aria-label="Locked template">{{ $item->template === 'amazon-service' ? 'Amazon Template' : \Illuminate\Support\Str::headline($item->template) }} <span class="small text-muted">(locked)</span></div></div>
                        @elseif($routeName === 'admin.amazon-services')
                            <input type="hidden" name="template" value="amazon-service">
                            <div class="col-md-6 mb-3"><label class="form-label">Assigned template</label><div class="form-control bg-light">Amazon Template <span class="small text-muted">(locked after creation)</span></div></div>
                        @else
                            <div class="col-md-6 mb-3"><label class="form-label">Frontend template</label><select name="template" class="form-control">@foreach($templates as $template)<option value="{{ $template }}" @selected(old('template', $item->template) === $template)>{{ \Illuminate\Support\Str::headline($template) }}</option>@endforeach</select></div>
                        @endif
                        <div class="col-md-3 mb-3"><label class="form-label">Sort order</label><input type="number" name="sort_order" min="0" class="form-control" value="{{ old('sort_order', $item->sort_order ?? 0) }}"></div>
                    @else
                        <div class="col-md-9 mb-3"><label class="form-label">Short description</label><textarea name="short_description" class="form-control" rows="3">{{ old('short_description', $item->short_description) }}</textarea></div>
                        @if($item->exists)
                            <div class="col-12 mb-3"><span class="small text-muted">Assigned template: <strong>Development Template</strong> (locked)</span></div>
                        @endif
                    @endif
                    <div class="col-md-3 mb-3 d-flex align-items-end"><div class="custom-control custom-switch mb-2"><input type="hidden" name="status" value="0"><input type="checkbox" class="custom-control-input" id="status" name="status" value="1" @checked(old('status', $item->status ?? true))><label class="custom-control-label" for="status">Published</label></div></div>
                </div></div>
            </div>

            @if($item->template !== 'global')
            <div class="card mb-3">
                <div class="card-header"><h3 class="card-title">SEO and social sharing</h3></div>
                <div class="card-body"><div class="row">
                    <div class="col-12 mb-3"><label class="form-label">Title tag</label><input name="meta_title" maxlength="255" class="form-control" value="{{ old('meta_title', $seo?->meta_title) }}"></div>
                    <div class="col-12 mb-3"><label class="form-label">Meta description</label><textarea name="meta_description" rows="3" class="form-control">{{ old('meta_description', $seo?->meta_description) }}</textarea></div>
                    <div class="col-12 mb-3"><label class="form-label">Canonical URL</label><input name="canonical_url" maxlength="500" class="form-control" value="{{ old('canonical_url', $seo?->canonical_url) }}" placeholder="/page-slug or https://example.com/page"></div>
                    <div class="col-12 mb-3"><label class="form-label">Keywords</label><input name="keywords" class="form-control" value="{{ old('keywords', $seo?->keywords) }}" placeholder="Comma-separated"></div>
                    <div class="col-md-6 mb-3"><label class="form-label">Robots indexing</label><select name="robots_index" class="form-control"><option value="index" @selected(old('robots_index', $seo?->robots_index ?? 'index') === 'index')>Index</option><option value="noindex" @selected(old('robots_index', $seo?->robots_index) === 'noindex')>No index</option></select></div>
                    <div class="col-md-6 mb-3"><label class="form-label">Robots links</label><select name="robots_follow" class="form-control"><option value="follow" @selected(old('robots_follow', $seo?->robots_follow ?? 'follow') === 'follow')>Follow</option><option value="nofollow" @selected(old('robots_follow', $seo?->robots_follow) === 'nofollow')>No follow</option></select></div>
                    <div class="col-md-6 mb-3"><label class="form-label">Open Graph title</label><input name="og_title" class="form-control" value="{{ old('og_title', $seo?->og_title) }}"></div>
                    <div class="col-md-6 mb-3"><label class="form-label">Open Graph type</label><select name="og_type" class="form-control"><option value="website" @selected(old('og_type', $seo?->og_type ?? 'website') === 'website')>Website</option><option value="article" @selected(old('og_type', $seo?->og_type) === 'article')>Article</option></select></div>
                    <div class="col-12 mb-3"><label class="form-label">Open Graph description</label><textarea name="og_description" rows="3" class="form-control">{{ old('og_description', $seo?->og_description) }}</textarea></div>
                    <div class="col-md-6 mb-3"><label class="form-label">Open Graph URL</label><input name="og_url" class="form-control" value="{{ old('og_url', $seo?->og_url) }}"></div>
                    <div class="col-md-6 mb-3">
                        <label class="form-label">Open Graph image</label>
                        <div class="input-group">
                            <input name="og_image" id="og_image" class="form-control" value="{{ old('og_image', $seo?->og_image) }}" placeholder="/images/... or file manager path">
                            <button type="button" class="btn btn-outline-primary js-seo-img-picker" data-target="og_image"><i class="fas fa-folder-open"></i> Browse</button>
                        </div>
                    </div>
                    <div class="col-md-6 mb-3"><label class="form-label">Twitter title</label><input name="twitter_title" class="form-control" value="{{ old('twitter_title', $seo?->twitter_title) }}"></div>
                    <div class="col-md-6 mb-3"><label class="form-label">Twitter card</label><select name="twitter_card" class="form-control"><option value="summary_large_image" @selected(old('twitter_card', $seo?->twitter_card ?? 'summary_large_image') === 'summary_large_image')>Large image</option><option value="summary" @selected(old('twitter_card', $seo?->twitter_card) === 'summary')>Summary</option></select></div>
                    <div class="col-12 mb-3"><label class="form-label">Twitter description</label><textarea name="twitter_description" rows="3" class="form-control">{{ old('twitter_description', $seo?->twitter_description) }}</textarea></div>
                    <div class="col-12 mb-3">
                        <label class="form-label">Twitter image</label>
                        <div class="input-group">
                            <input name="twitter_image" id="twitter_image" class="form-control" value="{{ old('twitter_image', $seo?->twitter_image) }}" placeholder="/images/... or file manager path">
                            <button type="button" class="btn btn-outline-primary js-seo-img-picker" data-target="twitter_image"><i class="fas fa-folder-open"></i> Browse</button>
                        </div>
                    </div>
                    <div class="col-12"><input type="hidden" name="enable_schema" value="0"><div class="custom-control custom-switch mb-2"><input type="checkbox" class="custom-control-input" id="enable-schema" name="enable_schema" value="1" @checked(old('enable_schema', $seo?->enable_schema ?? true))><label class="custom-control-label font-weight-bold" for="enable-schema">Enable Schema Markup for this page</label></div></div>

                    <div class="col-12 mt-2 pt-3 border-top">
                        <div class="d-flex justify-content-between align-items-center mb-2">
                            <label class="form-label font-weight-bold mb-0" for="page-schema">
                                <i class="fas fa-code me-1 text-primary"></i> Page-Level Schema Configuration (JSON-LD Override)
                            </label>
                            <div class="d-flex gap-2">
                                <button type="button" class="btn btn-outline-secondary btn-sm js-format-page-schema" data-target="page-schema">
                                    <i class="fas fa-magic me-1"></i> Format / Validate JSON
                                </button>
                                <button type="button" class="btn btn-outline-info btn-sm js-insert-starter-schema" data-target="page-schema" data-template="{{ $item instanceof \App\Models\ContentPage ? $item->template : 'service' }}">
                                    <i class="fas fa-file-code me-1"></i> Insert Starter Schema
                                </button>
                            </div>
                        </div>
                        <textarea name="schema" id="page-schema" rows="7" class="form-control font-monospace" placeholder="Leave empty to use the global/template schema from the SEO Configurator, or paste custom JSON-LD schema here...">{{ old('schema', is_array($seo?->schema) ? json_encode($seo->schema, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) : $seo?->schema) }}</textarea>
                        <div class="d-flex justify-content-between align-items-center mt-1">
                            <small class="text-muted">
                                <i class="fas fa-info-circle me-1"></i>
                                <strong>Override Rule:</strong> If configured, this custom schema will be used exclusively for this page. If left blank, the page automatically inherits the template/sitewide schema from the SEO Configurator.
                            </small>
                            <span class="small js-page-schema-status"></span>
                        </div>
                    </div>
                </div></div>
            </div>

            @endif
            <div class="d-flex justify-content-between align-items-center flex-wrap mb-2 cms-section-toolbar">
                <h2 class="h4 mb-0">Page sections</h2>
                <div class="d-flex gap-2"><select id="section-type-picker" class="form-control form-control-sm">@foreach($sectionTypes as $type)<option value="{{ $type }}">{{ \Illuminate\Support\Str::headline($type) }}</option>@endforeach</select><button type="button" id="add-section" class="btn btn-outline-primary btn-sm text-nowrap"><i class="fas fa-plus"></i> Add section</button></div>
            </div>
            <p class="text-muted">Open a section to edit its fields. Move buttons change its frontend placement when you save.</p>

            <div class="cms-editor-layout">
            <div class="cms-editor-main">
            <div id="cms-sections">
                @foreach($sections as $sectionIndex => $section)
                    @php
                        $previewFile = \App\Support\FrontendSectionRegistry::supports($section['type']) ? 'section-previews/'.$section['type'].'.webp' : null;
                        $previewIsCurrent = false;
                        $pageSlug = $item instanceof \App\Models\ContentPage ? $item->slug : $item->slug?->slug;
                        $ownerKind = $item instanceof \App\Models\ContentPage ? 'content' : 'service';
                        if ($item->exists && preg_match('/^[a-z0-9]+(?:-[a-z0-9]+)*$/', (string) $pageSlug) && preg_match('/^[A-Za-z0-9][A-Za-z0-9_-]{0,190}$/', (string) $section['id'])) {
                            $instanceFile = 'section-previews/pages/'.$ownerKind.'/'.$pageSlug.'/'.$section['id'].'.webp';
                            if (is_file(public_path($instanceFile))) {
                                $previewFile = $instanceFile;
                                $previewIsCurrent = true;
                            }
                        }
                        $previewUrl = $previewFile && is_file(public_path($previewFile)) ? asset($previewFile) : null;
                    @endphp
                    <div class="card cms-section mb-3" data-section-type="{{ $section['type'] }}" data-preview-url="{{ $previewUrl }}">
                        <div class="card-header cms-section-header">
                            <button type="button" class="cms-section-toggle" aria-expanded="false" aria-controls="cms-section-body-{{ $sectionIndex }}">
                                <i class="fas fa-chevron-right cms-section-chevron" aria-hidden="true"></i>
                                <span class="cms-section-position">{{ $sectionIndex + 1 }}</span>
                                <span class="cms-section-heading"><strong>{{ \Illuminate\Support\Str::headline($section['type']) }}</strong><small class="text-muted">Key: <span class="cms-section-key-label">{{ $section['id'] }}</span></small></span>
                            </button>
                            @if($previewUrl)
                                <button type="button" class="cms-section-preview" data-preview-src="{{ $previewUrl }}" data-preview-label="{{ \Illuminate\Support\Str::headline($section['type']) }}" data-preview-caption="{{ $previewIsCurrent ? 'Snapshot of this section on the current frontend page. Changes made in this form appear after saving and recapturing.' : 'Example captured from the frontend. This page’s current content may differ.' }}" aria-label="Enlarge {{ \Illuminate\Support\Str::headline($section['type']) }} frontend preview" title="View larger frontend preview"><img src="{{ $previewUrl }}" alt="Frontend {{ $previewIsCurrent ? 'snapshot' : 'example' }} of {{ \Illuminate\Support\Str::headline($section['type']) }}" loading="lazy"></button>
                            @else
                                <span class="cms-preview-missing small text-muted">Preview unavailable</span>
                            @endif
                            <div class="btn-group btn-group-sm cms-section-actions"><button type="button" class="btn btn-outline-secondary move-section-up" title="Move section up" aria-label="Move {{ \Illuminate\Support\Str::headline($section['type']) }} up"><i class="fas fa-arrow-up"></i></button><button type="button" class="btn btn-outline-secondary move-section-down" title="Move section down" aria-label="Move {{ \Illuminate\Support\Str::headline($section['type']) }} down"><i class="fas fa-arrow-down"></i></button><button type="button" class="btn btn-outline-danger remove-section" title="Remove section" aria-label="Remove {{ \Illuminate\Support\Str::headline($section['type']) }}"><i class="fas fa-trash"></i></button></div>
                        </div>
                        <div class="card-body cms-section-body" id="cms-section-body-{{ $sectionIndex }}" hidden>
                            <input type="hidden" name="sections[{{ $sectionIndex }}][type]" value="{{ $section['type'] }}">
                            <div class="row"><div class="col-md-8 mb-3"><label class="form-label">Section key</label><input name="sections[{{ $sectionIndex }}][id]" class="form-control" value="{{ $section['id'] }}" required></div><div class="col-md-4 mb-3 d-flex align-items-end"><input type="hidden" name="sections[{{ $sectionIndex }}][enabled]" value="0"><div class="custom-control custom-switch mb-2"><input type="checkbox" class="custom-control-input" id="section-enabled-{{ $sectionIndex }}" name="sections[{{ $sectionIndex }}][enabled]" value="1" @checked($section['enabled'])><label class="custom-control-label" for="section-enabled-{{ $sectionIndex }}">Enabled</label></div></div></div>
                            <div class="cms-fields">@foreach(($section['data'] ?? []) as $key => $value) @include('admin.section-pages._field', ['name' => "sections[{$sectionIndex}][data][{$key}]", 'fieldKey' => $key, 'value' => $value, 'depth' => 0]) @endforeach</div>
                            @if(($section['data'] ?? []) === [])<p class="text-muted mb-0">This component has no configurable content fields.</p>@endif
                        </div>
                    </div>
                @endforeach
            </div>
            </div>
            <aside class="cms-placement-panel" aria-label="Frontend section placement">
                <div class="card">
                    <div class="card-header"><h3 class="card-title mb-0">Frontend placement</h3></div>
                    <div class="card-body"><p class="small text-muted">Top to bottom on the page. Use the arrows here or beside a section to change placement, then save.</p><ol id="cms-placement-list" class="cms-placement-list" aria-live="polite"></ol></div>
                </div>
            </aside>
            </div>

            <div class="card"><div class="card-footer d-flex justify-content-between"><a href="{{ route($routeName.'.index') }}" class="btn btn-outline-secondary">Back</a><button class="btn btn-success" id="cms-final-save"><i class="fas fa-save"></i> Save page</button></div></div>
        </form>
    </div>
</x-layouts.page-wrapper>
<div id="cms-preview-modal" class="cms-preview-modal" role="dialog" aria-modal="true" aria-labelledby="cms-preview-title" hidden>
    <div class="cms-preview-dialog">
        <div class="cms-preview-dialog-header"><h2 id="cms-preview-title" class="h5 mb-0">Frontend section preview</h2><button type="button" class="cms-preview-close btn btn-outline-secondary btn-sm" aria-label="Close preview"><i class="fas fa-times"></i></button></div>
        <img id="cms-preview-large" src="" alt="">
        <p id="cms-preview-caption" class="small text-muted mb-0"></p>
    </div>
</div>
@endsection

@push('head')
<style>
.cms-fieldset{border:1px solid #dee2e6;border-radius:.35rem;padding:1rem;margin-bottom:1rem}.cms-fieldset>legend{font-size:1rem;width:auto;padding:0 .4rem}.cms-repeater-item{border-left:3px solid #dee2e6;padding-left:1rem;margin-bottom:1rem}.cms-fields .form-text{font-size:.75rem}
.cms-draft-row{display:flex;justify-content:space-between;align-items:start;gap:1rem}.cms-draft-row>div{min-width:0}.cms-draft-row button{flex:none}.cms-draft-recovery{border:1px solid #edc96b;background:#fff9e9;border-radius:.4rem;padding:.75rem}.cms-draft-recovery[hidden]{display:none!important}.cms-draft-actions{display:flex;flex-wrap:wrap;gap:.5rem}
.cms-editor-layout{display:grid;grid-template-columns:minmax(0,1fr) minmax(230px,270px);gap:1rem;align-items:start}.cms-editor-main{min-width:0}.cms-placement-panel{position:sticky;top:1rem;max-height:calc(100vh - 2rem);overflow:auto}.cms-section-header{display:flex;align-items:center;gap:.65rem;flex-wrap:wrap}.cms-section-toggle{display:flex;align-items:center;gap:.65rem;flex:1 1 170px;min-width:0;padding:.3rem 0;border:0;background:none;text-align:left;color:inherit}.cms-section-toggle:focus-visible,.cms-section-preview:focus-visible,.cms-placement-open:focus-visible{outline:3px solid #2677c6;outline-offset:2px}.cms-section-chevron{font-size:.8rem;transition:transform .2s}.cms-section.is-open .cms-section-chevron{transform:rotate(90deg)}.cms-section-position{display:inline-grid;place-items:center;min-width:1.8rem;height:1.8rem;border-radius:50%;background:#e9f2ff;color:#1756a3;font-weight:700;font-size:.8rem}.cms-section-heading{display:flex;flex-direction:column;min-width:0}.cms-section-heading small{overflow-wrap:anywhere}.cms-section-preview{width:90px;height:58px;padding:0;border:1px solid #cbd5df;border-radius:.35rem;background:#f8f9fa;overflow:hidden;flex:none;cursor:zoom-in}.cms-section-preview img{width:100%;height:100%;object-fit:cover;object-position:top}.cms-preview-missing{width:90px}.cms-section-actions{flex:none}.cms-section-body[hidden],.cms-preview-modal[hidden]{display:none!important}.cms-placement-list{list-style:none;margin:0;padding:0;display:grid;gap:.5rem}.cms-placement-item{display:flex;align-items:center;gap:.4rem;border:1px solid #dee2e6;border-radius:.4rem;padding:.35rem;background:#fff;min-width:0}.cms-placement-item.is-disabled{opacity:.65}.cms-placement-number{width:1.4rem;text-align:center;font-size:.8rem;font-weight:700;color:#1756a3}.cms-placement-open{border:0;background:none;text-align:left;min-width:0;flex:1;display:flex;align-items:center;gap:.45rem;padding:0;color:inherit}.cms-placement-open img{width:46px;height:34px;object-fit:cover;object-position:top;border-radius:.2rem;border:1px solid #ddd;flex:none}.cms-placement-name{min-width:0;font-size:.78rem;line-height:1.2;overflow-wrap:anywhere}.cms-placement-name small{display:block;color:#6c757d}.cms-placement-move{display:grid;gap:.1rem}.cms-placement-move button{border:0;background:#f2f5f8;border-radius:.2rem;padding:.05rem .25rem;font-size:.7rem;line-height:1.2}.cms-placement-move button:disabled{opacity:.4}.cms-preview-modal{position:fixed;inset:0;z-index:2000;background:rgba(17,24,39,.82);display:grid;place-items:center;padding:1rem}.cms-preview-dialog{background:#fff;border-radius:.6rem;padding:1rem;max-width:min(980px,100%);max-height:calc(100vh - 2rem);overflow:auto;box-shadow:0 20px 60px rgba(0,0,0,.3)}.cms-preview-dialog-header{display:flex;align-items:center;justify-content:space-between;gap:1rem;margin-bottom:.75rem}.cms-preview-dialog img{display:block;max-width:100%;height:auto;max-height:calc(100vh - 10rem);object-fit:contain;margin:0 auto .75rem}
@media(max-width:1100px){.cms-editor-layout{grid-template-columns:minmax(0,1fr)}.cms-placement-panel{position:static;max-height:none;order:-1}.cms-placement-list{grid-template-columns:repeat(auto-fit,minmax(215px,1fr))}}@media(max-width:600px){.cms-draft-row{flex-direction:column}.cms-draft-row button,.cms-draft-actions button{width:100%}.cms-section-toolbar{gap:.75rem}.cms-section-toolbar>div{width:100%}.cms-section-toolbar select{min-width:0;flex:1}.cms-section-header{gap:.45rem}.cms-section-toggle{flex-basis:calc(100% - 100px)}.cms-section-preview{width:78px;height:52px}.cms-section-actions{margin-left:auto}.cms-section-body{padding:.8rem}.cms-fieldset{padding:.65rem}.cms-repeater-item{padding-left:.55rem}.cms-fields .js-cms-scalar-image-group>.d-flex{flex-wrap:wrap}.cms-fields .js-cms-scalar-input{min-width:0;flex:1 1 calc(100% - 55px)}.cms-fields .js-cms-image-widget .w-100.d-flex{flex-wrap:wrap}.cms-preview-dialog{padding:.75rem}#page-schema{max-width:100%}.js-format-page-schema,.js-insert-starter-schema{white-space:normal}}
</style>
@endpush

@push('scripts')
<script>
document.addEventListener('DOMContentLoaded', function () {
    const form = document.getElementById('cms-page-form');
    const sections = document.getElementById('cms-sections');
    const placement = document.getElementById('cms-placement-list');
    const previewModal = document.getElementById('cms-preview-modal');
    const previewImage = document.getElementById('cms-preview-large');
    let previewTrigger = null;
    let previousOverflow = '';
    const sectionCards = () => [...sections.querySelectorAll(':scope > .cms-section')];
    const setExpanded = (section, expanded) => {
        const toggle = section.querySelector('.cms-section-toggle');
        const body = section.querySelector('.cms-section-body');
        toggle.setAttribute('aria-expanded', String(expanded));
        body.hidden = !expanded;
        section.classList.toggle('is-open', expanded);
    };
    const syncPlacement = () => {
        placement.replaceChildren();
        sectionCards().forEach((section, index, all) => {
            section.querySelector('.cms-section-position').textContent = index + 1;
            const key = section.querySelector('input[name$="[id]"]')?.value || '';
            section.querySelector('.cms-section-key-label').textContent = key;
            const name = section.querySelector('.cms-section-heading strong')?.textContent || section.dataset.sectionType;
            const enabled = section.querySelector('input[type="checkbox"][name$="[enabled]"]')?.checked;
            const item = document.createElement('li');
            item.className = 'cms-placement-item' + (enabled ? '' : ' is-disabled');
            const number = document.createElement('span');
            number.className = 'cms-placement-number';
            number.textContent = index + 1;
            item.append(number);
            const open = document.createElement('button');
            open.type = 'button';
            open.className = 'cms-placement-open';
            open.setAttribute('aria-label', `Open section ${index + 1}: ${name}`);
            if (section.dataset.previewUrl) {
                const image = document.createElement('img');
                image.src = section.dataset.previewUrl;
                image.alt = '';
                image.loading = 'lazy';
                open.append(image);
            }
            const label = document.createElement('span');
            label.className = 'cms-placement-name';
            label.textContent = name;
            const sub = document.createElement('small');
            sub.textContent = enabled ? key : `${key} · Hidden`;
            label.append(sub);
            open.append(label);
            open.addEventListener('click', () => { setExpanded(section, true); section.scrollIntoView({ behavior: 'smooth', block: 'start' }); section.querySelector('.cms-section-toggle').focus({ preventScroll: true }); });
            item.append(open);
            const controls = document.createElement('span');
            controls.className = 'cms-placement-move';
            for (const [direction, symbol] of [['up', '▲'], ['down', '▼']]) {
                const button = document.createElement('button');
                button.type = 'button';
                button.textContent = symbol;
                button.title = `Move ${name} ${direction}`;
                button.setAttribute('aria-label', `Move ${name} ${direction}`);
                button.disabled = direction === 'up' ? index === 0 : index === all.length - 1;
                button.addEventListener('click', () => moveSection(section, direction));
                controls.append(button);
            }
            item.append(controls);
            placement.append(item);
        });
    };
    const renumberSections = () => {
        if (!sections) return;
        sectionCards().forEach((section, index) => {
            section.querySelectorAll('[name]').forEach(el => el.name = el.name.replace(/^sections\[\d+\]/, `sections[${index}]`));
            section.querySelectorAll('[data-repeater-name]').forEach(el => el.dataset.repeaterName = el.dataset.repeaterName.replace(/^sections\[\d+\]/, `sections[${index}]`));
            section.querySelectorAll('[id]').forEach(el => { if (el.id.startsWith('section-enabled-')) el.id = `section-enabled-${index}`; });
            section.querySelectorAll('label[for]').forEach(el => { if (el.htmlFor.startsWith('section-enabled-')) el.htmlFor = `section-enabled-${index}`; });
            const body = section.querySelector('.cms-section-body');
            const toggle = section.querySelector('.cms-section-toggle');
            body.id = `cms-section-body-${index}`;
            toggle.setAttribute('aria-controls', body.id);
        });
        syncPlacement();
    };
    const moveSection = (section, direction) => {
        if (direction === 'up' && section.previousElementSibling) sections.insertBefore(section, section.previousElementSibling);
        if (direction === 'down' && section.nextElementSibling) sections.insertBefore(section.nextElementSibling, section);
        renumberSections();
    };
    const closePreview = () => {
        previewModal.hidden = true;
        previewImage.removeAttribute('src');
        document.body.style.overflow = previousOverflow;
        previewTrigger?.focus();
        previewTrigger = null;
    };
    const clearClone = node => node.querySelectorAll('input, textarea, select').forEach(el => {
        if (el.type === 'hidden' || el.type === 'checkbox') return;
        el.value = '';
    });
    const renumberRepeater = repeater => {
        const prefix = repeater.dataset.repeaterName;
        [...repeater.querySelectorAll(':scope > .cms-repeater-item')].forEach((item, newIndex) => {
            const firstNamed = item.querySelector('[name]');
            const suffix = firstNamed?.name.slice(prefix.length) || '';
            const match = suffix.match(/^\[(\d+)\]/);
            if (!match) return;
            const oldPrefix = `${prefix}[${match[1]}]`, newPrefix = `${prefix}[${newIndex}]`;
            item.querySelectorAll('[name]').forEach(el => el.name = el.name.replace(oldPrefix, newPrefix));
            item.querySelectorAll('[data-repeater-name]').forEach(el => el.dataset.repeaterName = el.dataset.repeaterName.replace(oldPrefix, newPrefix));
        });
    };

    document.getElementById('add-section')?.addEventListener('click', () => {
        document.getElementById('add-section-type').value = document.getElementById('section-type-picker').value;
        form.requestSubmit();
    });

    sections?.addEventListener('click', event => {
        const button = event.target.closest('button');
        if (!button) return;
        const section = button.closest('.cms-section');
        if (button.classList.contains('cms-section-toggle')) { setExpanded(section, section.querySelector('.cms-section-body').hidden); return; }
        if (button.classList.contains('cms-section-preview')) {
            previewTrigger = button;
            previewImage.src = button.dataset.previewSrc;
            previewImage.alt = button.querySelector('img')?.alt || 'Frontend section example';
            document.getElementById('cms-preview-title').textContent = button.dataset.previewLabel + ' · frontend preview';
            document.getElementById('cms-preview-caption').textContent = button.dataset.previewCaption;
            previousOverflow = document.body.style.overflow;
            document.body.style.overflow = 'hidden';
            previewModal.hidden = false;
            previewModal.querySelector('.cms-preview-close').focus();
            return;
        }
        if (button.classList.contains('remove-section')) { if (confirm('Remove this section?')) { section.remove(); renumberSections(); } return; }
        if (button.classList.contains('move-section-up')) { moveSection(section, 'up'); return; }
        if (button.classList.contains('move-section-down')) { moveSection(section, 'down'); return; }

        if (button.classList.contains('remove-repeater-item')) {
            const item = button.closest('.cms-repeater-item');
            const repeater = item.parentElement;
            if (repeater.querySelectorAll(':scope > .cms-repeater-item').length > 1) { item.remove(); renumberRepeater(repeater); }
        }
        if (button.classList.contains('add-repeater-item')) {
            const repeater = button.closest('.cms-repeater');
            const items = [...repeater.querySelectorAll(':scope > .cms-repeater-item')];
            if (!items.length) return;
            const clone = items[items.length - 1].cloneNode(true);
            const oldIndex = items.length - 1, newIndex = items.length;
            const oldPrefix = `${repeater.dataset.repeaterName}[${oldIndex}]`, newPrefix = `${repeater.dataset.repeaterName}[${newIndex}]`;
            clone.querySelectorAll('[name]').forEach(el => el.name = el.name.replace(oldPrefix, newPrefix));
            clone.querySelectorAll('[data-repeater-name]').forEach(el => el.dataset.repeaterName = el.dataset.repeaterName.replace(oldPrefix, newPrefix));
            clearClone(clone);
            repeater.insertBefore(clone, button);
        }
    });
    sections?.addEventListener('input', event => { if (event.target.matches('input[name$="[id]"]')) syncPlacement(); });
    sections?.addEventListener('change', event => { if (event.target.matches('input[name$="[enabled]"]')) syncPlacement(); });
    form?.addEventListener('invalid', event => {
        const section = event.target.closest('.cms-section');
        if (section) setExpanded(section, true);
    }, true);
    previewModal?.addEventListener('click', event => {
        if (event.target === previewModal || event.target.closest('.cms-preview-close')) closePreview();
    });
    document.addEventListener('keydown', event => {
        if (event.key === 'Escape' && previewModal && !previewModal.hidden) closePreview();
        if (event.key === 'Tab' && previewModal && !previewModal.hidden) {
            event.preventDefault();
            previewModal.querySelector('.cms-preview-close').focus();
        }
    });
    syncPlacement();
    window.cmsSectionEditor = { renumberSections, syncPlacement, setExpanded };

    // File Manager Integration & Image Fields
    document.addEventListener('click', function(e) {
        const btn = e.target.closest('button, .btn');
        if (!btn) return;

        // CMS Image Object Widget Picker
        if (btn.classList.contains('js-cms-open-picker')) {
            const widget = btn.closest('.js-cms-image-widget');
            if (!widget) return;
            const srcInput = widget.querySelector('.js-cms-img-src');
            const altInput = widget.querySelector('.js-cms-img-alt');
            const titleInput = widget.querySelector('.js-cms-img-title');
            const widthInput = widget.querySelector('.js-cms-img-width');
            const heightInput = widget.querySelector('.js-cms-img-height');
            const previewImg = widget.querySelector('.js-cms-img-preview');
            const previewBox = widget.querySelector('.cms-img-preview-box');
            const placeholder = widget.querySelector('.cms-img-placeholder');

            if (typeof window.openAdminFileManagerPicker === 'function') {
                window.openAdminFileManagerPicker({
                    imagesOnly: true,
                    onSelect(file) {
                        const chosenUrl = file.url || (file.path ? (file.path.startsWith('/') || file.path.startsWith('http') ? file.path : '/storage/' + file.path) : '');
                        if (srcInput) srcInput.value = chosenUrl;
                        if (widthInput && file.width) widthInput.value = file.width;
                        if (heightInput && file.height) heightInput.value = file.height;
                        if (altInput && !altInput.value && file.name) {
                            altInput.value = file.name.replace(/\.[^/.]+$/, '').replace(/[-_]+/g, ' ').trim();
                        }
                        if (titleInput && !titleInput.value && file.name) {
                            titleInput.value = file.name.replace(/\.[^/.]+$/, '').replace(/[-_]+/g, ' ').trim();
                        }
                        if (previewImg) previewImg.src = chosenUrl;
                        if (previewBox) previewBox.classList.remove('d-none');
                        if (placeholder) placeholder.classList.add('d-none');
                        srcInput?.dispatchEvent(new Event('input', { bubbles: true }));
                    }
                });
            }
        }

        // CMS Image Object Widget Clear
        if (btn.classList.contains('js-cms-clear-image')) {
            const widget = btn.closest('.js-cms-image-widget');
            if (!widget) return;
            widget.querySelectorAll('.js-cms-img-src, .js-cms-img-alt, .js-cms-img-title, .js-cms-img-caption, .js-cms-img-width, .js-cms-img-height').forEach(i => i.value = '');
            const previewImg = widget.querySelector('.js-cms-img-preview');
            const previewBox = widget.querySelector('.cms-img-preview-box');
            const placeholder = widget.querySelector('.cms-img-placeholder');
            if (previewImg) previewImg.src = '';
            if (previewBox) previewBox.classList.add('d-none');
            if (placeholder) placeholder.classList.remove('d-none');
            widget.querySelector('.js-cms-img-src')?.dispatchEvent(new Event('input', { bubbles: true }));
        }

        // CMS Scalar Image Browse
        if (btn.classList.contains('js-cms-scalar-browse')) {
            const group = btn.closest('.js-cms-scalar-image-group');
            if (!group) return;
            const input = group.querySelector('.js-cms-scalar-input');
            const preview = group.querySelector('.js-cms-scalar-preview');
            const previewWrap = group.querySelector('.js-cms-scalar-preview-wrap');

            if (typeof window.openAdminFileManagerPicker === 'function') {
                window.openAdminFileManagerPicker({
                    imagesOnly: true,
                    onSelect(file) {
                        const chosenUrl = file.url || (file.path ? (file.path.startsWith('/') || file.path.startsWith('http') ? file.path : '/storage/' + file.path) : '');
                        if (input) input.value = chosenUrl;
                        if (preview) preview.src = chosenUrl;
                        if (previewWrap) previewWrap.classList.remove('d-none');
                        input?.dispatchEvent(new Event('input', { bubbles: true }));
                    }
                });
            }
        }

        // CMS Scalar Image Clear
        if (btn.classList.contains('js-cms-scalar-clear')) {
            const group = btn.closest('.js-cms-scalar-image-group');
            if (!group) return;
            const input = group.querySelector('.js-cms-scalar-input');
            const preview = group.querySelector('.js-cms-scalar-preview');
            const previewWrap = group.querySelector('.js-cms-scalar-preview-wrap');
            if (input) input.value = '';
            if (preview) preview.src = '';
            if (previewWrap) previewWrap.classList.add('d-none');
            input?.dispatchEvent(new Event('input', { bubbles: true }));
        }

        // SEO Open Graph / Twitter Image Picker
        if (btn.classList.contains('js-seo-img-picker')) {
            const targetId = btn.dataset.target;
            const targetInput = document.getElementById(targetId);
            if (targetInput && typeof window.openAdminFileManagerPicker === 'function') {
                window.openAdminFileManagerPicker({
                    imagesOnly: true,
                    onSelect(file) {
                        targetInput.value = file.url || (file.path ? (file.path.startsWith('/') || file.path.startsWith('http') ? file.path : '/storage/' + file.path) : '');
                        targetInput.dispatchEvent(new Event('input', { bubbles: true }));
                    }
                });
            }
        }

        // Page Schema Format / Validate
        if (btn.classList.contains('js-format-page-schema')) {
            const target = document.getElementById(btn.dataset.target);
            const status = document.querySelector('.js-page-schema-status');
            if (!target) return;
            const val = target.value.trim();
            if (!val) {
                if (status) status.innerHTML = '<span class="text-muted">Empty (inherits global/template schema)</span>';
                return;
            }
            try {
                const parsed = JSON.parse(val);
                target.value = JSON.stringify(parsed, null, 2);
                target.dispatchEvent(new Event('input', { bubbles: true }));
                if (status) status.innerHTML = '<span class="text-success"><i class="fas fa-check-circle"></i> Valid JSON-LD</span>';
            } catch (err) {
                if (status) status.innerHTML = '<span class="text-danger"><i class="fas fa-exclamation-triangle"></i> ' + err.message + '</span>';
            }
        }

        // Page Schema Starter Template Insert
        if (btn.classList.contains('js-insert-starter-schema')) {
            const target = document.getElementById(btn.dataset.target);
            const status = document.querySelector('.js-page-schema-status');
            if (!target) return;
            if (target.value.trim() && !confirm('This will replace the current schema content with starter template. Continue?')) {
                return;
            }
            const template = btn.dataset.template || 'service';
            let starter = {};
            if (template === 'amazon_service' || template === 'service') {
                starter = {
                    "@context": "https://schema.org",
                    "@type": "Service",
                    "name": "{title}",
                    "description": "{meta_description}",
                    "provider": {
                        "@type": "Organization",
                        "name": "Bridgeway Digital",
                        "url": "https://bridgewaydigital.com"
                    },
                    "areaServed": "Worldwide"
                };
            } else if (template === 'blog' || template === 'blogs') {
                starter = {
                    "@context": "https://schema.org",
                    "@type": "Article",
                    "headline": "{title}",
                    "description": "{meta_description}",
                    "author": {
                        "@type": "Organization",
                        "name": "Bridgeway Digital"
                    }
                };
            } else {
                starter = {
                    "@context": "https://schema.org",
                    "@type": "WebPage",
                    "name": "{title}",
                    "description": "{meta_description}",
                    "url": "{url}"
                };
            }
            target.value = JSON.stringify(starter, null, 2);
            target.dispatchEvent(new Event('input', { bubbles: true }));
            if (status) status.innerHTML = '<span class="text-success"><i class="fas fa-check-circle"></i> Starter schema inserted</span>';
        }
    });

    // Real-time preview updates when manually typing into source fields
    document.addEventListener('input', function(e) {
        if (e.target.classList.contains('js-cms-img-src')) {
            const widget = e.target.closest('.js-cms-image-widget');
            if (!widget) return;
            const previewImg = widget.querySelector('.js-cms-img-preview');
            const previewBox = widget.querySelector('.cms-img-preview-box');
            const placeholder = widget.querySelector('.cms-img-placeholder');
            const val = e.target.value.trim();
            if (val) {
                if (previewImg) previewImg.src = val;
                if (previewBox) previewBox.classList.remove('d-none');
                if (placeholder) placeholder.classList.add('d-none');
            } else {
                if (previewImg) previewImg.src = '';
                if (previewBox) previewBox.classList.add('d-none');
                if (placeholder) placeholder.classList.remove('d-none');
            }
        }
        if (e.target.classList.contains('js-cms-scalar-input')) {
            const group = e.target.closest('.js-cms-scalar-image-group');
            if (!group) return;
            const preview = group.querySelector('.js-cms-scalar-preview');
            const previewWrap = group.querySelector('.js-cms-scalar-preview-wrap');
            const val = e.target.value.trim();
            if (val) {
                if (preview) preview.src = val;
                if (previewWrap) previewWrap.classList.remove('d-none');
            } else {
                if (preview) preview.src = '';
                if (previewWrap) previewWrap.classList.add('d-none');
            }
        }
    });
});
</script>
@if($serviceDraftEnabled)
<script src="{{ asset('js/service-page-drafts.js') }}?v={{ filemtime(public_path('js/service-page-drafts.js')) }}"></script>
@endif
@endpush
