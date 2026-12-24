<?php

namespace Tests\Feature\Admin;

use App\Models\ContentPage;
use App\Models\Service;
use App\Support\SectionDocument;
use App\Support\PageTemplatePresets;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SectionPageManagementTest extends TestCase
{
    use RefreshDatabase;

    private function sections(): array
    {
        return [[
            'id' => 'hero',
            'type' => 'serviceHero',
            'enabled' => true,
            'data' => ['heading' => 'A database heading'],
        ]];
    }

    public function test_admin_can_create_a_root_content_page_with_exact_seo_and_sections(): void
    {
        $this->actingAsAdmin();

        $this->post('/admin/content-pages', [
            'title' => 'Amazon Test',
            'slug' => 'amazon-test',
            'template' => 'amazon-service',
            'sort_order' => 3,
            'status' => '1',
            'meta_title' => 'Exact SEO title',
            'canonical_url' => '/amazon-test',
            'sections' => $this->sections(),
        ])->assertRedirect();

        $page = ContentPage::query()->where('slug', 'amazon-test')->with('contentBlocks')->firstOrFail();
        $this->assertSame('Exact SEO title', $page->seo->meta_title);
        $this->assertSame('/amazon-test', $page->seo->canonical_url);
        $this->assertSame('A database heading', $page->contentBlocks->first()->cmsData()['heading']);
    }

    public function test_admin_can_create_a_slug_routed_service_page(): void
    {
        $this->actingAsAdmin();

        $this->post('/admin/service-pages', [
            'title' => 'New Development Service',
            'slug' => 'new-development-service',
            'short_description' => 'A summary.',
            'status' => '1',
            'sections' => $this->sections(),
        ])->assertRedirect();

        $service = Service::query()->whereHas('slug', fn ($query) => $query->where('slug', 'new-development-service'))->with('contentBlocks')->firstOrFail();
        $this->assertSame('A database heading', $service->contentBlocks->first()->cmsData()['heading']);
    }

    public function test_unsupported_section_type_is_rejected(): void
    {
        $this->actingAsAdmin();

        $this->from('/admin/content-pages/create')->post('/admin/content-pages', [
            'title' => 'Bad Page',
            'slug' => 'bad-page',
            'template' => 'service',
            'status' => '1',
            'sections' => [['id' => 'bad', 'type' => 'removedComponent', 'enabled' => true, 'data' => []]],
        ])->assertRedirect('/admin/content-pages/create')->assertSessionHasErrors('sections.0.type');

        $this->assertDatabaseMissing('content_pages', ['slug' => 'bad-page']);
    }

    public function test_dashboard_exposes_only_the_active_bridgeway_content_areas(): void
    {
        $this->actingAsAdmin();

        $this->get('/admin')
            ->assertOk()
            ->assertSee('Content Pages')
            ->assertSee('Service Pages')
            ->assertSee('Blogs')
            ->assertDontSee('Locations')
            ->assertDontSee('Onboarding Portal');
    }

    public function test_admin_can_save_page_level_custom_schema_and_image_metadata(): void
    {
        $this->actingAsAdmin();

        $customSchema = [
            '@context' => 'https://schema.org',
            '@type' => 'ProfessionalService',
            'name' => 'Custom Amazon Page Schema',
        ];

        $sectionsWithImage = [[
            'id' => 'hero',
            'type' => 'serviceHero',
            'enabled' => true,
            'data' => [
                'heading' => 'Amazon Store Hero',
                'image' => [
                    'src' => '/images/amazon-hero.webp',
                    'alt' => 'Amazon Store Growth',
                    'title' => 'Growth Chart',
                    'caption' => 'Year-over-year revenue',
                    'width' => 1200,
                    'height' => 800,
                ],
            ],
        ]];

        $response = $this->post('/admin/content-pages', [
            'title' => 'Amazon Scaling Services',
            'slug' => 'amazon-scaling-services',
            'template' => 'amazon-service',
            'sort_order' => 1,
            'status' => '1',
            'enable_schema' => '1',
            'schema' => json_encode($customSchema),
            'meta_title' => 'Scale on Amazon Fast',
            'canonical_url' => '/amazon-scaling-services',
            'sections' => $sectionsWithImage,
        ]);

        $response->assertRedirect();

        $page = ContentPage::query()->where('slug', 'amazon-scaling-services')->with(['seo', 'contentBlocks'])->firstOrFail();
        $this->assertTrue((bool) $page->seo->enable_schema);
        $this->assertSame($customSchema, $page->seoApi()['schema']);

        $blockData = $page->contentBlocks->first()->cmsData();
        $this->assertSame('/images/amazon-hero.webp', $blockData['image']['src']);
        $this->assertSame('Amazon Store Growth', $blockData['image']['alt']);
        $this->assertSame('Growth Chart', $blockData['image']['title']);
        $this->assertSame('Year-over-year revenue', $blockData['image']['caption']);
        $this->assertSame(1200, (int) $blockData['image']['width']);
        $this->assertSame(800, (int) $blockData['image']['height']);
    }

    public function test_edit_view_contains_page_level_schema_override_and_file_manager_controls(): void
    {
        $this->actingAsAdmin();

        $page = ContentPage::create([
            'slug' => 'amazon-fba-setup',
            'title' => 'Amazon FBA Setup',
            'template' => 'amazon-service',
            'status' => true,
            'is_cms_managed' => true,
            'sort_order' => 2,
        ]);

        $response = $this->get("/admin/content-pages/{$page->id}/edit");

        $response->assertOk();
        $response->assertSee('Page-Level Schema Configuration');
        $response->assertSee('Format / Validate JSON');
        $response->assertSee('Insert Starter Schema');
        $response->assertSee('Browse File Manager');
    }

    public function test_section_editor_starts_collapsed_with_previews_and_a_placement_panel(): void
    {
        $this->actingAsAdmin();

        $this->get('/admin/content-pages/create')
            ->assertOk()
            ->assertSee('id="cms-section-body-0" hidden', false)
            ->assertSee('id="cms-placement-list"', false)
            ->assertSee('section-previews/sertHero.webp', false);

        $page = ContentPage::create([
            'slug' => 'editor-preview-test',
            'title' => 'Editor preview test',
            'template' => 'amazon-service',
            'status' => true,
            'is_cms_managed' => true,
        ]);
        SectionDocument::sync($page, [[
            'id' => 'hero', 'type' => 'serviceHero', 'enabled' => true,
            'data' => ['heading' => 'Existing hero'],
        ]]);

        $this->get("/admin/content-pages/{$page->id}/edit")
            ->assertOk()
            ->assertSee('id="cms-section-body-0" hidden', false)
            ->assertSee('aria-expanded="false"', false)
            ->assertSee('id="cms-placement-list"', false)
            ->assertSee('section-previews/serviceHero.webp', false)
            ->assertSee('Existing hero');
    }

    public function test_section_reorder_preserves_nested_fields_and_controls_public_order(): void
    {
        $this->actingAsAdmin();

        $page = ContentPage::create([
            'slug' => 'editor-order-test',
            'title' => 'Editor order test',
            'template' => 'amazon-service',
            'status' => true,
            'is_cms_managed' => true,
        ]);
        $hero = ['id' => 'hero', 'type' => 'serviceHero', 'enabled' => true, 'data' => ['heading' => 'Keep hero']];
        $faq = ['id' => 'faq', 'type' => 'serFaq', 'enabled' => true, 'data' => [
            'MainTitle' => 'Questions',
            'faqData' => [['question' => 'First question', 'answer' => 'First answer']],
        ]];
        SectionDocument::sync($page, [$hero, $faq]);

        $this->put("/admin/content-pages/{$page->id}", [
            'title' => $page->title,
            'slug' => $page->slug,
            'template' => $page->template,
            'status' => '1',
            'sections' => [$faq, $hero],
        ])->assertRedirect()->assertSessionHasNoErrors();

        $this->assertSame(['faq', 'hero'], $page->fresh()->contentBlocks->pluck('section_key')->all());
        $this->assertSame('First answer', $page->fresh()->contentBlocks->first()->cmsData()['faqData'][0]['answer']);
        $this->getJson('/api/frontend/pages/editor-order-test')
            ->assertOk()
            ->assertJsonPath('data.sections.0.id', 'faq')
            ->assertJsonPath('data.sections.1.id', 'hero');
    }

    public function test_service_page_editor_uses_the_same_collapsed_section_controls(): void
    {
        $this->actingAsAdmin();

        $service = Service::create(['title' => 'Editor service', 'status' => true]);
        $service->slug()->create(['slug' => 'editor-service']);
        SectionDocument::sync($service, [[
            'id' => 'hero', 'type' => 'serviceHero', 'enabled' => true,
            'data' => ['heading' => 'Service heading'],
        ]]);

        $this->get("/admin/service-pages/{$service->id}/edit")
            ->assertOk()
            ->assertSee('id="cms-section-body-0" hidden', false)
            ->assertSee('id="cms-placement-list"', false)
            ->assertSee('section-previews/serviceHero.webp', false)
            ->assertSee('Service heading');
    }

    public function test_service_page_draft_controls_do_not_change_the_normal_save_transaction(): void
    {
        $this->actingAsAdmin();

        $this->get('/admin/service-pages/create')
            ->assertOk()
            ->assertSee('id="cms-save-draft"', false)
            ->assertSee('service-page-drafts.js');

        $this->post('/admin/service-pages', [
            'title' => 'Draft transaction test',
            'slug' => 'draft-transaction-test',
            'status' => '1',
            'draft_revision' => 'draft-create-123',
            'sections' => $this->sections(),
        ])->assertRedirect()->assertSessionHas('service_draft_commit', [
            'route' => 'admin.service-pages', 'owner' => 'new', 'revision' => 'draft-create-123',
        ]);

        $service = Service::query()->whereHas('slug', fn ($query) => $query->where('slug', 'draft-transaction-test'))->firstOrFail();
        $this->get("/admin/service-pages/{$service->id}/edit")
            ->assertOk()
            ->assertSee('id="cms-save-draft"', false)
            ->assertSee('A database heading');

        $this->from("/admin/service-pages/{$service->id}/edit")
            ->put("/admin/service-pages/{$service->id}", [
                'title' => 'Draft transaction test',
                'slug' => 'draft-transaction-test',
                'status' => '1',
                'draft_revision' => 'draft-invalid-456',
                'sections' => [['id' => 'hero', 'type' => 'removedComponent', 'enabled' => true, 'data' => []]],
            ])->assertRedirect()->assertSessionHasErrors('sections.0.type')->assertSessionMissing('service_draft_commit');
        $this->assertSame('A database heading', $service->fresh()->contentBlocks->first()->cmsData()['heading']);

        $this->put("/admin/service-pages/{$service->id}", [
            'title' => 'Draft transaction test',
            'slug' => 'draft-transaction-test',
            'status' => '1',
            'draft_revision' => 'draft-update-789',
            'sections' => [[
                'id' => 'hero', 'type' => 'serviceHero', 'enabled' => true,
                'data' => ['heading' => 'Intentionally saved heading'],
            ]],
        ])->assertRedirect()->assertSessionHas('service_draft_commit', [
            'route' => 'admin.service-pages', 'owner' => (string) $service->id, 'revision' => 'draft-update-789',
        ]);
        $this->assertSame('Intentionally saved heading', $service->fresh()->contentBlocks->first()->cmsData()['heading']);
    }

    public function test_development_service_editor_uses_the_same_draft_scope_and_save_marker(): void
    {
        $this->actingAsAdmin();

        $this->get('/admin/development-services/create')
            ->assertOk()
            ->assertSee('data-draft-route="admin.development-services"', false)
            ->assertSee('id="cms-save-draft"', false);

        $this->post('/admin/development-services', [
            'title' => 'Development draft test',
            'slug' => 'development-draft-test',
            'status' => '1',
            'draft_revision' => 'development-create-123',
            'sections' => $this->sections(),
        ])->assertRedirect()->assertSessionHas('service_draft_commit', [
            'route' => 'admin.development-services', 'owner' => 'new', 'revision' => 'development-create-123',
        ]);
    }

    public function test_add_page_exposes_both_presets_without_removing_the_existing_blank_builder(): void
    {
        $this->actingAsAdmin();

        $this->get('/admin/content-pages/create')
            ->assertOk()
            ->assertSee('Development Template')
            ->assertSee('Amazon Template')
            ->assertSee('id="cms-sections"', false)
            ->assertSee('section-previews/sertHero.webp', false);

        $this->assertCount(20, PageTemplatePresets::sections(PageTemplatePresets::DEVELOPMENT));
        $this->assertCount(16, PageTemplatePresets::sections(PageTemplatePresets::AMAZON));
    }

    public function test_preset_blueprints_match_the_existing_authored_templates(): void
    {
        foreach ([
            PageTemplatePresets::DEVELOPMENT => 'services/e-commerce-website-development.json',
            PageTemplatePresets::AMAZON => 'pages/amazon-ppc-management-services.json',
        ] as $preset => $fixture) {
            $authored = json_decode(file_get_contents(database_path('seeders/content/'.$fixture)), true, 512, JSON_THROW_ON_ERROR);
            $expected = array_map(static fn (array $section): array => [
                'id' => $section['id'], 'type' => $section['type'],
            ], $authored['sections']);
            $actual = array_map(static fn (array $section): array => [
                'id' => $section['id'], 'type' => $section['type'],
            ], PageTemplatePresets::sections($preset));
            $this->assertSame($expected, $actual);
        }
    }

    public function test_selected_presets_open_the_existing_builder_with_the_authored_section_order(): void
    {
        $this->actingAsAdmin();

        $development = $this->get('/admin/development-services/create?preset=development')->assertOk()
            ->assertSee('data-section-type="serviceHero"', false)
            ->assertSee('data-section-type="serContactForm"', false)
            ->assertSee('id="cms-placement-list"', false);
        $amazon = $this->get('/admin/amazon-services/create?preset=amazon')->assertOk()
            ->assertSee('data-section-type="amzHero"', false)
            ->assertSee('data-section-type="amzContact"', false)
            ->assertSee('section-previews/amzHero.webp', false)
            ->assertSee('id="cms-placement-list"', false);

        $this->assertSame(20, substr_count($development->getContent(), 'class="card cms-section mb-3"'));
        $this->assertSame(16, substr_count($amazon->getContent(), 'class="card cms-section mb-3"'));
        $this->assertSame('hero', PageTemplatePresets::sections(PageTemplatePresets::DEVELOPMENT)[0]['id']);
        $this->assertSame('serContactForm', PageTemplatePresets::sections(PageTemplatePresets::DEVELOPMENT)[19]['type']);
        $this->assertLessThan(1000, preg_match_all('/\bname="/', $development->getContent()));
        $this->assertLessThan(1000, preg_match_all('/\bname="/', $amazon->getContent()));
        $this->assertDatabaseCount('services', 0);
        $this->assertDatabaseCount('content_pages', 0);
    }

    public function test_amazon_preset_is_saved_and_its_template_cannot_be_changed_on_edit(): void
    {
        $this->actingAsAdmin();
        $sections = PageTemplatePresets::sections(PageTemplatePresets::AMAZON);
        $sections[0]['data']['heading'] = 'New Amazon hero';

        $this->post('/admin/amazon-services', [
            'title' => 'New Amazon Page', 'slug' => 'new-amazon-page',
            'template' => 'amazon-service', 'status' => '1', 'sections' => $sections,
        ])->assertRedirect()->assertSessionHasNoErrors();

        $page = ContentPage::query()->where('slug', 'new-amazon-page')->firstOrFail();
        $this->assertSame('amazon-service', $page->template);
        $this->assertSame(16, $page->contentBlocks()->count());
        $this->getJson('/api/frontend/pages/new-amazon-page')
            ->assertOk()->assertJsonPath('data.template', 'amazon-service')
            ->assertJsonPath('data.sections.0.id', 'hero')
            ->assertJsonPath('data.sections.15.id', 'contact');

        $this->get("/admin/amazon-services/{$page->id}/edit")
            ->assertOk()->assertSee('Amazon Template')->assertSee('(locked)')
            ->assertDontSee('name="template"', false)
            ->assertDontSee('Template preset');

        $sections[0]['data']['heading'] = 'Edited Amazon hero';
        $this->put("/admin/amazon-services/{$page->id}", [
            'title' => $page->title, 'slug' => $page->slug, 'status' => '1', 'sections' => $sections,
        ])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame('amazon-service', $page->fresh()->template);
        $this->assertSame('Edited Amazon hero', $page->fresh()->contentBlocks->first()->cmsData()['heading']);

        $this->from("/admin/amazon-services/{$page->id}/edit")
            ->put("/admin/amazon-services/{$page->id}", [
                'title' => $page->title, 'slug' => $page->slug,
                'template' => 'contact', 'sections' => $sections,
            ])->assertRedirect()->assertSessionHasErrors('template');
        $this->assertSame('amazon-service', $page->fresh()->template);

        $this->put("/admin/reusable-sections/{$page->id}", [
            'title' => $page->title, 'slug' => $page->slug,
            'template' => 'global', 'sections' => $sections,
        ])->assertNotFound();
    }

    public function test_development_preset_uses_the_existing_service_owner_and_remains_editable(): void
    {
        $this->actingAsAdmin();
        $sections = PageTemplatePresets::sections(PageTemplatePresets::DEVELOPMENT);
        $sections[0]['data']['heading'] = 'New development hero';

        $this->post('/admin/development-services', [
            'title' => 'New Development Page', 'slug' => 'new-development-page',
            'status' => '1', 'sections' => $sections,
        ])->assertRedirect()->assertSessionHasNoErrors();

        $service = Service::query()->whereHas('slug', fn ($query) => $query->where('slug', 'new-development-page'))->firstOrFail();
        $this->assertSame(20, $service->contentBlocks()->count());
        $this->getJson('/api/frontend/service-pages/new-development-page')
            ->assertOk()->assertJsonPath('data.template', 'inner-service')
            ->assertJsonPath('data.sections.0.id', 'hero')
            ->assertJsonPath('data.sections.19.id', 'ser-contact-form');

        $this->get("/admin/development-services/{$service->id}/edit")
            ->assertOk()->assertSee('Development Template')->assertSee('(locked)')
            ->assertDontSee('Template preset');

        $sections[0]['data']['heading'] = 'Edited development hero';
        $this->put("/admin/development-services/{$service->id}", [
            'title' => $service->title, 'slug' => 'new-development-page',
            'status' => '1', 'sections' => $sections,
        ])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame('Edited development hero', $service->fresh()->contentBlocks->first()->cmsData()['heading']);
    }

    public function test_generic_content_page_template_is_locked_after_creation_too(): void
    {
        $this->actingAsAdmin();
        $page = ContentPage::create([
            'slug' => 'locked-content-page', 'title' => 'Locked content page',
            'template' => 'contact', 'status' => true, 'is_cms_managed' => true,
        ]);
        SectionDocument::sync($page, $this->sections());

        $this->get("/admin/content-pages/{$page->id}/edit")
            ->assertOk()->assertSee('(locked)')->assertDontSee('name="template"', false);
        $this->from("/admin/content-pages/{$page->id}/edit")
            ->put("/admin/content-pages/{$page->id}", [
                'title' => $page->title, 'slug' => $page->slug,
                'template' => 'amazon-service', 'sections' => $this->sections(),
            ])->assertRedirect()->assertSessionHasErrors('template');

        $this->assertSame('contact', $page->fresh()->template);
    }

    public function test_reusable_global_section_still_updates_without_a_template_input(): void
    {
        $this->actingAsAdmin();
        $page = ContentPage::create([
            'slug' => 'shared-footer', 'title' => 'Shared footer',
            'template' => 'global', 'status' => true, 'is_cms_managed' => true,
        ]);
        SectionDocument::sync($page, $this->sections());
        $sections = $this->sections();
        $sections[0]['data']['heading'] = 'Updated shared heading';

        $this->get("/admin/reusable-sections/{$page->id}/edit")
            ->assertOk()->assertSee('(locked)')->assertDontSee('name="template"', false);
        $this->put("/admin/reusable-sections/{$page->id}", [
            'title' => $page->title, 'slug' => $page->slug,
            'status' => '1', 'sections' => $sections,
        ])->assertRedirect()->assertSessionHasNoErrors();

        $this->assertSame('global', $page->fresh()->template);
        $this->assertSame('Updated shared heading', $page->fresh()->contentBlocks->first()->cmsData()['heading']);
    }
}
