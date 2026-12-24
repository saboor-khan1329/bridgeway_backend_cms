# Section page editor and preview guide

This is the implementation map for the Laravel Add New/Edit section forms and their public counterpart. It complements [PROJECT_ARCHITECTURE.md](PROJECT_ARCHITECTURE.md). Service Page browser draft recovery is described in [project docs](../../docs/12-service-editor-drafts.md).

## Where the editor is used

`resources/views/admin/section-pages/form.blade.php` is shared by `ContentPageController`, `AmazonServiceController`, `ReusableSectionController`, `ServiceContentPageController` and `DevelopmentServiceController`. The route prefix selects the owner and allowed page templates. New pages start with one blank hero section. Editing loads all sections through `SectionDocument::forEditor`; validation errors restore `old('sections')`.

The form includes page identity/status, optional SEO/social/schema controls, typed section fields, nested fieldsets, repeaters, media picker fields, section enable switches and add/remove/move actions. `_field.blade.php` recursively builds fields from a section's current `data`, preserving object and repeater nesting. A blank section is created by `SectionDocument::blankSection`, using `FrontendSectionSchema` shapes. Adding a section submits the current form with `add_section_type`; the controller appends a new section only after validation and save. Review unsaved values before pressing Add.

## Ordering and data safety

- The default is the current DOM/database order. The editor's move buttons reorder `.cms-section` elements and renumber their `sections[N]` field names. The side placement panel mirrors that DOM order and uses the same move operation.
- On save, controllers validate up to 80 sections and call `SectionDocument::fromInput`, then `SectionDocument::sync` in a transaction. `sort_order=N` comes directly from request position. No migration or parallel order table is involved.
- Public page APIs read only active blocks with `orderBy('sort_order')->orderBy('id')`. `PageSectionMapper` renders the returned array in sequence. Disabled sections stay stored, display in the editor, and are marked as hidden in the placement view.
- `ContentPage.sort_order` is a different field for ordering pages in admin/API listings. Changing a section never changes that value.
- Do not replace nested inputs or their names when changing accordion/preview UI. Removing a section from the DOM means it is deleted on save. Moving it must move the complete DOM card, including every nested field and switch.
- The form exposes keyboard-accessible move up/down controls. Dragging is not required by the existing flow. If added later, it must call the same DOM reorder/renumber path and remain accessible by buttons.

## Frontend identification previews

Preview images under `backend/public/section-previews/` are captures of the running Next frontend. A saved page first looks for `pages/content/{slug}/{sectionKey}.webp` or `pages/service/{slug}/{sectionKey}.webp`, which shows that exact published section at capture time. Drafts, disabled blocks, new sections and uncaptured sections use the `{type}.webp` example captured from another real page. The modal caption makes the distinction clear. The enlarged preview uses the same image and does not load or alter page data.

To refresh snapshots, run both apps locally, then from `backend/scripts` run `npm install`, `npm run capture:types` and `npm run capture:pages`. Set `CHROME_PATH`, `PREVIEW_FRONTEND_URL` and `PREVIEW_API_URL` when the browser or ports differ from the script defaults. These tools read the public APIs/site and write image files only. Review any skipped sections reported by the page capture script; type previews remain available for them. Page images are static snapshots, so recapture after content or design edits when the visual reference needs to match newly published content.

For a page-specific content check, use the section key and page slug with the public page URL. Most React section components put `sectionId` on the root `<section id="...">`; some types are fixed or global and may need a page-level example. `frontend/src/components/page-template/sectionRegistry.js` is the definitive type-to-component map. The backend `FrontendSectionRegistry` mirrors it and the registry test checks parity. Re-capture previews when component designs materially change.

## API paths to trace before changing a field

| Editor owner | Backend read endpoint | Typical frontend loader/route |
| --- | --- | --- |
| `ContentPage` | `/api/frontend/pages/{slug}` or `/root-pages/{slug}` | `pageDataService`, explicit Amazon/contact/blog routes or `[slug]` |
| `Service` | `/api/frontend/service-pages/{slug}` or root alias | `servicePageService`, `service/[slug]`, `[slug]` |
| Global `ContentPage` | `/api/frontend/globals/{slug}` | `staticPageService` CMS enrichment, site/global features |

Static page JSON order is frontend-owned. The side panel in this CMS form orders blocks on the CMS document; it cannot reorder a static page's local JSON placement. A global section can feed only selected `cmsFields` on a static page, so check the consumer before assuming its position or visibility.

## Verification checklist for editor changes

1. Open Add New and Edit for a content page and a service page. Confirm every top-level section starts collapsed and nested fieldsets/repeaters still appear when expanded.
2. Open and close a preview by mouse and keyboard at desktop and mobile widths.
3. Move a section both directions. Confirm the side panel updates immediately, section data and nested inputs travel with the card, and no order changes occur without an explicit move and save.
4. Test Add, Remove, enable/disable, image picker, repeaters, SEO, validation-error rerender and save. Confirm APIs and public pages show the expected order and only enabled sections.
5. Run backend section/API tests and frontend tests/build where runtimes are available. Do not reset or reseed a populated database to test UI changes.
