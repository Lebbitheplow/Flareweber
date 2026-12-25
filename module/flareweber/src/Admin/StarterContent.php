<?php

namespace FlareWeber\Admin;

use Illuminate\Support\Facades\DB;

/**
 * The pages, posts and products a new install comes with, all written during
 * setup. While nobody has touched them they may make way for an import or a
 * starter site; they stay in Microweber's trash.
 */
class StarterContent
{
    /** Set once real content was brought in: from then on nothing here is a leftover of the setup. */
    private const MARK = ['option_group' => 'flareweber', 'option_key' => 'content_imported_at'];

    private const SETUP_SECONDS = 60;

    public static function untouched(): bool
    {
        $first = strtotime((string) DB::table('content')->min('created_at'));
        $last = strtotime((string) self::live()->max('updated_at'));

        return $first !== false && ($last === false || $last - $first <= self::SETUP_SECONDS)
            && !DB::table('options')->where(self::MARK)->exists();
    }

    /** Move untouched starter content to the trash. Returns how much there was. */
    public static function trash(): int
    {
        // The address is given up as well, so a new page can have it.
        return !self::untouched() ? 0 : self::live()->update([
            'is_deleted' => 1, 'is_home' => 0,
            'url' => DB::raw(DB::getDriverName() === 'mysql' ? "concat(url, '-starter')" : "url || '-starter'"),
        ]);
    }

    public static function mark(): void
    {
        DB::table('options')->updateOrInsert(self::MARK, ['option_value' => now()->toDateTimeString()]);
    }

    private static function live(): \Illuminate\Database\Query\Builder
    {
        return DB::table('content')->where(fn ($q) => $q->whereNull('is_deleted')->orWhere('is_deleted', 0));
    }
}
