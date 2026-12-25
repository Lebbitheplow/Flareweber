<?php

namespace FlareWeber\Admin;

use Illuminate\Support\Facades\DB;

/** Whether a file name appears anywhere in the site's content. */
class MediaUsage
{
    /** Tables and columns that can mention a media file. */
    private const SOURCES = [
        'content' => ['content', 'content_body', 'description'],
        'content_fields' => ['value'],
        'content_data' => ['field_value'],
        'options' => ['option_value'],
        'categories' => ['content'],
    ];

    private ?string $haystack = null;

    public function isUsed(string $filename): bool
    {
        if ($filename === '') {
            return false;
        }
        $text = $this->haystack ??= $this->load();

        return str_contains($text, $filename) || str_contains($text, rawurlencode($filename));
    }

    private function load(): string
    {
        $parts = [];
        foreach (self::SOURCES as $table => $columns) {
            foreach ($columns as $column) {
                try {
                    $rows = DB::table($table)->where($column, 'like', '%userfiles%')
                        ->orWhere($column, 'like', '%{SITE_URL}%')->pluck($column);
                } catch (\Throwable) {
                    continue; // column missing in this Microweber version
                }
                array_push($parts, ...$rows->all());
            }
        }

        // Page builder data is often JSON with escaped slashes.
        return str_replace('\\/', '/', implode("\n", $parts));
    }
}
