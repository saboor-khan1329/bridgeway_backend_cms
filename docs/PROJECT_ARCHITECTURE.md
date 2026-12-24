# Bridgeway Digital project guide

This document describes the checked-in implementation as of 2026-10-01. The structured cross-application guide starts at [project docs](../../docs/README.md). Read this note with [SECTION_EDITOR.md](SECTION_EDITOR.md) and [INTEGRATION_MAP.md](INTEGRATION_MAP.md) before changing content management. The older `frontend/README.md` contains outdated framework versions and folder descriptions; the package manifests and source code are authoritative.

## System at a glance

| Part | Runtime and responsibility | Main entry points |
| --- | --- | --- |
| `backend/` | Laravel 10 / PHP 8.1+ CMS, PostgreSQL, server-rendered admin, JSON APIs, validation, persistence, SEO, email, uploads, finder | `routes/web.php`, `routes/api.php`, `app/Http/Controllers`, `app/Models` |
| `frontend/` | Next.js 16 App Router / React 19 public site, server-side CMS reads, static page documents, section components, forms | `src/app`, `src/services`, `src/components/page-template` |
| Shared contract | JSON responses shaped `{success:true,data:...}`; section objects `{id,type,enabled,data}`; section type names match both registries | `backend/app/Support/FrontendSectionRegistry.php`, `frontend/src/components/page-template/sectionRegistry.js` |

The public site reads Laravel through `API_BASE_URL`, usually `http://127.0.0.1:8000/api`. Admin HTML is served by Laravel under `/admin` after session authentication. The browser submits public forms to same-origin Next `/api/forms`, which forwards them to Laravel. This is one CMS, not a second content platform.

## Repository map

### Backend

- `app/Http/Controllers/Admin`: resource screens for CMS pages, Amazon and development services, reusable sections, blogs, categories, services, locations, menus, settings, SEO, forms/inquiries, redirects, uploads, Excel, onboarding and service finder. The four section-page controllers share `resources/views/admin/section-pages/form.blade.php`.
- `app/Http/Controllers/Api/Frontend`: public read APIs for page types, navigation/site settings, blogs, location/category/service pages, route manifests, redirects and finder. `BaseFrontendController` supplies response/error/cache helpers.
- `app/Http/Controllers/Api`: public form, inquiry, onboarding, finder lead and sitemap write/read endpoints.
- `app/Models`: Eloquent records. `ContentPage` owns routable or global CMS page documents. `Service` owns development service sections. `ContentBlock` is a polymorphic ordered section and `ContentBlockField` stores typed nested values. Other models hold blogs, categories, locations, assets, SEO, navigation, inquiries, finder and onboarding state.
- `app/Support`: section schemas, validation/storage/presentation, content ownership, SEO formatting/defaults/schema, cache invalidation, site path and media helpers.
- `app/Services`: Excel import/export, finder coverage/geocoding/import/search, mail dispatch, onboarding, file management and cross-content links.
- `database/migrations`: schema history; especially the 2026-09 content page/section migrations. `database/seeders/content`: initial content fixtures only, never runtime content or a live backup.
- `resources/views/admin`: Blade admin UI; `resources/views/template/main.blade.php` is the shared layout. `resources/js` and `resources/css` are Vite assets.
- `tests`: Laravel unit/feature coverage, including section schema/registry, admin section persistence and public page APIs.

### Frontend

- `src/app`: public routes and route handlers. Explicit routes own home, about, portfolio, SEO, animation, legal, contact, Amazon, blogs, and service landing pages; `[slug]` and `service/[slug]` handle CMS roots and development service pages.
- `src/data/pages/*.json`: frontend-owned static page layout/copy/metadata. `cmsFields` declares selected fields to resolve from CMS global documents; it does not hold duplicate CMS values.
- `src/services`: server loaders for pages, static pages, blogs and site data; `api` holds the CMS clients. Forms have client and server proxy services.
- `src/mappers`: API payload normalization, section data compatibility, site/navigation and blog presentation.
- `src/components/page-template`: `JsonPageTemplate` uses `PageSectionMapper` and `sectionRegistry` to render each section in array order. `PageStructuredData` emits JSON-LD.
- `src/app/**/components` and SCSS: actual public section UI. `src/components` holds shared navigation, footer and floating calls to action.
- `public`: local images, icons and video. `tests`: Vitest coverage of API contracts, mapping, presentation, revalidation and forms.

## Content ownership and public rendering

1. **Frontend-owned static pages**: home, about, portfolio, digital marketing, video animation, non-Amazon SEO, privacy and terms use explicit routes and `src/data/pages`. `staticPageService` loads the local document, resolves any declared `cmsFields` from `/api/frontend/globals/{slug}-sections`, and maps it for `JsonPageTemplate`. The static JSON controls layout order; changing a global document's section order does not reorder the static page. Static SEO is frontend-owned. `StaticPageOwnership` reserves these slugs from CMS routes.
2. **CMS content pages**: Amazon pages, contact, blog index content and other root CMS pages are `content_pages` with `is_cms_managed=true`. Public `/api/frontend/pages/{slug}` returns published page identity, SEO and active ordered sections. `RootPageController` resolves root URLs; content pages take precedence over same-slug service aliases. Explicit frontend routes may call CMS loaders even though their URL is explicit.
3. **Development services**: `services` records with slug and typed `content_blocks` render through `/api/frontend/service-pages/{slug}` and `service/[slug]` or root aliases. The admin has `service-pages` and `development-services` views of this same owner model.
4. **Legacy entity pages**: services/sectors, locations, categories and generic pages have older models/controllers and APIs. Their older content block types and linked records are separate from the typed section-page editor. Do not delete them based on the section registry alone.
5. **Blogs**: CMS blog/category records drive listing, article pages, related cards and metadata. The static page's blog-card section may use CMS global data. Blog index content can itself be a CMS content page.
6. **Site shell**: `/api/frontend/site` provides navigation, footer, contact, country choices, metadata and global floating CTA content. `src/app/layout.js` obtains it through `siteService` and renders `Navigation`, `Footer` and `FloatingCtas`.

The renderer passes a section's `data` either as a single `data` prop or as named props, as declared by `sectionRegistry`. `sectionDataMapper` repairs known array/object field shapes. The backend registry and frontend registry are intentionally checked by a test. A type absent from the frontend registry cannot render. Disabled blocks are omitted by public APIs; they remain in the admin editor.

### Main request flow

```text
Admin Blade form -> controller validates -> SectionDocument::fromInput
  -> DB transaction -> SectionDocument::sync -> content_blocks + content_block_fields
  -> FrontendCache version bump + revalidation webhook
Public Next route -> service loader -> Laravel /api/frontend/... -> ordered active blocks
  -> mapper -> JsonPageTemplate -> PageSectionMapper -> React section component
```

## CMS page data model and invariants

`content_pages` stores title, slug, template, status, page sort order and CMS ownership. `services` uses a polymorphic `slugs` relation instead of a direct slug column. SEO lives in polymorphic `seo_metas`. A page's **sort order** controls page listings; a block's **sort_order** controls sections within that page. They are distinct.

`content_blocks` belongs polymorphically to a `ContentPage` or `Service`, has `section_key`, `type`, `is_active` and `sort_order`. Its nested data lives as path/type/value rows in `content_block_fields`. `ContentFieldStore` normalizes typed data against the current owned block or `FrontendSectionSchema`, flattens it on write and reconstructs it on read. Repeater arrays and objects are therefore real structured fields. `SectionDocument::sync` updates blocks by stable `section_key`, assigns order by submitted array position and removes missing sections. The editor must submit all existing sections to avoid deletion. Section IDs must stay unique and URL safe.

`FrontendSectionSchema` defines blank editor field shapes, not authored copy. Existing owned data is used as the prototype on update. Seeder JSON creates initial records and must never overwrite later editorial changes. Images may be root-relative public files or CMS upload paths; the admin file picker edits fields, while public mappers/components consume their values.

## Other backend/front-end connections

| Backend feature | Public consumer / behavior |
| --- | --- |
| SEO metadata and configurator | Page/blog/service API presenters produce metadata and JSON-LD; Next `generateMetadata` and `PageStructuredData` render them. |
| Navigation, settings, contact, countries | `/frontend/site` -> `siteService` -> layout, menus, footer, forms and floating CTA. |
| Forms/inquiries | Next `/api/forms` and form hooks -> Laravel `/api/forms`; validation, spam checks, optional private attachments, inquiry persistence and notification mail. |
| Blogs and categories | `/frontend/blog-index`, `/blogs`, `/blogs/recent`, `/blogs/{slug}` -> blog services/listing/detail/cards. |
| Redirects and route manifest | Backend exposes these APIs; the checked-in Next `src/proxy.js` uses local invalid-page rules and has no direct call to them. Other consumers may exist outside this checkout. |
| Service finder | Backend exposes finder read/search/usage/lead APIs and admin workflows. No direct finder API call appears in the checked-in Next `src`. |
| Onboarding | Backend exposes config/submit APIs, private submissions/files and admin review. No direct onboarding API call appears in the checked-in Next `src`. |
| Media/file manager | Admin picker and image fields; public URLs are rendered in section components and SEO. |
| Revalidation | Model saves/deletes bump `FrontendCache`; configured webhook calls Next `/api/revalidate`. Next also uses tagged time-based caching. |

Backend CRUD features without a direct section component can still feed API payloads, SEO, navigation, links, finder or forms. Trace API and frontend consumers before removing or renaming one.

## Running and checking

Copy each `.env.example` to a local environment file and configure the PostgreSQL/database, app key, backend URL, frontend API URL and matching revalidation secrets. Backend dependencies use Composer; frontend dependencies use npm. Normal commands are `php artisan migrate`, `php artisan serve`, `npm run dev`, `php artisan test`, `npm test`, and `npm run build` from their respective directories. Never use `migrate:fresh` on existing content. The public build needs a reachable API for routes that prerender.

On the analyzed Windows host both local servers answered at `localhost:3000` and `127.0.0.1:8000`. PHP was installed in Laragon but absent from `PATH`; run Artisan with the Laragon PHP executable or add it to your local `PATH`. Verify deployment URLs and credentials in environment files, not in this guide.
