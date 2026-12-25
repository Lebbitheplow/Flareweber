<?php

namespace FlareWeber\Admin;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use InvalidArgumentException;

/**
 * Product and post categories. Microweber hangs a category on the shop or
 * blog page that lists it, which is how the two kinds are told apart.
 */
class CategoryRepository
{
    public const TYPES = ['product', 'post'];

    public function __construct(private readonly ContentEditor $editor, private readonly ListingPages $listings)
    {
    }

    /** @return array<int, array{id: int, title: string, slug: string, parent_id: int, count: int}> */
    public function list(string $type): array
    {
        $shopPages = $this->shopPageIds();
        $counts = DB::table('categories_items')
            ->join('content', 'content.id', '=', 'categories_items.rel_id')
            ->where('categories_items.rel_type', 'content')
            ->where('content.content_type', $type)
            ->where(fn ($q) => $q->whereNull('content.is_deleted')->orWhere('content.is_deleted', 0))
            ->groupBy('categories_items.parent_id')
            ->selectRaw('categories_items.parent_id as id, count(distinct content.id) as total')
            ->pluck('total', 'id');

        $rows = $this->all()->get(['id', 'title', 'url', 'parent_id', 'rel_id'])->keyBy('id');

        return $rows->filter(function ($row) use ($rows, $shopPages, $type) {
            $root = $row;
            for ($depth = 0; $depth < 50 && $rows->has((int) $root->parent_id); $depth++) {
                $root = $rows[(int) $root->parent_id];
            }

            return in_array((int) $root->rel_id, $shopPages, true) === ($type === 'product');
        })->map(fn ($row) => [
            'id' => (int) $row->id,
            'title' => (string) $row->title,
            'slug' => (string) $row->url,
            'parent_id' => (int) $row->parent_id,
            'count' => (int) ($counts[$row->id] ?? 0),
        ])->values()->all();
    }

    public function find(int $id): ?object
    {
        return $this->all()->where('id', $id)->first();
    }

    public function create(string $title, ?int $parentId, string $type): int
    {
        $data = ['title' => $title, 'url' => $this->slug($title, 0), 'data_type' => 'category', 'rel_type' => 'content'];

        if ($parentId !== null) {
            $parent = $this->find($parentId) ?? throw new InvalidArgumentException('Parent category does not exist.');
            $data['parent_id'] = $parentId;
            $data['rel_id'] = (int) $parent->rel_id;
        } else {
            $data['parent_id'] = 0;
            $data['rel_id'] = $this->listings->findOrCreate($type);
        }

        $id = \save_category($data);
        if (!is_numeric($id)) {
            throw new \RuntimeException('Microweber did not save the category.');
        }
        $this->editor->clearCache();

        return (int) $id;
    }

    /** @param array{title?: string, parent_id?: int|null, slug?: string} $fields */
    public function update(int $id, array $fields): void
    {
        $values = ['updated_at' => now()];
        if (isset($fields['title'])) {
            $values['title'] = $fields['title'];
        }
        if (isset($fields['slug'])) {
            $values['url'] = $this->slug($fields['slug'], $id);
        }
        if (array_key_exists('parent_id', $fields)) {
            $parent = (int) ($fields['parent_id'] ?? 0);
            for ($node = $parent, $depth = 0; $node > 0 && $depth < 50; $depth++) {
                if ($node === $id) {
                    throw new InvalidArgumentException('A category cannot be moved inside itself.');
                }
                $node = (int) $this->all()->where('id', $node)->value('parent_id');
            }
            if ($parent > 0 && $this->find($parent) === null) {
                throw new InvalidArgumentException('Parent category does not exist.');
            }
            $values['parent_id'] = $parent;
        }

        DB::table('categories')->where('id', $id)->update($values);
        $this->editor->clearCache();
    }

    /** Delete a category. Its subcategories move up; its products and posts are kept. */
    public function delete(int $id): void
    {
        $category = $this->find($id);
        DB::transaction(function () use ($id, $category) {
            DB::table('categories')->where('parent_id', $id)->update(['parent_id' => (int) ($category->parent_id ?? 0)]);
            DB::table('categories_items')->where('parent_id', $id)->delete();
            DB::table('categories')->where('id', $id)->delete();
        });
        $this->editor->clearCache();
    }

    private function all()
    {
        return DB::table('categories')->where('data_type', 'category')->where('rel_type', 'content')
            ->where(fn ($q) => $q->whereNull('is_deleted')->orWhere('is_deleted', 0))
            ->orderBy('position')->orderBy('id');
    }

    /** @return array<int, int> */
    private function shopPageIds(): array
    {
        return DB::table('content')->where('content_type', 'page')->where('is_shop', 1)
            ->pluck('id')->map(fn ($id) => (int) $id)->all();
    }

    private function slug(string $value, int $ignoreId): string
    {
        $base = Str::slug($value) ?: 'category';
        $slug = $base;
        for ($n = 2; DB::table('categories')->where('url', $slug)->where('id', '<>', $ignoreId)->exists()
            || DB::table('content')->where('url', $slug)->exists(); $n++) {
            $slug = $base . '-' . $n;
        }

        return $slug;
    }
}
