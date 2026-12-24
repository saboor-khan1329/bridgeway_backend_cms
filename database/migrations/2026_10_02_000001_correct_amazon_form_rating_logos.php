<?php

use App\Models\ContentBlock;
use App\Models\ContentPage;
use App\Support\ContentFieldStore;
use App\Support\FrontendCache;
use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    public function up(): void
    {
        $pageIds = ContentPage::query()
            ->where('slug', 'like', 'amazon-%')
            ->pluck('id');

        if ($pageIds->isEmpty()) {
            return;
        }

        $changed = false;

        ContentBlock::query()
            ->where('blockable_type', ContentPage::class)
            ->whereIn('blockable_id', $pageIds)
            ->where('type', 'sertHero')
            ->with('fields')
            ->chunkById(100, function ($blocks) use (&$changed): void {
                foreach ($blocks as $block) {
                    $data = $block->cmsData();
                    $ratings = $data['formContent']['ratings'] ?? null;

                    if (! is_array($ratings)) {
                        continue;
                    }

                    $updated = false;

                    if (($ratings[0]['icon'] ?? null) === '/images/service/clutch-review-icon.webp') {
                        $ratings[0]['icon'] = '/images/service/clutch-review-icon.svg';
                        $updated = true;
                    }

                    if (($ratings[1]['icon'] ?? null) === '/images/service/clutch-review-icon.webp') {
                        $ratings[1]['icon'] = '/images/service/google-review-icon.svg';
                        if (($ratings[1]['label'] ?? null) === 'Rated 5/5 stars') {
                            $ratings[1]['label'] = 'Rated 4.8/5 stars';
                        }
                        $updated = true;
                    } elseif (($ratings[1]['icon'] ?? null) === '/website/images/brand-logo-google.webp') {
                        $ratings[1]['icon'] = '/images/service/google-review-icon.svg';
                        $updated = true;
                    }

                    foreach ($ratings as &$rating) {
                        if (($rating['stars'] ?? null) === '/images/service/clutch-review-star.webp') {
                            $rating['stars'] = '/images/service/review-stars.svg';
                            $updated = true;
                        }
                    }
                    unset($rating);

                    if ($updated) {
                        $data['formContent']['ratings'] = $ratings;
                        ContentFieldStore::replace($block, $data);
                        $changed = true;
                    }
                }
            });

        if ($changed) {
            FrontendCache::bump();
        }
    }

    public function down(): void
    {
        // Preserve the current CMS rating assets and labels on rollback.
    }
};
