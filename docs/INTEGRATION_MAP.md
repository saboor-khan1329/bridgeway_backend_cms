# Backend and frontend integration map

This is a source-checked map for the current checkout. It distinguishes **direct Next consumer** from **backend API available** and **admin/operational**. The absence of a call in `frontend/src` does not prove an endpoint has no external consumers. Before changing a field, follow its Eloquent model, API formatter and React section/mapper.

## Direct calls made by the checked-in Next app

`frontend/src/config/apiEndpoints.js` lists all CMS paths used by `frontend/src/services`. The direct set is:

| Laravel API | Next owner | Data used |
| --- | --- | --- |
| `/frontend/site` | `siteService`, root `layout.js` | Header, footer, contact, country options, global floating CTA, site metadata. |
| `/frontend/globals/{slug}` | `staticPageService` | Fields named by `cmsFields` in frontend-owned JSON page sections. Static JSON retains section position and non-CMS fields. |
| `/frontend/pages/{slug}` | `pageDataService`, explicit CMS page routes, `blogService` | CMS page sections, status and metadata; `blogs` page also supplies blog hero data. |
| `/frontend/root-pages/{slug}` and `/slugs` | `pageDataService`, `[slug]` | Root CMS pages and service aliases, with exclusion of explicit routes. |
| `/frontend/service-pages/{slug}` and `/slugs` | `servicePageService`, `service/[slug]` | Development service sections and metadata. |
| `/frontend/blog-index`, `/frontend/blogs`, `/frontend/blogs/recent`, `/frontend/blogs/{slug}` | `blogService`, blog index/detail and embedded blog cards | Listing, pagination, featured/recent posts, article body, relations, SEO and FAQ content. |
| POST `/forms` | Next `/api/forms` via `serverFormService` | Six named public forms; backend validates and persists inquiries, optional files and notifications. |

The browser posts to Next `/api/forms`, not directly to the Laravel host. `frontend/src/services/api/serverApiClient.js` applies `API_BASE_URL`; `cmsApi` unwraps the `{success,data}` envelope. Next request tags and `/api/revalidate` complement Laravel `FrontendCache` invalidation.

## Admin module to public effect

| Admin area and source | Verified public connection in this checkout |
| --- | --- |
| CMS/Content Pages, Amazon Services, Development/Service Pages | Direct: `ContentPage` or `Service` -> typed `ContentBlock` fields -> page/service API -> Next mapper and section registry. Exact section order and `enabled` state are public behavior. |
| Reusable Sections & Globals | Direct for static page `cmsFields` and site globals. These do not own static page layout order. Contact `get-a-free-quote` uses a routable content page. |
| Blogs | Direct: blog APIs and Next listing/detail/recent cards. Blog categories, author, linked posts, SEO and FAQs are formatted in `BlogPageController`. |
| Navigation and Site Settings | Direct through `/frontend/site` to header, footer, contact data, country choices and floating CTA. The standalone `/frontend/navigation` API is also available. |
| SEO Configurator and page SEO | Direct via `FrontendSeoPresenter`/`FrontendSchemaBuilder` into page/blog API payloads and Next metadata/JSON-LD output. |
| Forms, Inquiries and notification settings | Direct submission path through Next form proxy to Laravel `/forms`; admin screens manage persisted inquiries and attachment downloads. |
| File Manager and media fields | Indirect direct-page effect: admin picker supplies paths for section images and SEO images; page APIs pass them to public components. |
| Services, sectors, locations, categories, generic pages, FAQs, testimonials/reviews | Their legacy admin models and public APIs exist (`/frontend/services/...`, `/sectors/...`, `/locations/...`, `/categories/...`). The current Next `apiEndpoints.js` has no direct calls to these legacy page endpoints. Some records/relations are formatted into APIs used elsewhere, such as blog categories/FAQs. Keep these features until all consumers and data have been checked. |
| Redirects, slugs, route manifest | Laravel has public lookup/manifest endpoints and admin records; current `frontend/src/proxy.js` uses local invalid-page rules rather than calling them. |
| Service Finder: areas, sites, coverage, import, leads, searches, usage, settings | Backend has public finder read/write APIs and a substantial admin workflow. The current Next `src` has no direct finder API call. This does not rule out other clients. |
| Onboarding forms and submissions | Backend has public config/submit APIs and admin review/download/PDF flows. The current Next `src` has no direct onboarding API call. |
| Excel management, users, system health, mail dispatch | Admin/operational flows. Excel imports can mutate content subsequently exposed by APIs; users control admin access; mail dispatch handles form/finder notifications. |

## Sections: exact coupling

`FrontendSectionRegistry::TYPES` matches keys in Next `PAGE_SECTION_REGISTRY` (enforced by `FrontendSectionRegistryTest`). `FrontendSectionSchema::FIELDS` declares each type's editable nested shape. `ContentFieldStore` stores paths and types, so arrays/repeaters and booleans survive round trips. `FrontendSectionPresenter` derives a limited value for `revenueCalculate`; other section data is read from `cmsData`. `PageSectionMapper` chooses data or named props per type and renders in API array order. Changing a field name must be reviewed in all four places and in the component itself.

The current admin section editor is shared by five controllers. Their validation and `SectionDocument::sync` write every submitted section in position order. The public API reads active blocks sorted by `sort_order` then `id`. `ContentPage.sort_order` is page listing order; it must not be conflated with block order.
