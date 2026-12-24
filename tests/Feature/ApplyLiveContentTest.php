<?php

namespace Tests\Feature;

use App\Models\Blog;
use App\Models\ContentPage;
use App\Models\Service;
use Database\Seeders\WebsiteContentSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ApplyLiveContentTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_previews_first_then_replaces_sections_and_unpublishes_placeholders(): void
    {
        $this->seed(WebsiteContentSeeder::class);

        $service = Service::whereHas('slug', fn ($query) => $query->where('slug', 'laravel-development-company'))->firstOrFail();
        $service->seo->update(['meta_title' => 'Editor SEO']);
        $service->contentBlocks()->where('type', 'serFaq')->delete();
        ContentPage::create(['slug' => 'service-two', 'title' => 'Placeholder', 'template' => 'amazon-service', 'is_cms_managed' => true, 'status' => true]);
        $blog = Blog::create(['title' => 'Dummy', 'status' => true]);
        $blog->slug()->create(['slug' => 'first-one']);

        $this->artisan('content:apply-live')->assertSuccessful();
        $this->assertSame(0, $service->contentBlocks()->where('type', 'serFaq')->count());
        $this->assertTrue((bool) $blog->fresh()->status);

        $this->artisan('content:apply-live', ['--force' => true])->assertSuccessful();
        $faq = $service->contentBlocks()->where('type', 'serFaq')->firstOrFail()->cmsData();
        $this->assertCount(13, $faq['faqData']);
        $this->assertSame('Editor SEO', $service->fresh()->seo->meta_title);
        $this->assertFalse((bool) $blog->fresh()->status);
        $this->assertFalse((bool) ContentPage::where('slug', 'service-two')->firstOrFail()->status);
        $this->assertSame(3, Blog::where('status', true)->count());
    }

    public function test_only_creates_a_listed_page_that_does_not_exist_yet(): void
    {
        $slug = 'amazon-consulting-services';

        $this->artisan('content:apply-live', ['--only' => $slug])->assertSuccessful();
        $this->assertSame(0, ContentPage::count());

        $this->artisan('content:apply-live', ['--force' => true, '--only' => $slug])->assertSuccessful();
        $this->assertSame([$slug], ContentPage::pluck('slug')->all());
        $this->getJson('/api/frontend/root-pages/'.$slug)->assertOk()
            ->assertJsonPath('data.sections.0.type', 'amzHero')
            ->assertJsonCount(16, 'data.sections')
            ->assertJsonPath('data.seo.title', 'Amazon Consulting Services | Bridgeway Digital');
    }

    public function test_only_limits_the_update_to_the_listed_pages(): void
    {
        $this->seed(WebsiteContentSeeder::class);
        $service = Service::whereHas('slug', fn ($query) => $query->where('slug', 'laravel-development-company'))->firstOrFail();
        $service->contentBlocks()->where('type', 'serFaq')->delete();
        $amazon = ContentPage::where('slug', 'amazon-seo-services')->firstOrFail();
        $amazon->contentBlocks()->where('type', 'amzFaq')->delete();
        $placeholder = ContentPage::create(['slug' => 'service-two', 'title' => 'Placeholder', 'template' => 'amazon-service', 'is_cms_managed' => true, 'status' => true]);

        $this->artisan('content:apply-live', ['--force' => true, '--only' => 'amazon-seo-services'])->assertSuccessful();

        $this->assertSame(1, $amazon->contentBlocks()->where('type', 'amzFaq')->count());
        $this->assertSame(0, $service->contentBlocks()->where('type', 'serFaq')->count());
        $this->assertTrue((bool) $placeholder->fresh()->status);
    }

    public function test_the_amazon_template_form_is_stored_with_its_page_service(): void
    {
        config(['inquiries.spam.enabled' => false]);
        $payload = ['name' => 'Jane Morrison', 'email' => 'jane@example.com', 'phone' => '+1 832 266 0227',
            'budget' => '$2k - $5k', 'country' => 'United States', 'service' => 'Amazon SEO Services'];

        $this->postJson('/api/forms', ['formName' => 'amzContact', 'payload' => $payload])->assertUnprocessable();
        $this->postJson('/api/forms', ['formName' => 'amzContact', 'payload' => $payload + ['deadline' => 'Flexible']])->assertSuccessful();
        $this->assertDatabaseHas('inquiries', ['type_of_service_required' => 'Amazon SEO Services']);
    }

    public function test_the_web_and_marketing_form_takes_a_service_instead_of_a_product_count(): void
    {
        $payload = ['fullName' => 'Jane Morrison', 'email' => 'jane@example.com', 'phone' => '+1 832 266 0227',
            'country' => 'United States', 'budget' => '500 - 1000'];
        $submit = fn (array $extra) => $this->postJson('/api/forms', ['formName' => 'sertHero', 'payload' => $payload + $extra]);

        config(['inquiries.spam.enabled' => false]);
        $submit([])->assertUnprocessable();
        $submit(['brand' => 'Acme', 'service' => 'SEO'])->assertSuccessful();
        $this->assertDatabaseHas('inquiries', ['type_of_service_required' => 'SEO']);
    }
}
