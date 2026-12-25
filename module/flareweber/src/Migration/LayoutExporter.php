<?php

namespace FlareWeber\Migration;

use Illuminate\Support\Facades\DB;

/**
 * The parts of a site that don't belong to one page: header and footer
 * regions edited in the live editor, menus, and settings of the modules
 * placed on the pages.
 */
class LayoutExporter
{
    /** Option keys that may hold credentials never leave the install. */
    public const SECRET = '/secret|token|password|passwd|private|api_?key|smtp|_key$|signature/i';

    /**
     * @param array<int, array<string, mixed>> $content exported content rows
     * @return array<string, array<int, array<string, mixed>>>
     */
    public function export(array $content): array
    {
        $regions = DB::table('content_fields')->where('rel_type', '<>', 'content')->orderBy('id')
            ->get(['rel_type', 'rel_id', 'field', 'value'])->map(fn ($row) => (array) $row)->all();

        return [
            'regions' => $regions,
            'menus' => DB::table('menus')->orderBy('id')
                ->get(['id', 'title', 'item_type', 'parent_id', 'content_id', 'categories_id', 'url', 'url_target', 'position'])
                ->map(fn ($row) => (array) $row)->all(),
            'module_options' => $this->moduleOptions($content, $regions),
        ];
    }

    /**
     * Module settings are stored under the module's id, which appears in the
     * markup, so only options for modules on an exported page are included.
     *
     * @param array<int, array<string, mixed>> $content
     * @param array<int, array<string, mixed>> $regions
     * @return array<int, array<string, mixed>>
     */
    private function moduleOptions(array $content, array $regions): array
    {
        $markup = implode("\n", array_column($regions, 'value'));
        foreach ($content as $row) {
            $markup .= "\n" . $row['content'] . "\n" . $row['content_body'] . "\n" . implode("\n", array_column($row['fields'], 'value'));
        }

        return DB::table('options')->whereNotNull('option_group')->where('option_group', '<>', '')->orderBy('id')
            ->get(['option_key', 'option_value', 'option_group', 'module'])
            ->filter(fn ($row) => strlen((string) $row->option_group) > 8
                && preg_match(self::SECRET, (string) $row->option_key) !== 1
                && str_contains($markup, (string) $row->option_group))
            ->map(fn ($row) => (array) $row)
            ->values()
            ->all();
    }
}
