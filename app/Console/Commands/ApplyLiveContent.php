<?php

namespace App\Console\Commands;

use App\Models\Blog;
use App\Models\ContentPage;
use App\Models\Service;
use App\Support\FrontendCache;
use App\Support\SectionDocument;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;

/**
 * Brings an already-seeded database in line with the live-site content fixtures.
 *
 * WebsiteContentSeeder never touches existing records, so updated fixtures only
 * reach a fresh database. This command replaces the sections of the listed pages
 * and unpublishes (never deletes) records that have no counterpart on live.
 */
class ApplyLiveContent extends Command
{
    protected $signature = 'content:apply-live {--force : Write the changes; without it nothing is saved} {--only= : Comma-separated slugs; only these records are updated (missing pages are created) and nothing is unpublished}';

    protected $description = 'Replace page sections with the live-site content and unpublish placeholder pages.';

    /** Pages whose fixtures were not changed; editors own them. */
    private const SKIPPED_PAGES = ['blogs', 'floating-ctas', 'home-sections'];

    private const RETIRED_PAGES = ['service', 'service-two'];

    private const RETIRED_SERVICES = ['angular-development-company-company'];

    private const PLACEHOLDER_TITLE = 'Bridgeway Digital';

    public function handle(): int
    {
        $write = (bool) $this->option('force');
        $only = array_filter(array_map('trim', explode(',', (string) $this->option('only'))));

        DB::transaction(function () use ($write, $only): void {
            foreach (['pages' => ContentPage::class, 'services' => Service::class] as $kind => $model) {
                foreach (File::glob(database_path("seeders/content/{$kind}/*.json")) as $file) {
                    $slug = basename($file, '.json');
                    if ($kind === 'pages' && in_array($slug, self::SKIPPED_PAGES, true)) {
                        continue;
                    }
                    if ($only && ! in_array($slug, $only, true)) {
                        continue;
                    }
                    $owner = $this->find($model, $slug);
                    if (! $owner && $kind === 'pages' && $only) {
                        $this->create($file, $write);
                        continue;
                    }
                    if (! $owner) {
                        $this->warn("missing   {$slug} (run WebsiteContentSeeder to create it)");
                        continue;
                    }
                    $entry = json_decode(File::get($file), true, 512, JSON_THROW_ON_ERROR);
                    $this->line("update    {$slug} (".count($entry['sections']).' sections)');
                    if ($write) {
                        SectionDocument::sync($owner, $entry['sections']);
                        // Only a placeholder title is replaced; edited SEO stays.
                        if ($entry['seo'] && $owner->seo?->meta_title === self::PLACEHOLDER_TITLE) {
                            $owner->seo->update($entry['seo']);
                        }
                        $owner->touch();
                    }
                }
            }

            if ($only) {
                return;
            }

            $retired = collect(self::RETIRED_PAGES)->map(fn ($slug) => $this->find(ContentPage::class, $slug))
                ->merge(collect(self::RETIRED_SERVICES)->map(fn ($slug) => $this->find(Service::class, $slug)))
                ->merge(Blog::whereHas('slug', fn ($query) => $query
                    ->whereIn('slug', ['first-one', 'second-one'])
                    ->orWhere('slug', 'like', 'amazon-brand-registry-vs-no-registry-what-happens-if-you-skip-it-%'))->get())
                ->filter(fn ($owner) => $owner?->status);

            foreach ($retired as $owner) {
                $this->line("unpublish {$owner->title} (#{$owner->getKey()})");
                if ($write) {
                    $owner->update(['status' => false]);
                }
            }
        });

        if (! $write) {
            $this->info('Preview only. Back up the database, then run again with --force.');

            return self::SUCCESS;
        }

        FrontendCache::bump();
        $this->info('Live content applied.');

        return self::SUCCESS;
    }

    private function create(string $file, bool $write): void
    {
        $entry = json_decode(File::get($file), true, 512, JSON_THROW_ON_ERROR);
        $this->line("create    {$entry['attributes']['slug']} (".count($entry['sections']).' sections)');
        if (! $write) {
            return;
        }
        $page = ContentPage::create($entry['attributes']);
        if ($entry['seo']) {
            $page->seo()->create($entry['seo']);
        }
        SectionDocument::sync($page, $entry['sections']);
    }

    /** @param class-string<Model> $model */
    private function find(string $model, string $slug): ?Model
    {
        return $model === ContentPage::class
            ? $model::where('slug', $slug)->first()
            : $model::whereHas('slug', fn ($query) => $query->where('slug', $slug))->first();
    }
}
