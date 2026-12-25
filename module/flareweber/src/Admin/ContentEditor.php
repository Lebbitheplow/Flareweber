<?php

namespace FlareWeber\Admin;

use FlareWeber\Builder\PageStore;
use FlareWeber\Compiler\PagePath;
use FlareWeber\Compiler\Redirects;
use FlareWeber\Models\Site;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use MicroweberPackages\Content\Models\Content;
use RuntimeException;

/**
 * Edits shared by pages, posts and products: address, SEO fields, categories,
 * duplicating and ordering.
 */
class ContentEditor
{
    /** Themes print their demo text in place of an empty body, so an empty one is stored as this. */
    public const EMPTY_BODY = '<p></p>';

    /** API field => content column */
    private const COLUMNS = [
        'title' => 'title',
        'description' => 'description',
        'meta_title' => 'content_meta_title',
        'meta_keywords' => 'content_meta_keywords',
    ];

    /**
     * Save the given fields. Returns whether a redirect from the old address
     * was added to a published site.
     *
     * @param array<string, mixed> $fields
     */
    public function save(Content $row, array $fields): bool
    {
        $id = (int) $row->id;
        $oldPath = array_key_exists('slug', $fields) ? $this->path($id) : null;
        $data = ['id' => $id];

        foreach (self::COLUMNS as $field => $column) {
            if (array_key_exists($field, $fields)) {
                $data[$column] = (string) ($fields[$field] ?? '');
            }
        }
        if (array_key_exists('body', $fields)) {
            $data += $this->bodyColumns((string) $row->content_type, (string) ($fields['body'] ?? ''));
        }
        if (array_key_exists('slug', $fields)) {
            $data['url'] = self::slug((string) $fields['slug'], (string) ($fields['title'] ?? $row->title), $id);
        }
        if (array_key_exists('is_active', $fields)) {
            $data['is_active'] = $fields['is_active'] ? 1 : 0;
        }
        if (array_key_exists('parent_id', $fields)) {
            $data['parent'] = (int) ($fields['parent_id'] ?? 0);
        }
        if (!empty($fields['is_home'])) {
            $data['is_home'] = 1;
        }

        if (count($data) > 1) {
            $this->requireId(\save_content($data));
        }
        if (array_key_exists('category_ids', $fields)) {
            $this->setCategories($id, (array) $fields['category_ids']);
        }

        if (isset($data['url'])) {
            app(PageStore::class)->pageMoved((string) $row->getRawOriginal('url'), $data['url']);
        }

        return $oldPath !== null && $this->addRedirects($row, $oldPath, $this->path($id));
    }

    /** @return array<string, mixed> fields only shown on the detail screens */
    public function detail(Content $row): array
    {
        return [
            'slug' => (string) $row->getRawOriginal('url'),
            'description' => (string) $row->description,
            'body' => $this->body($row),
            'meta_title' => (string) $row->content_meta_title,
            'meta_keywords' => (string) $row->content_meta_keywords,
            'category_ids' => $this->categoryIds((int) $row->id),
        ];
    }

    /**
     * Where themes read the body from. For a product, `content` replaces the
     * whole product layout with its gallery and cart button, so it is only
     * for posts. Microweber's own editor reads `content_body`.
     *
     * @return array<string, string>
     */
    public static function bodyColumns(string $type, string $body): array
    {
        $body = trim($body) !== '' ? $body : self::EMPTY_BODY;

        return $type === 'post' ? ['content' => $body, 'content_body' => $body] : ['content_body' => $body];
    }

    private function body(Content $row): string
    {
        $body = (string) $row->content_type === 'post' && (string) $row->content !== ''
            ? (string) $row->content
            : (string) $row->content_body;

        return $body === self::EMPTY_BODY ? '' : $body;
    }

    /** @return array<int, int> */
    public function categoryIds(int $contentId): array
    {
        return $this->categoryMap([$contentId])[$contentId] ?? [];
    }

    /**
     * @param array<int, int> $contentIds
     * @return array<int, array<int, int>> content id => category ids
     */
    public function categoryMap(array $contentIds): array
    {
        $map = [];
        foreach (array_chunk($contentIds, 500) as $chunk) {
            $rows = DB::table('categories_items')
                ->where('rel_type', 'content')
                ->whereIn('rel_id', $chunk)
                ->get(['rel_id', 'parent_id']);
            foreach ($rows as $row) {
                $map[(int) $row->rel_id][] = (int) $row->parent_id;
            }
        }

        return array_map(fn (array $ids) => array_values(array_unique($ids)), $map);
    }

    /** @param array<int, mixed> $categoryIds */
    public function setCategories(int $contentId, array $categoryIds): void
    {
        $wanted = DB::table('categories')->whereIn('id', array_map('intval', $categoryIds))->pluck('id')->all();

        DB::transaction(function () use ($contentId, $wanted) {
            $links = fn () => DB::table('categories_items')->where('rel_type', 'content')->where('rel_id', $contentId);
            $links()->whereNotIn('parent_id', $wanted ?: [0])->delete();
            $have = $links()->pluck('parent_id')->map(fn ($id) => (int) $id)->all();

            foreach (array_diff(array_map('intval', $wanted), $have) as $categoryId) {
                DB::table('categories_items')->insert([
                    'parent_id' => $categoryId, 'rel_type' => 'content', 'rel_id' => $contentId,
                ]);
            }
            DB::table('content')->where('id', $contentId)->update(['updated_at' => now()]);
        });

        $this->clearCache();
    }

    /** Copy a page, post or product, including its layout, data and images. */
    public function duplicate(int $id): int
    {
        $copy = $this->requireId(app()->content_manager->helpers->copy(['id' => $id]));

        // Microweber's copy leaves out live-edit regions and content data.
        foreach (['content_data' => 'field_name', 'content_fields' => 'field'] as $table => $key) {
            $have = DB::table($table)->where('rel_type', 'content')->where('rel_id', $copy)->pluck($key)->all();
            foreach (DB::table($table)->where('rel_type', 'content')->where('rel_id', $id)->get() as $row) {
                if (in_array($row->{$key}, $have, true)) {
                    continue;
                }
                $values = (array) $row;
                unset($values['id']);
                if ($table === 'content_data' && $row->field_name === VariantSet::FIELD) {
                    $values['field_value'] = VariantSet::decode($id, $row->field_value)->copyTo($copy)->encode();
                }
                DB::table($table)->insert(['rel_id' => $copy] + $values);
            }
        }

        // A copy starts hidden so an unfinished page can't be published by accident.
        DB::table('content')->where('id', $copy)->update(['is_active' => 0, 'updated_at' => now()]);
        $this->clearCache();

        return $copy;
    }

    /** @param array<int, mixed> $ids siblings in their new order */
    public function reorder(string $type, array $ids): void
    {
        DB::transaction(function () use ($type, $ids) {
            foreach (array_values($ids) as $position => $id) {
                DB::table('content')->where('content_type', $type)->where('id', (int) $id)
                    ->update(['position' => $position + 1]);
            }
        });
        $this->clearCache();
    }

    public function isDescendant(int $candidate, int $ancestor): bool
    {
        for ($depth = 0; $candidate > 0 && $depth < 50; $depth++) {
            if ($candidate === $ancestor) {
                return true;
            }
            $candidate = (int) DB::table('content')->where('id', $candidate)->value('parent');
        }

        return false;
    }

    public function clearCache(): void
    {
        foreach (['content', 'categories', 'content_data', 'repositories', 'menus', 'media'] as $group) {
            app()->cache_manager->delete($group);
        }
        app()->content_repository->clearCache();
        app()->category_repository->clearCache();
        app()->menu_repository->clearCache();
    }

    /** A free address. Left to itself, Microweber appends a timestamp to a taken one. */
    public static function slug(string $slug, string $title, int $ignoreId = 0): string
    {
        $base = Str::slug(trim($slug, ' /')) ?: (Str::slug($title) ?: 'page-' . date('YmdHis'));
        $slug = $base;
        for ($n = 2; DB::table('content')->where('url', $slug)->where('id', '<>', $ignoreId)->exists()
            || DB::table('categories')->where('url', $slug)->exists(); $n++) {
            $slug = $base . '-' . $n;
        }

        return $slug;
    }

    private function path(int $id): ?string
    {
        $link = app()->content_manager->link($id);
        $base = (string) parse_url((string) \site_url(), PHP_URL_PATH);
        $path = is_string($link) ? (string) parse_url($link, PHP_URL_PATH) : '';
        if ($path === '') {
            return null;
        }

        return PagePath::normalize(substr($path, strlen(rtrim($base, '/'))));
    }

    /** Every site in this install publishes the same content, so each published one gets the redirect. */
    private function addRedirects(Content $row, string $from, ?string $to): bool
    {
        if ($to === null || $from === $to) {
            return false;
        }

        $added = false;
        foreach (Site::query()->whereNotNull('published_at')->get() as $site) {
            if ($row->created_at !== null && $site->published_at->lt($row->created_at)) {
                continue;
            }
            $settings = $site->settings ?? [];
            $settings['redirects'] = Redirects::moved($site->redirects(), $from, $to);
            $site->forceFill(['settings' => $settings])->save();
            $added = true;
        }

        return $added;
    }

    private function requireId(mixed $result): int
    {
        if (is_array($result) && isset($result['error'])) {
            throw new RuntimeException('Microweber refused to save content: ' . $result['error']);
        }
        $id = is_array($result) ? ($result['id'] ?? 0) : $result;
        if (!is_numeric($id) || (int) $id <= 0) {
            throw new RuntimeException('Microweber did not return a content id.');
        }

        return (int) $id;
    }
}
