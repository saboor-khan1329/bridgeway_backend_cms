<?php

namespace Tests\Feature;

use App\Models\Blog;
use Database\Seeders\WebsiteContentSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

class GenerateSitemapTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_lists_indexable_pages_and_only_real_edit_dates(): void
    {
        $this->seed(WebsiteContentSeeder::class);
        $hidden = Blog::with(['slug', 'seo'])->firstOrFail();
        $hidden->seo()->updateOrCreate([], ['robots_index' => 'noindex']);
        $dir = storage_path('framework/testing/sitemap-'.uniqid());
        File::makeDirectory($dir, 0755, true);

        try {
            $this->artisan('sitemap:generate', ['--force' => true, '--output-dir' => $dir])->assertSuccessful();
            $pages = simplexml_load_file($dir.'/sitemap-pages.xml');
            $dates = [];
            foreach ($pages->url as $url) {
                $dates[parse_url((string) $url->loc, PHP_URL_PATH)] = isset($url->lastmod);
            }

            $this->assertTrue($dates['/amazon-consulting-services']);
            $this->assertFalse($dates['/about-us']);
            $this->assertStringNotContainsString('/'.$hidden->slug->slug.'<', File::get($dir.'/sitemap-blogs.xml'));
            $this->assertCount(3, simplexml_load_file($dir.'/sitemap.xml')->sitemap);
        } finally {
            File::deleteDirectory($dir);
        }
    }
}
