<?php

namespace FlareWeber\Builder;

use InvalidArgumentException;

/**
 * Renders section templates on the server. builder/engine.js does the same in
 * the page editor; the tests render every section with both and compare.
 * Change them together. The template language is described in Library.
 */
class Template
{
    private const TAG = '/\{\{\s*([#^\/&]?)\s*([^}]*?)\s*\}\}/';

    private const HELPERS = ['e', 'br', 'icon', 'img', 'btn', 'href', 'map', 'video', 'frame'];

    private const IMAGE_ADDRESS = '#^(https?://|/(?!/))#';

    private const FOCUS = '/^\d{1,3}% \d{1,3}%$/';

    /** @var array<string, array<int, array<string, mixed>>> */
    private static array $parsed = [];

    /** Whether the heading of this section is the page's h1: the first one that is not empty. */
    private bool $first = false;

    /**
     * @param array<string, string> $icons  icon name => svg markup
     * @param array<string, string> $links  page slug => address
     * @param array<string, mixed> $data  products, posts and other content of the site
     */
    public function __construct(
        private readonly array $icons = [],
        private readonly array $links = [],
        private readonly array $data = []
    ) {
    }

    /** @param array<string, mixed> $props */
    public function render(string $source, array $props): string
    {
        return $this->run(self::parse($source), [['value' => $props, 'n' => 0]]);
    }

    /**
     * One section of a page document.
     *
     * @param array{id: string, category: string, html: string, defaults: array<string, mixed>, style?: array<string, string>, data?: string} $def
     * @param array{id: string, props?: array<string, mixed>, style?: array<string, mixed>} $item
     */
    public function section(array $def, array $item, bool $first = false): string
    {
        $props = ($item['props'] ?? []) + $def['defaults'];
        $data = $this->feed($def, $props);
        if ($data === null) {
            return '';
        }
        $this->first = $first;
        $style = $item['style'] ?? [];
        $base = $def['style'] ?? [];
        $image = array_key_exists('image', $style) ? $style['image'] : ($base['image'] ?? null);
        $image = is_array($image)
            && preg_match('#^(https?://|/(?!/))[^\s"\'()<>\\\\]+$#D', (string) ($image['src'] ?? '')) === 1 ? $image : null;
        $tone = self::pick($style['tone'] ?? $base['tone'] ?? '', ['base', 'soft', 'brand', 'dark', 'image'], 'base');
        if ($tone === 'image' && $image === null) {
            $tone = 'dark';
        }
        $anchor = (string) ($style['anchor'] ?? '');

        return '<section class="s s-' . $def['category'] . ' s-' . $def['id'] . '" id="' . self::esc(preg_match('/^[\w-]+$/D', $anchor) === 1 ? $anchor : $item['id'])
            . '" data-tone="' . $tone . '" data-space="' . self::pick($style['space'] ?? $base['space'] ?? '', ['none', 's', 'm', 'l'], 'm')
            . '" data-pattern="' . self::pick($style['pattern'] ?? $base['pattern'] ?? '', ['none', 'dots', 'grid', 'glow', 'waves', 'diagonal'], 'none') . '">'
            . ($tone === 'image' ? '<img class="s-bgimg" src="' . self::esc($image['src']) . '" alt="" loading="lazy" decoding="async"' . self::focus($image) . '>' : '')
            . $this->run(self::parse($def['html']), [['value' => $data, 'n' => 0], ['value' => $props, 'n' => 0]]) . '</section>';
    }

    /**
     * Products, posts or categories for a section that lists them; null when
     * there are none, which leaves the section out of the page.
     *
     * @param array<string, mixed> $def
     * @param array<string, mixed> $props
     * @return array<string, mixed>|null
     */
    private function feed(array $def, array $props): ?array
    {
        $kind = $def['data'] ?? null;
        if ($kind === null) {
            return [];
        }
        $list = $this->data[$kind] ?? [];
        if ($kind === 'listing') {
            return $list;
        }
        $category = (int) (is_scalar($props['category'] ?? null) ? $props['category'] : 0);
        if ($category > 0) {
            $list = array_filter($list, fn (array $item) => in_array($category, $item['categories'] ?? [], true));
        }
        $count = (int) ($def['limit'] ?? (is_scalar($props['count'] ?? null) ? $props['count'] : 0));
        $list = array_slice(array_values($list), 0, min(24, max(1, $count ?: 6)));

        return $list === [] ? null : [$kind => $list];
    }

    /** @return array<int, array<string, mixed>> */
    public static function parse(string $source): array
    {
        $key = md5($source);
        if (isset(self::$parsed[$key])) {
            return self::$parsed[$key];
        }

        preg_match_all(self::TAG, $source, $tags, PREG_SET_ORDER | PREG_OFFSET_CAPTURE);
        $stack = [['key' => null, 'body' => []]];
        $last = 0;
        foreach ($tags as $tag) {
            [$whole, $at] = $tag[0];
            $sign = $tag[1][0];
            $name = $tag[2][0];
            $top = count($stack) - 1;
            if ($at > $last) {
                $stack[$top]['body'][] = ['t' => 'text', 'v' => substr($source, $last, $at - $last)];
            }
            $last = $at + strlen($whole);

            if ($sign === '#' || $sign === '^') {
                $stack[] = ['t' => $sign, 'key' => $name, 'body' => []];
            } elseif ($sign === '/') {
                if ($top < 1 || $stack[$top]['key'] !== $name) {
                    throw new InvalidArgumentException("Unexpected {{/{$name}}}");
                }
                $node = array_pop($stack);
                $stack[$top - 1]['body'][] = $node;
            } elseif ($sign === '&') {
                $stack[$top]['body'][] = ['t' => '&', 'key' => $name];
            } else {
                preg_match_all('/"[^"]*"|\S+/', $name, $args);
                $args = array_map(fn (string $a) => trim($a, '"'), $args[0]);
                $stack[$top]['body'][] = in_array($args[0] ?? '', self::HELPERS, true)
                    ? ['t' => 'h', 'name' => $args[0], 'args' => array_slice($args, 1)]
                    : ['t' => 'v', 'key' => $name];
            }
        }
        if (count($stack) > 1) {
            throw new InvalidArgumentException('Missing {{/' . end($stack)['key'] . '}}');
        }
        if ($last < strlen($source)) {
            $stack[0]['body'][] = ['t' => 'text', 'v' => substr($source, $last)];
        }

        return self::$parsed[$key] = $stack[0]['body'];
    }

    /**
     * @param array<int, array<string, mixed>> $nodes
     * @param array<int, array{value: mixed, n: int}> $frames
     */
    private function run(array $nodes, array $frames): string
    {
        $out = '';
        $n = end($frames)['n'];
        foreach ($nodes as $node) {
            if ($node['t'] === 'text') {
                $out .= $node['v'];
                continue;
            }
            if ($node['t'] === 'h') {
                $out .= $this->helper($node['name'], $node['args'], $frames);
                continue;
            }
            if ($node['key'] === '@n') {
                $out .= $n ?: '';
                continue;
            }
            if ($node['key'] === '@h') {
                $out .= $this->first ? 'h1' : 'h2';
                continue;
            }

            $value = $this->find($frames, $node['key']);
            if ($node['t'] === 'v') {
                $out .= self::esc($value);
            } elseif ($node['t'] === '&') {
                $out .= is_string($value) ? preg_replace_callback('/href="(page:[^"]*)"/', fn (array $m) => 'href="' . self::esc($this->href($m[1])) . '"', $value) : '';
            } elseif ($node['t'] === '^') {
                $out .= self::filled($value) ? '' : $this->run($node['body'], $frames);
            } elseif (self::filled($value)) {
                if (is_array($value) && array_is_list($value)) {
                    foreach ($value as $i => $item) {
                        $out .= $this->run($node['body'], [...$frames, ['value' => $item, 'n' => $i + 1]]);
                    }
                } else {
                    $out .= $this->run($node['body'], is_array($value) ? [...$frames, ['value' => $value, 'n' => $n]] : $frames);
                }
            }
        }

        return $out;
    }

    /** @param array<int, array{value: mixed, n: int}> $frames */
    private function find(array $frames, string $key): mixed
    {
        if ($key === '.') {
            return end($frames)['value'];
        }
        $parts = explode('.', $key);
        foreach (array_reverse($frames) as $frame) {
            $value = $frame['value'];
            if (is_array($value) && !(array_is_list($value) && $value !== []) && array_key_exists($parts[0], $value)) {
                foreach ($parts as $part) {
                    $value = is_array($value) && array_key_exists($part, $value) ? $value[$part] : null;
                }

                return $value;
            }
        }

        return null;
    }

    /**
     * @param array<int, string> $args
     * @param array<int, array{value: mixed, n: int}> $frames
     */
    private function helper(string $name, array $args, array $frames): string
    {
        if ($name === 'e' || $args === []) {
            return ''; // only marks editable text in the page editor
        }
        if ($name === 'icon') {
            if (str_starts_with($args[0], '=')) {
                return $this->svg(substr($args[0], 1));
            }
            $svg = $this->svg($this->find($frames, $args[0]));

            return $svg !== '' ? '<span class="s-ico">' . $svg . '</span>' : '';
        }

        $value = $this->find($frames, $args[0]);
        $class = $args[1] ?? '';

        return match ($name) {
            'br' => (string) preg_replace('/\r\n|\r|\n/', '<br>', self::esc($value)),
            'href' => self::esc($this->href($value)),
            'btn' => !is_array($value) || ($value['label'] ?? '') === '' ? '' : '<a class="' . self::esc($class ?: 's-btn') . '" href="' . self::esc($this->href($value)) . '"'
                . (preg_match('/^https?:/i', (string) ($value['href'] ?? '')) === 1 ? ' target="_blank" rel="noopener"' : '') . '>' . self::esc($value['label']) . '</a>',
            'img' => !is_array($value) || preg_match(self::IMAGE_ADDRESS, (string) ($value['src'] ?? '')) !== 1 ? '' : '<img' . ($class !== '' ? ' class="' . self::esc($class) . '"' : '')
                . ' src="' . self::esc($value['src']) . '" alt="' . self::esc($value['alt'] ?? '') . '"' . self::focus($value) . ' loading="lazy" decoding="async">',
            'map' => !self::filled($value) || !is_scalar($value) ? '' : self::frame('https://www.google.com/maps?output=embed&q=' . rawurlencode(trim((string) preg_replace('/\s+/', ' ', (string) $value))), 'Map'),
            'video' => is_string($value) ? self::video(trim($value)) : '',
            'frame' => is_string($value) && preg_match('#^https://[^\s<>"]+$#D', $value) === 1 ? self::frame($value, 'Embedded page') : '',
            default => '',
        };
    }

    private static function frame(string $src, string $title): string
    {
        return '<iframe src="' . self::esc($src) . '" title="' . $title . '" loading="lazy" allowfullscreen referrerpolicy="strict-origin-when-cross-origin"></iframe>';
    }

    /** YouTube and Vimeo addresses, or a video file. */
    private static function video(string $url): string
    {
        if (preg_match('~^https://(?:www\.|m\.)?(?:youtube(?:-nocookie)?\.com/(?:watch\?(?:[^\s#]*&)?v=|embed/|shorts/|live/)|youtu\.be/)([\w-]{6,20})~', $url, $m) === 1) {
            return self::frame('https://www.youtube-nocookie.com/embed/' . $m[1], 'Video');
        }
        if (preg_match('~^https://(?:www\.|player\.)?vimeo\.com/(?:video/)?(\d{4,12})~', $url, $m) === 1) {
            return self::frame('https://player.vimeo.com/video/' . $m[1], 'Video');
        }

        return preg_match('~^(https://|/(?!/))[^\s<>"?#]+\.(mp4|webm)$~iD', $url) === 1 ? '<video src="' . self::esc($url) . '" controls playsinline preload="metadata"></video>' : '';
    }

    public function svg(mixed $name): string
    {
        $body = is_string($name) ? ($this->icons[$name] ?? '') : '';

        return $body === '' ? '' : '<svg class="s-svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' . $body . '</svg>';
    }

    public function href(mixed $value): string
    {
        $href = trim((string) (is_array($value) ? ($value['href'] ?? '') : (is_scalar($value) ? $value : '')));
        if (preg_match('#^page:([\w/-]*)(\#[\w-]+)?$#D', $href, $page) === 1) {
            return isset($this->links[$page[1]]) ? $this->links[$page[1]] . ($page[2] ?? '') : '#';
        }

        return preg_match('~^(https?://|mailto:|tel:|/(?!/)|#)~i', $href) === 1 && preg_match('/[\s<>"]/', $href) !== 1 ? $href : '#';
    }

    public static function filled(mixed $value): bool
    {
        if (is_array($value)) {
            return match (true) {
                $value === [] => false,
                array_is_list($value) => true,
                array_key_exists('src', $value) => (string) $value['src'] !== '',
                array_key_exists('label', $value) && array_key_exists('href', $value) => (string) $value['label'] !== '',
                default => true,
            };
        }

        return $value !== null && $value !== false && $value !== '' && $value !== 0;
    }

    public static function esc(mixed $value): string
    {
        return is_string($value) || is_int($value) || is_float($value) ? htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') : '';
    }

    /** @param array<string, mixed> $image */
    private static function focus(array $image): string
    {
        $focus = (string) ($image['focus'] ?? '');

        return preg_match(self::FOCUS, $focus) === 1 ? ' style="object-position:' . $focus . '"' : '';
    }

    /** @param string[] $allowed */
    private static function pick(mixed $value, array $allowed, string $fallback): string
    {
        return in_array($value, $allowed, true) ? $value : $fallback;
    }
}
