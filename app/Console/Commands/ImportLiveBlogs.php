<?php

namespace App\Console\Commands;

use App\Models\Blog;
use App\Models\Category;
use App\Models\Slug;
use App\Support\FrontendCache;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Imports the blog posts captured from the live site.
 *
 * The folder holds blogs.json and the image files under assets/storage/.
 * Posts are matched by slug, so running it again updates instead of duplicating.
 */
class ImportLiveBlogs extends Command
{
    protected $signature = 'blogs:import-live {folder : Folder with blogs.json and assets/} {--force : Write the changes; without it nothing is saved}';

    protected $description = 'Import the live site blog posts exactly as published.';

    public function handle(): int
    {
        $folder = rtrim((string) $this->argument('folder'), '/');
        $posts = json_decode((string) file_get_contents("{$folder}/blogs.json"), true, 512, JSON_THROW_ON_ERROR);
        $counts = ['created' => 0, 'updated' => 0, 'images' => 0, 'without image' => 0];

        foreach ($posts as $post) {
            if (hash('sha256', $post['content']) !== $post['sha256']) {
                $this->error("Checksum mismatch: {$post['slug']}");

                return self::FAILURE;
            }
            if (preg_match('/<(script|iframe|object|embed|form)\b|\son[a-z]+\s*=|javascript:/i', $post['content'])) {
                $this->error("Active content is not allowed: {$post['slug']}");

                return self::FAILURE;
            }
        }

        if (! $this->option('force')) {
            $this->info(count($posts).' posts are valid. Nothing was saved; add --force to import.');

            return self::SUCCESS;
        }

        DB::transaction(function () use ($posts, $folder, &$counts): void {
            foreach ($posts as $post) {
                $this->import($post, $folder, $counts);
            }
        });

        FrontendCache::bump();
        foreach ($counts as $label => $count) {
            $this->line("{$label}: {$count}");
        }

        return self::SUCCESS;
    }

    private function import(array $post, string $folder, array &$counts): void
    {
        $blog = Blog::whereHas('slug', fn ($query) => $query->where('slug', $post['slug']))->first() ?? new Blog;
        $counts[$blog->exists ? 'updated' : 'created']++;

        $blog->fill([
            'title' => $post['title'],
            'short_description' => $post['excerpt'],
            'excerpt' => Str::limit($post['excerpt'], 250),
            'content' => $post['content'],
            'author' => $post['author'],
            'published_at' => $post['published_at'],
            'status' => true,
        ]);
        $blog->imported_content_hash = $post['sha256'];
        $blog->save();

        $path = "/blogs/{$post['slug']}";
        $blog->slug()->updateOrCreate([], ['slug' => $post['slug']]);
        $blog->seo()->updateOrCreate([], [
            'meta_title' => $post['meta_title'],
            'meta_description' => $post['meta_description'] ?: $post['excerpt'],
            'keywords' => $post['keywords'],
            'canonical_url' => $path,
            'og_title' => $post['og_title'] ?: $post['title'],
            'og_description' => $post['og_description'] ?: $post['excerpt'],
            'og_type' => $post['og_type'] ?: 'article',
            'og_url' => $path,
            'og_image' => null,
            'twitter_card' => 'summary_large_image',
            'twitter_title' => $post['twitter_title'] ?: $post['title'],
            'twitter_description' => $post['twitter_description'] ?: $post['excerpt'],
            'twitter_image' => null,
        ]);

        $blog->categories()->sync(array_map(fn (array $tag) => $this->category($tag)->id, $post['tags']));

        // Same path as on the live site, so links inside the articles keep working.
        $source = "{$folder}/assets/storage/{$post['image']}";
        if (is_file($source)) {
            Storage::disk('public')->put($post['image'], (string) file_get_contents($source));
            [$width, $height] = getimagesize($source) ?: [null, null];
            $blog->images()->updateOrCreate(['image_type' => 'thumbnail'], [
                'path' => $post['image'],
                'alt' => $post['image_alt'],
                'disk' => 'public',
                'mime_type' => mime_content_type($source) ?: null,
                'size_bytes' => filesize($source),
                'width' => $width,
                'height' => $height,
                'source' => 'import',
            ]);
            $counts['images']++;
        } else {
            // The site's default blog image is shown until the original file is found.
            $blog->images()->where('image_type', 'thumbnail')->delete();
            $counts['without image']++;
        }
    }

    private function category(array $tag): Category
    {
        $category = Category::ofType('blog')->whereRaw('lower(name) = ?', [mb_strtolower($tag['name'])])->first();
        if ($category) {
            return $category;
        }

        $category = Category::create(['type' => 'blog', 'name' => $tag['name'], 'status' => true]);
        // Slugs are unique across the whole site, and a page may already own this one.
        $slug = Slug::where('slug', $tag['slug'])->exists() ? "{$tag['slug']}-posts" : $tag['slug'];
        $category->slug()->create(['slug' => $slug]);

        return $category;
    }
}
