<?php

namespace FlareWeber\Admin;

use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/** Navigation menus (Microweber's `menus` table holds both menus and their links). */
class MenuRepository
{
    private const MAX_DEPTH = 10;

    /** @return array<int, array<string, mixed>> */
    public function all(): array
    {
        $children = [];
        foreach (DB::table('menus')->where('item_type', 'menu_item')->orderBy('position')->orderBy('id')->get() as $item) {
            $children[(int) $item->parent_id][] = $item;
        }

        return DB::table('menus')->where('item_type', 'menu')->orderBy('id')->get()
            ->map(fn ($menu) => [
                'id' => (int) $menu->id,
                'name' => (string) $menu->title,
                'items' => $this->items($children, (int) $menu->id, 0),
            ])->all();
    }

    public function menuExists(int $id): bool
    {
        return DB::table('menus')->where('item_type', 'menu')->where('id', $id)->exists();
    }

    public function itemExists(int $id): bool
    {
        return DB::table('menus')->where('item_type', 'menu_item')->where('id', $id)->exists();
    }

    /** @param array{title?: string|null, url?: string|null, content_id?: int|null, parent_id?: int|null} $data */
    public function add(int $menuId, array $data): int
    {
        $parent = (int) ($data['parent_id'] ?? 0);
        if ($parent > 0 && $this->menuOf($parent) !== $menuId) {
            throw new InvalidArgumentException('The parent link is not in this menu.');
        }

        $contentId = (int) ($data['content_id'] ?? 0);
        $url = $contentId > 0 ? '' : $this->url((string) ($data['url'] ?? ''));
        $title = trim((string) ($data['title'] ?? ''));
        if ($contentId === 0 && $title === '') {
            throw new InvalidArgumentException('A link needs a title.');
        }

        $id = app()->menu_manager->menu_item_save(array_filter([
            'parent_id' => $parent > 0 ? $parent : $menuId,
            'title' => $title,
            'content_id' => $contentId > 0 ? $contentId : null,
            'url' => $url,
        ], fn ($value) => $value !== null));

        return (int) (is_object($id) ? $id->id : $id);
    }

    /** @param array{title?: string|null, url?: string|null, parent_id?: int|null} $data */
    public function update(int $id, array $data): void
    {
        $save = ['id' => $id];
        if (array_key_exists('title', $data)) {
            $save['title'] = trim((string) $data['title']);
        }
        if (!empty($data['url'])) {
            $save['url'] = $this->url((string) $data['url']);
            $save['content_id'] = null;
        }
        if (array_key_exists('parent_id', $data)) {
            $menuId = $this->menuOf($id);
            $parent = (int) ($data['parent_id'] ?? 0);
            for ($node = $parent, $depth = 0; $node > 0 && $depth < self::MAX_DEPTH; $depth++) {
                if ($node === $id) {
                    throw new InvalidArgumentException('A link cannot be moved inside itself.');
                }
                $node = $this->parentOf($node);
            }
            if ($parent > 0 && $this->menuOf($parent) !== $menuId) {
                throw new InvalidArgumentException('The parent link is not in this menu.');
            }
            $save['parent_id'] = $parent > 0 ? $parent : $menuId;
        }

        app()->menu_manager->menu_item_save($save);
    }

    /** Delete a link together with the links below it. */
    public function delete(int $id, int $depth = 0): void
    {
        if ($depth < self::MAX_DEPTH) {
            foreach (DB::table('menus')->where('item_type', 'menu_item')->where('parent_id', $id)->pluck('id') as $child) {
                $this->delete((int) $child, $depth + 1);
            }
        }
        app()->menu_manager->menu_item_delete($id);
    }

    /** @param array<int, mixed> $ids */
    public function reorder(int $menuId, array $ids): void
    {
        foreach (array_values($ids) as $position => $id) {
            if ($this->menuOf((int) $id) === $menuId) {
                DB::table('menus')->where('id', (int) $id)->update(['position' => $position + 1]);
            }
        }
        app()->cache_manager->delete('menus');
        app()->cache_manager->delete('repositories');
        app()->menu_repository->clearCache();
    }

    /**
     * @param array<int, array<int, object>> $children
     * @return array<int, array<string, mixed>>
     */
    private function items(array $children, int $parent, int $depth): array
    {
        if ($depth >= self::MAX_DEPTH) {
            return [];
        }

        return array_map(function (object $item) use ($children, $depth) {
            $contentId = (int) ($item->content_id ?? 0);
            $content = $contentId > 0
                ? DB::table('content')->where('id', $contentId)->first(['title', 'is_deleted'])
                : null;

            return [
                'id' => (int) $item->id,
                'title' => trim((string) $item->title) !== '' ? (string) $item->title : (string) ($content->title ?? ''),
                'url' => $contentId > 0
                    ? (string) app()->content_manager->link($contentId)
                    : str_replace('{SITE_URL}', \site_url(), (string) $item->url),
                'content_id' => $contentId > 0 ? $contentId : null,
                'position' => (int) $item->position,
                'children' => $this->items($children, (int) $item->id, $depth + 1),
            ];
        }, $children[$parent] ?? []);
    }

    private function parentOf(int $id): int
    {
        return (int) DB::table('menus')->where('item_type', 'menu_item')->where('id', $id)->value('parent_id');
    }

    private function menuOf(int $id): int
    {
        for ($depth = 0; $depth <= self::MAX_DEPTH; $depth++) {
            $parent = $this->parentOf($id);
            if ($parent === 0 || $this->menuExists($parent)) {
                return $parent;
            }
            $id = $parent;
        }

        return 0;
    }

    private function url(string $url): string
    {
        $url = trim($url);
        if (preg_match('#^(https?://|mailto:|tel:|/|\#)#i', $url) !== 1) {
            throw new InvalidArgumentException('Links must start with /, https://, mailto: or tel:.');
        }

        return $url;
    }
}
