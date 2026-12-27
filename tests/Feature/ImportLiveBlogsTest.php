<?php

namespace Tests\Feature;

use App\Models\Blog;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ImportLiveBlogsTest extends TestCase
{
    use RefreshDatabase;

    private string $folder;

    private const ARTICLE = "<p style=\"color: red;\">Caf&eacute;&nbsp;&rsquo;s <span>rank</span></p>\r\n<p></p>\r\n<img src=\"https://bridgewaydigital.com/storage/blogs/a b.png\" width=\"712\" alt=\"x\">";

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('public');
        $this->folder = sys_get_temp_dir().'/live-blogs-'.uniqid();
        mkdir("{$this->folder}/assets/storage/blogs", 0700, true);
        file_put_contents("{$this->folder}/assets/storage/blogs/one.png", base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg=='));
    }

    private function writePosts(string $content, ?string $hash = null): void
    {
        $post = ['slug' => 'live-post', 'title' => 'Live post', 'content' => $content, 'sha256' => $hash ?? hash('sha256', $content),
            'author' => 'BWD Admin', 'excerpt' => 'Short', 'image' => 'blogs/one.png', 'image_alt' => 'One', 'published_at' => '2026-08-10 00:00:00',
            'tags' => [['slug' => 'seo', 'name' => 'SEO']], 'meta_title' => 'Meta', 'meta_description' => null, 'keywords' => null,
            'og_title' => null, 'og_description' => null, 'og_type' => null, 'twitter_title' => null, 'twitter_description' => null];
        file_put_contents("{$this->folder}/blogs.json", json_encode([$post]));
    }

    public function test_article_is_served_byte_for_byte_and_import_can_be_repeated(): void
    {
        $this->writePosts(self::ARTICLE);
        $this->artisan('blogs:import-live', ['folder' => $this->folder])->assertSuccessful();
        $this->assertSame(0, Blog::count());

        $this->artisan('blogs:import-live', ['folder' => $this->folder, '--force' => true])->assertSuccessful();
        $this->artisan('blogs:import-live', ['folder' => $this->folder, '--force' => true])->assertSuccessful();

        $this->assertSame(1, Blog::count());
        Storage::disk('public')->assertExists('blogs/one.png');
        $data = $this->getJson('/api/frontend/blogs/live-post')->assertOk()->json('data');
        $this->assertSame(self::ARTICLE, $data['content']);
        $this->assertSame('SEO', $data['category']);
    }

    public function test_edited_article_goes_back_through_the_cleaner_and_keeps_its_images(): void
    {
        $this->writePosts(self::ARTICLE);
        $this->artisan('blogs:import-live', ['folder' => $this->folder, '--force' => true])->assertSuccessful();
        Blog::first()->update(['content' => self::ARTICLE.'<script>alert(1)</script><img src="javascript:alert(1)"><img src="/a.png" onerror="alert(1)">']);

        $content = $this->getJson('/api/frontend/blogs/live-post')->assertOk()->json('data.content');
        $this->assertStringContainsString('<img src="https://bridgewaydigital.com/storage/blogs/a b.png" alt="x" width="712" loading="lazy">', $content);
        $this->assertStringNotContainsString('<script', $content);
        $this->assertStringNotContainsString('javascript:', $content);
        $this->assertStringNotContainsString('onerror', $content);
    }

    public function test_active_content_and_damaged_files_are_refused(): void
    {
        $this->writePosts('<p>x</p><script>alert(1)</script>');
        $this->artisan('blogs:import-live', ['folder' => $this->folder, '--force' => true])->assertFailed();
        $this->writePosts('<p>x</p>', str_repeat('0', 64));
        $this->artisan('blogs:import-live', ['folder' => $this->folder, '--force' => true])->assertFailed();
        $this->assertSame(0, Blog::count());
    }
}
