<?php

namespace Tests\Feature;

use App\Models\ContentBlock;
use App\Models\ContentPage;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AmazonRatingLogoMigrationTest extends TestCase
{
    use RefreshDatabase;

    public function test_only_legacy_amazon_rating_assets_are_corrected(): void
    {
        config(['frontend.cache.enabled' => false]);

        $legacy = $this->pageWithRatings('amazon-legacy-service', [
            ['icon' => '/images/service/clutch-review-icon.webp', 'stars' => '/images/service/clutch-review-star.webp', 'label' => 'Rated 5/5 stars'],
            ['icon' => '/images/service/clutch-review-icon.webp', 'stars' => '/images/service/clutch-review-star.webp', 'label' => 'Rated 5/5 stars'],
        ]);
        $custom = $this->pageWithRatings('amazon-custom-service', [
            ['icon' => '/custom/clutch.svg', 'stars' => '/custom/stars.svg', 'label' => 'Custom first rating'],
            ['icon' => '/custom/google.svg', 'stars' => '/custom/stars.svg', 'label' => 'Custom second rating'],
        ]);
        $other = $this->pageWithRatings('service-two', [
            ['icon' => '/images/service/clutch-review-icon.webp', 'stars' => '/images/service/clutch-review-star.webp', 'label' => 'Rated 5/5 stars'],
            ['icon' => '/images/service/clutch-review-icon.webp', 'stars' => '/images/service/clutch-review-star.webp', 'label' => 'Rated 5/5 stars'],
        ]);

        $migration = require database_path('migrations/2026_10_02_000001_correct_amazon_form_rating_logos.php');
        $migration->up();

        $legacyRatings = $legacy->contentBlocks()->first()->cmsData()['formContent']['ratings'];
        $this->assertSame('/images/service/clutch-review-icon.svg', $legacyRatings[0]['icon']);
        $this->assertSame('/images/service/google-review-icon.svg', $legacyRatings[1]['icon']);
        $this->assertSame('/images/service/review-stars.svg', $legacyRatings[1]['stars']);
        $this->assertSame('Rated 4.8/5 stars', $legacyRatings[1]['label']);
        $this->assertSame('/custom/google.svg', $custom->contentBlocks()->first()->cmsData()['formContent']['ratings'][1]['icon']);
        $this->assertSame('/images/service/clutch-review-icon.webp', $other->contentBlocks()->first()->cmsData()['formContent']['ratings'][1]['icon']);

        $this->getJson('/api/frontend/pages/amazon-legacy-service')
            ->assertOk()
            ->assertJsonPath('data.sections.0.data.formContent.ratings.1.icon', '/images/service/google-review-icon.svg');
    }

    private function pageWithRatings(string $slug, array $ratings): ContentPage
    {
        $page = ContentPage::create([
            'slug' => $slug,
            'title' => $slug,
            'template' => 'amazon-service',
            'status' => true,
            'is_cms_managed' => true,
        ]);

        ContentBlock::create([
            'blockable_type' => ContentPage::class,
            'blockable_id' => $page->id,
            'section_key' => 'hero',
            'type' => 'sertHero',
            'data' => ['formContent' => ['ratings' => $ratings]],
            'sort_order' => 0,
            'is_active' => true,
        ]);

        return $page;
    }
}
