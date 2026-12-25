<?php

namespace FlareWeber\Migration;

use FlareWeber\Builder\PageStore;
use Illuminate\Support\Facades\DB;

/** Restores what LayoutExporter wrote, pointing it at the newly created content. */
class LayoutImporter
{
    /**
     * @param array<string, mixed> $data
     * @param array<int, int> $contentIds old id => id here
     * @param array<int, int> $createdIds the part of $contentIds that is new
     * @param array<int, int> $categoryIds old id => id here
     */
    public function import(array $data, array $contentIds, array $createdIds, array $categoryIds): void
    {
        foreach ($this->rows($data, 'content') as $row) {
            $newId = $createdIds[(int) ($row['old_id'] ?? 0)] ?? null;
            foreach ($newId !== null ? $this->rows($row, 'fields') : [] as $field) {
                $this->field('content', (string) $newId, $field);
            }
        }

        $this->builderPages($this->rows($data, 'content'), $contentIds, $createdIds, $categoryIds);

        // The header, footer and module settings already in this install win.
        foreach ($this->rows($data, 'regions') as $row) {
            $this->field((string) ($row['rel_type'] ?? ''), (string) ($row['rel_id'] ?? '0'), $row);
        }
        foreach ($this->rows($data, 'module_options') as $row) {
            $key = ['option_key' => (string) ($row['option_key'] ?? ''), 'option_group' => (string) ($row['option_group'] ?? '')];
            if ($key['option_key'] !== '' && $key['option_group'] !== '' && DB::table('options')->where($key)->doesntExist()) {
                DB::table('options')->insert($key + [
                    'option_value' => (string) ($row['option_value'] ?? ''),
                    'module' => $row['module'] ?? null,
                ]);
            }
        }

        $this->menus($this->rows($data, 'menus'), $contentIds, $categoryIds);
    }

    /**
     * Pages made in the page builder name categories by id and other pages by address.
     *
     * @param array<int, array<string, mixed>> $rows
     * @param array<int, int> $contentIds
     * @param array<int, int> $createdIds
     * @param array<int, int> $categoryIds
     */
    private function builderPages(array $rows, array $contentIds, array $createdIds, array $categoryIds): void
    {
        $now = DB::table('content')->whereIn('id', array_values($contentIds))->pluck('url', 'id')->all();
        $moved = [];
        foreach ($rows as $row) {
            $new = (string) ($now[$contentIds[(int) ($row['old_id'] ?? 0)] ?? 0] ?? '');
            $old = trim((string) ($row['url'] ?? ''), '/');
            if ($new !== '' && $old !== '' && $new !== $old) {
                $moved[$old] = $new;
            }
        }

        foreach (DB::table('content_data')->where('rel_type', 'content')->where('field_name', PageStore::FIELD)
            ->whereIn('rel_id', array_values($createdIds))->get(['id', 'field_value']) as $row) {
            $doc = json_decode((string) $row->field_value, true);
            if (is_array($doc)) {
                DB::table('content_data')->where('id', $row->id)->update([
                    'field_value' => json_encode(self::relink($doc, $categoryIds, $moved), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE),
                ]);
            }
        }
    }

    /**
     * @param array<string, mixed> $doc
     * @param array<int, int> $categoryIds old id => id here
     * @param array<string, string> $moved old address => address here
     * @return array<string, mixed>
     */
    public static function relink(array $doc, array $categoryIds, array $moved): array
    {
        array_walk_recursive($doc, function (mixed &$value, int|string $key) use ($categoryIds, $moved) {
            if ($key === 'category' && is_int($value)) {
                $value = $categoryIds[$value] ?? 0; // 0 shows all
            } elseif (is_string($value) && str_contains($value, 'page:')) {
                $value = (string) preg_replace_callback('~(^|href=")page:([\w/-]+)~', fn (array $m) => $m[1] . 'page:' . ($moved[$m[2]] ?? $m[2]), $value);
            }
        });

        return $doc;
    }

    /**
     * Links are added to the menu with the same name. A menu that already has
     * its own links is left alone.
     *
     * @param array<int, array<string, mixed>> $rows
     * @param array<int, int> $contentIds
     * @param array<int, int> $categoryIds
     */
    private function menus(array $rows, array $contentIds, array $categoryIds): void
    {
        $ids = [];
        $skipped = [];

        foreach ($rows as $row) {
            if (($row['item_type'] ?? '') !== 'menu') {
                continue;
            }
            $title = (string) ($row['title'] ?? '');
            $menu = DB::table('menus')->where('item_type', 'menu')->where('title', $title)->value('id');
            if ($menu !== null && $this->isCustomised((int) $menu)) {
                $skipped[(int) $row['id']] = true;
            } elseif ($menu !== null) {
                DB::table('menus')->where('item_type', 'menu_item')->where('parent_id', $menu)->delete();
            }
            $ids[(int) $row['id']] = (int) ($menu ?? DB::table('menus')->insertGetId(['title' => $title, 'item_type' => 'menu']));
        }

        $items = array_filter($rows, fn (array $row) => ($row['item_type'] ?? '') === 'menu_item');
        do {
            $placed = 0;
            foreach ($items as $key => $row) {
                $parent = (int) ($row['parent_id'] ?? 0);
                if (!isset($ids[$parent])) {
                    continue;
                }
                unset($items[$key]);
                $placed++;
                if (isset($skipped[$parent])) {
                    $skipped[(int) $row['id']] = true;
                    $ids[(int) $row['id']] = 0;

                    continue;
                }

                $content = (int) ($row['content_id'] ?? 0);
                $category = (int) ($row['categories_id'] ?? 0);
                if (($content > 0 && !isset($contentIds[$content])) || ($category > 0 && !isset($categoryIds[$category]))) {
                    continue; // what it linked to is not in the bundle
                }
                $ids[(int) $row['id']] = (int) DB::table('menus')->insertGetId([
                    'item_type' => 'menu_item',
                    'title' => (string) ($row['title'] ?? ''),
                    'parent_id' => $ids[$parent],
                    'content_id' => $contentIds[$content] ?? null,
                    'categories_id' => $categoryIds[$category] ?? null,
                    'url' => (string) ($row['url'] ?? ''),
                    'url_target' => $row['url_target'] ?? null,
                    'position' => (int) ($row['position'] ?? 0),
                ]);
            }
        } while ($placed > 0 && $items !== []);
    }

    /** A new install has a single link to the home page in each menu. */
    private function isCustomised(int $menu): bool
    {
        $items = DB::table('menus')->where('item_type', 'menu_item')->where('parent_id', $menu)->get(['content_id']);
        // is_deleted: the starter home page, which the import has just replaced.
        $home = DB::table('content')->where('is_home', 1)->orWhere('is_deleted', 1)->pluck('id')
            ->map(fn ($id) => (int) $id)->all();

        return $items->count() > 1 || ($items->count() === 1 && !in_array((int) $items[0]->content_id, $home, true));
    }

    /** @param array<string, mixed> $row */
    private function field(string $type, string $relId, array $row): void
    {
        $key = ['rel_type' => $type, 'rel_id' => $relId, 'field' => (string) ($row['field'] ?? '')];

        if ($type !== '' && $key['field'] !== '' && DB::table('content_fields')->where($key)->doesntExist()) {
            DB::table('content_fields')->insert($key + ['value' => (string) ($row['value'] ?? '')]);
        }
    }

    /**
     * @param array<string, mixed> $data
     * @return array<int, array<string, mixed>>
     */
    private function rows(array $data, string $key): array
    {
        return array_values(array_filter(is_array($data[$key] ?? null) ? $data[$key] : [], 'is_array'));
    }
}
