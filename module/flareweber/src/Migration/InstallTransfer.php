<?php

namespace FlareWeber\Migration;

use FlareWeber\Admin\InstallSettings;
use FlareWeber\Builder\Design;
use FlareWeber\Builder\Theme;
use Illuminate\Support\Facades\DB;

/**
 * What a bundle carries about the install itself: theme, currency, logo, site
 * title, theme colours and the styles made in the live editor. Every site in
 * an install shares these, so an import only applies them to an empty install.
 */
class InstallTransfer
{
    private const WEBSITE_OPTIONS = [
        'website_title', 'website_name', 'website_description', 'website_keywords', 'website_head', 'website_footer',
        'logo', 'logo_dark', 'favicon_image', 'maskable_icon', 'fonts', 'date_format',
    ];

    /** Option groups of the theme and of the modules it places in its header and footer. */
    private const THEME_GROUPS = '/^(mw-template-|header|footer|logo|main-navigation)[A-Za-z0-9_-]*$/';

    private const MAX_CSS_BYTES = 1048576;

    /** @return array<string, mixed> */
    public function export(): array
    {
        $css = $this->cssPath(InstallSettings::template());

        return [
            'currency' => InstallSettings::currency(),
            'template' => InstallSettings::template(),
            'options' => DB::table('options')->orderBy('id')->get(['option_key', 'option_value', 'option_group', 'module'])
                ->map(fn ($row) => (array) $row)->filter(fn (array $row) => self::allowed($row))->values()->all(),
            'live_edit_css' => is_file($css) ? (string) file_get_contents($css) : '',
        ];
    }

    /**
     * @param array<string, mixed> $data the bundle's "install" part, empty in older bundles
     * @return string[] what the user should know about
     */
    public function import(array $data, bool $emptyInstall): array
    {
        $currency = is_string($data['currency'] ?? null) ? strtoupper($data['currency']) : '';
        $template = is_string($data['template'] ?? null) ? $data['template'] : '';
        $knownCurrency = isset(InstallSettings::CURRENCIES[$currency]);

        if (!$emptyInstall) {
            return $knownCurrency && $currency !== InstallSettings::currency()
                ? ['The export was priced in ' . $currency . ', this install uses ' . InstallSettings::currency() . '. Prices were not converted.']
                : [];
        }

        if ($knownCurrency) {
            InstallSettings::setCurrency($currency);
        }
        foreach (is_array($data['options'] ?? null) ? $data['options'] : [] as $row) {
            if (is_array($row) && self::allowed($row)) {
                app()->option_manager->save([
                    'option_key' => $row['option_key'],
                    'option_value' => (string) ($row['option_value'] ?? ''),
                    'option_group' => $row['option_group'],
                ] + (is_string($row['module'] ?? null) ? ['module' => $row['module']] : []));
            }
        }

        if ($template === '') {
            return [];
        }
        if ($template === Theme::NAME) {
            Theme::install();
        }
        if (!InstallSettings::setTemplate($template)) {
            return ['The theme "' . $template . '" is not installed here, so the site uses "' . InstallSettings::template() . '".'];
        }
        $this->writeCss($template, $data['live_edit_css'] ?? '');

        return [];
    }

    /** @param array<string, mixed> $row */
    public static function allowed(array $row): bool
    {
        $key = $row['option_key'] ?? null;
        $group = $row['option_group'] ?? null;
        if (!is_string($key) || !is_string($group) || !is_scalar($row['option_value'] ?? '')
            || preg_match(LayoutExporter::SECRET, $key) === 1) {
            return false;
        }

        return match ($group) {
            'website' => in_array($key, self::WEBSITE_OPTIONS, true),
            Design::OPTION_GROUP => $key === Design::OPTION_KEY,
            default => preg_match(self::THEME_GROUPS, $group) === 1,
        };
    }

    private function writeCss(string $template, mixed $css): void
    {
        if (!is_string($css) || trim($css) === '' || strlen($css) > self::MAX_CSS_BYTES) {
            return;
        }

        $path = $this->cssPath($template);
        if (!is_dir(dirname($path))) {
            mkdir(dirname($path), 0775, true);
        }
        file_put_contents($path, $css);
    }

    /** Callers pass the id of an installed theme, basename() keeps it inside the folder regardless. */
    private function cssPath(string $template): string
    {
        return rtrim(base_path(), '/') . '/userfiles/css/' . basename($template) . '/live_edit.css';
    }
}
