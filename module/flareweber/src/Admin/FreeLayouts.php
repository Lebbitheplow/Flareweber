<?php

namespace FlareWeber\Admin;

use Illuminate\Support\Facades\DB;

/**
 * Some page layouts of the free themes start with a premium block that only
 * prints an advert (the blog page of "big" does). Pages nobody has edited yet
 * get a free block of the same kind instead.
 */
class FreeLayouts
{
    private const MARK = 'data-fw-free="1"';

    public static function apply(): void
    {
        $theme = rtrim(\templates_dir(), '/\\') . '/' . InstallSettings::template();

        $pages = DB::table('content')->where('content_type', 'page')
            ->where(fn ($q) => $q->whereNull('is_deleted')->orWhere('is_deleted', 0))
            ->where(fn ($q) => $q->whereNull('content')->orWhere('content', '')->orWhere('content', 'like', '%' . self::MARK . '%'))
            ->get(['id', 'layout_file', 'content']);

        $changed = false;
        foreach ($pages as $page) {
            // Ours may be left from another theme, or since edited by hand.
            $current = trim((string) $page->content);
            if ($current !== '' && preg_match('#^<module [^<>]*' . self::MARK . '[^<>]*/>$#', $current) !== 1) {
                continue;
            }
            $wanted = self::replacement($theme, str_replace('__', '/', (string) $page->layout_file));
            if ($wanted !== $current) {
                DB::table('content')->where('id', $page->id)->update(['content' => $wanted]);
                $changed = true;
            }
        }

        if ($changed && function_exists('clearcache')) {
            \clearcache();
        }
    }

    /** Markup to use instead of the layout's own blocks, or '' when those are fine. */
    public static function replacement(string $theme, string $layout): string
    {
        if (preg_match('#^[\w-]+(/[\w-]+)*\.php$#', $layout) !== 1 || !is_file($theme . '/' . $layout)) {
            return '';
        }

        preg_match_all('#<module\s[^>]*type="layouts"[^>]*template="([\w-]+)/([\w-]+)"#', (string) file_get_contents($theme . '/' . $layout), $blocks, PREG_SET_ORDER);
        $markup = '';
        $replaced = false;
        foreach ($blocks as [, $group, $skin]) {
            $folder = $theme . '/modules/layouts/templates/' . $group;
            if (self::isPremium($folder . '/' . $skin . '.php')) {
                $skins = glob($folder . '/*.php') ?: [];
                natsort($skins);
                $free = array_values(array_filter($skins, fn (string $file) => !self::isPremium($file)));
                if ($free === []) {
                    return '';
                }
                $skin = basename($free[0], '.php');
                $replaced = true;
            }
            $markup .= '<module type="layouts" template="' . $group . '/' . $skin . '" ' . self::MARK . '/>';
        }

        return $replaced && count($blocks) === 1 ? $markup : '';
    }

    private static function isPremium(string $file): bool
    {
        return is_file($file) && str_contains((string) file_get_contents($file), 'mw-layout-notification-premim-version');
    }
}
