<?php

namespace FlareWeber\Builder;

use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;

/**
 * The look of the whole site: colours, fonts, corners, buttons, header and
 * footer. builder/engine.js writes the same CSS in the editor; the tests
 * compare the two.
 */
class Design
{
    public const OPTION_GROUP = 'flareweber';

    public const OPTION_KEY = 'design';

    public const COLORS = ['bg', 'soft', 'text', 'muted', 'line', 'brand', 'brandText', 'accent', 'dark', 'darkText'];

    private const RADIUS = ['none' => [0, 0, 0], 's' => [6, 10, 6], 'm' => [12, 18, 10], 'l' => [20, 32, 16]];

    private const SIZE = ['s' => '.94', 'm' => '1', 'l' => '1.08'];

    private const DEFAULTS = [
        'palette' => 'clear-sky',
        'colors' => [],
        'fonts' => ['heading' => 'figtree', 'body' => 'figtree', 'weight' => '700'],
        'radius' => 'm',
        'buttons' => 'solid',
        'pill' => false,
        'size' => 'm',
        'logo' => null,
        'logoHeight' => 44,
        'header' => ['layout' => 'left', 'sticky' => true, 'tone' => 'base', 'button' => ['label' => '', 'href' => ''], 'search' => false, 'account' => false],
        'footer' => ['layout' => 'columns', 'tone' => 'soft', 'text' => '', 'copyright' => '', 'social' => [], 'contact' => []],
    ];

    public function __construct(private readonly Library $library, private readonly PageDocument $documents)
    {
    }

    /** @return array<string, mixed> */
    public function get(): array
    {
        $stored = json_decode((string) app()->option_manager->get(self::OPTION_KEY, self::OPTION_GROUP), true);

        return $this->clean(is_array($stored) ? $stored : []);
    }

    public static function changedAt(): ?string
    {
        $time = DB::table('options')->where('option_group', self::OPTION_GROUP)->where('option_key', self::OPTION_KEY)->max('updated_at');

        return $time === null ? null : (string) $time;
    }

    /** Whether colours, fonts, header or footer were changed after a publish. */
    public static function changedSince(CarbonInterface $since): bool
    {
        return (string) self::changedAt() > $since->copy()->utc()->format('Y-m-d H:i:s');
    }

    /**
     * @param array<string, mixed> $design
     * @return array<string, mixed> what was stored
     */
    public function save(array $design): array
    {
        $design = $this->clean($design);
        app()->option_manager->save([
            'option_key' => self::OPTION_KEY,
            'option_group' => self::OPTION_GROUP,
            'option_value' => json_encode($design, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE),
        ]);

        return $design;
    }

    /**
     * Keep what is known and valid, fill in the rest.
     *
     * @param array<string, mixed> $in
     * @return array<string, mixed>
     */
    public function clean(array $in): array
    {
        $palettes = array_column($this->library->json('palettes'), null, 'id');
        $families = $this->library->json('fonts')['families'];
        $pick = fn (mixed $value, array $allowed, string $fallback) => in_array($value, $allowed, true) ? $value : $fallback;
        $map = fn (string $key) => is_array($in[$key] ?? null) ? $in[$key] : [];
        $tones = ['base', 'soft', 'brand', 'dark'];

        $palette = $pick($in['palette'] ?? null, [...array_keys($palettes), 'custom'], self::DEFAULTS['palette']);
        $colors = ($palettes[$palette] ?? $palettes[self::DEFAULTS['palette']])['colors'];
        foreach (self::COLORS as $name) {
            $value = $map('colors')[$name] ?? null;
            if (is_string($value) && preg_match('/^#[0-9a-f]{6}$/iD', $value) === 1) {
                $colors[$name] = strtolower($value);
            }
        }

        $fonts = $map('fonts') + self::DEFAULTS['fonts'];
        $header = $map('header') + self::DEFAULTS['header'];
        $footer = $map('footer') + self::DEFAULTS['footer'];
        $text = ['type' => 'text'];
        $area = ['type' => 'area'];
        $link = ['type' => 'link'];
        $icon = ['type' => 'icon'];

        return [
            'palette' => $palette,
            'colors' => array_replace(array_fill_keys(self::COLORS, ''), $colors),
            'fonts' => [
                'heading' => $pick($fonts['heading'], array_keys($families), self::DEFAULTS['fonts']['heading']),
                'body' => $pick($fonts['body'], array_keys($families), self::DEFAULTS['fonts']['body']),
                'weight' => preg_match('/^[1-9]\d{2}$/D', (string) (is_scalar($fonts['weight']) ? $fonts['weight'] : '')) === 1 ? (string) $fonts['weight'] : '700',
            ],
            'radius' => $pick($in['radius'] ?? null, array_keys(self::RADIUS), 'm'),
            'buttons' => $pick($in['buttons'] ?? null, ['solid', 'outline', 'soft'], 'solid'),
            'pill' => !empty($in['pill']),
            'size' => $pick($in['size'] ?? null, array_keys(self::SIZE), 'm'),
            'logo' => $this->documents->value(['type' => 'image'], $in['logo'] ?? null),
            'logoHeight' => min(90, max(24, (int) (is_numeric($in['logoHeight'] ?? null) ? $in['logoHeight'] : self::DEFAULTS['logoHeight']))),
            'header' => [
                'layout' => $pick($header['layout'], ['left', 'center', 'split'], 'left'),
                'sticky' => !empty($header['sticky']),
                'tone' => $pick($header['tone'], $tones, 'base'),
                'button' => $this->documents->value(['type' => 'button'], $header['button']),
                'search' => !empty($header['search']),
                'account' => !empty($header['account']),
            ],
            'footer' => [
                'layout' => $pick($footer['layout'], ['columns', 'simple', 'center'], 'columns'),
                'tone' => $pick($footer['tone'], $tones, 'soft'),
                'text' => $this->documents->value($area, $footer['text']),
                'copyright' => $this->documents->value($text, $footer['copyright']),
                'social' => $this->documents->value(['type' => 'list', 'max' => 12, 'fields' => ['icon' => $icon, 'title' => $text, 'href' => $link]], $footer['social']),
                'contact' => $this->documents->value(['type' => 'list', 'max' => 8, 'fields' => ['icon' => $icon, 'text' => $area, 'href' => $link]], $footer['contact']),
            ],
        ];
    }

    /** Contrast between two colours, from 1 (the same) to 21. */
    public static function contrast(string $a, string $b): float
    {
        $light = function (string $hex): float {
            [$r, $g, $b] = array_map(function (int $i) use ($hex) {
                $value = hexdec(substr($hex, $i, 2)) / 255;

                return $value <= 0.04045 ? $value / 12.92 : (($value + 0.055) / 1.055) ** 2.4;
            }, [1, 3, 5]);

            return 0.2126 * $r + 0.7152 * $g + 0.0722 * $b;
        };
        [$x, $y] = [$light($a), $light($b)];

        return (max($x, $y) + 0.05) / (min($x, $y) + 0.05);
    }

    /** @param array<string, mixed> $design */
    public function css(array $design): string
    {
        $families = $this->library->json('fonts')['families'];
        $c = $design['colors'];
        [$radius, $large, $button] = self::RADIUS[$design['radius']];
        $heading = $families[$design['fonts']['heading']];

        $vars = '';
        foreach (self::COLORS as $name) {
            $vars .= '--s-' . $name . ':' . $c[$name] . ';';
        }
        // A dark brand colour would disappear on dark sections; buttons there turn light instead.
        $seen = self::contrast($c['brand'], $c['dark']) >= 2;
        $vars .= '--s-darkAcc:' . ($seen ? $c['brand'] : $c['darkText']) . ';--s-darkAccText:' . ($seen ? $c['brandText'] : $c['dark']) . ';--s-font-head:' . $heading['stack'] . ';--s-font-body:' . $families[$design['fonts']['body']]['stack']
            . ';--s-head-weight:' . $design['fonts']['weight'] . ';--s-head-track:' . (in_array($heading['category'], ['script', 'mono'], true) ? '0' : '-.015em')
            . ';--s-radius:' . $radius . 'px;--s-radius-l:' . $large . 'px;--s-btn-radius:' . ($design['pill'] ? 999 : $button) . 'px'
            . ';--s-size:' . self::SIZE[$design['size']] . ';--s-logo-h:' . $design['logoHeight'] . 'px';

        return ':root{--fw-accent:' . $c['brand'] . ';--fw-accent-text:' . $c['brandText'] . '}.fw-site{' . $vars . '}';
    }

    /** @param array<string, mixed> $design */
    public function fontFaces(array $design): string
    {
        $css = '';
        foreach (array_unique([$design['fonts']['heading'], $design['fonts']['body']]) as $id) {
            $family = $this->library->json('fonts')['families'][$id];
            foreach ($family['files'] as $file) {
                $css .= '@font-face{font-family:"' . $family['name'] . '";font-style:' . $file['style'] . ';font-weight:' . $file['weight']
                    . ';font-display:swap;src:url("' . $this->library->url('fonts/' . $file['file']) . '") format("woff2");unicode-range:' . $file['range'] . '}';
            }
        }

        return $css;
    }
}
