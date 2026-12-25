<?php

namespace FlareWeber\Builder;

/**
 * Checks page documents before they are stored. A document is
 * {v, sections: [{id, type, props, style}]}; what each section may hold comes
 * from its fields in the library.
 */
class PageDocument
{
    public const MAX_SECTIONS = 80;

    private const TONES = ['base', 'soft', 'brand', 'dark', 'image'];

    private const SPACES = ['none', 's', 'm', 'l'];

    private const PATTERNS = ['none', 'dots', 'grid', 'glow', 'waves', 'diagonal'];

    public function __construct(private readonly Library $library, private readonly RichText $richText)
    {
    }

    /**
     * @param array<string, mixed> $doc
     * @return array{v: int, sections: array<int, array<string, mixed>>}
     */
    public function clean(array $doc): array
    {
        $known = $this->library->sections();
        $sections = [];
        $ids = [];

        foreach (array_slice(array_values(is_array($doc['sections'] ?? null) ? $doc['sections'] : []), 0, self::MAX_SECTIONS) as $item) {
            $type = is_array($item) && is_string($item['type'] ?? null) ? $item['type'] : '';
            if (!isset($known[$type])) {
                continue;
            }
            $id = is_string($item['id'] ?? null) && preg_match('/^s[a-z0-9]{3,20}$/D', $item['id']) === 1 ? $item['id'] : '';
            while ($id === '' || isset($ids[$id])) {
                $id = 's' . bin2hex(random_bytes(4));
            }
            $ids[$id] = true;

            $props = is_array($item['props'] ?? null) ? $item['props'] : [];
            $clean = [];
            foreach ($known[$type]['fields'] as $key => $field) {
                $clean[$key] = array_key_exists($key, $props) ? $this->value($field, $props[$key]) : $known[$type]['defaults'][$key];
            }
            $sections[] = [
                'id' => $id,
                'type' => $type,
                'props' => $clean,
                'style' => $this->style(is_array($item['style'] ?? null) ? $item['style'] : [], $known[$type]['style']),
            ];
        }

        return ['v' => 1, 'sections' => $sections];
    }

    /** Whether the page has a form that visitors can send. @param array<string, mixed> $doc */
    public function hasForm(array $doc): bool
    {
        $known = $this->library->sections();
        foreach ($doc['sections'] ?? [] as $item) {
            if (!empty($known[$item['type']]['form']) && empty($item['style']['hidden'])) {
                return true;
            }
        }

        return false;
    }

    /** @param array<string, mixed> $field */
    public function value(array $field, mixed $value): mixed
    {
        return match ($field['type']) {
            'text', 'link' => mb_substr(self::line($value), 0, 1000),
            'area' => mb_substr(self::lines($value), 0, 10000),
            'rich' => is_string($value) ? $this->richText->clean(mb_substr($value, 0, 100000)) : '',
            'icon' => is_string($value) && isset($this->library->json('icons')[$value]) ? $value : '',
            'image' => $this->image($value),
            'button' => [
                'label' => mb_substr(self::line(is_array($value) ? $value['label'] ?? '' : ''), 0, 120),
                'href' => mb_substr(self::line(is_array($value) ? $value['href'] ?? '' : ''), 0, 1000),
            ],
            'toggle' => is_bool($value) ? $value : in_array($value, [1, '1', 'true'], true),
            'number' => min($field['max'] ?? 1000, max($field['min'] ?? 0, is_numeric($value) ? (int) $value : 0)),
            'category' => is_numeric($value) ? max(0, (int) $value) : 0,
            'select' => (is_string($value) || is_int($value)) && isset($field['options'][$value]) ? (string) $value : Library::blank($field),
            'list' => $this->items($field, $value),
            default => null,
        };
    }

    /**
     * @param array<string, mixed> $field
     * @return array<int, array<string, mixed>>
     */
    private function items(array $field, mixed $value): array
    {
        $items = [];
        foreach (array_slice(is_array($value) ? array_values($value) : [], 0, $field['max'] ?? 50) as $item) {
            if (!is_array($item)) {
                continue;
            }
            $clean = [];
            foreach ($field['fields'] as $key => $inner) {
                $clean[$key] = $this->value($inner, $item[$key] ?? Library::blank($inner));
            }
            $items[] = $clean;
        }

        return $items;
    }

    /** @return array{src: string, alt: string, focus?: string}|null */
    private function image(mixed $value): ?array
    {
        $src = is_array($value) && is_string($value['src'] ?? null) ? trim($value['src']) : '';
        if (strlen($src) > 2000 || preg_match('~^(https?://|/(?!/))[^\s"\'<>\\\\]+$~D', $src) !== 1) {
            return null;
        }
        $image = ['src' => $src, 'alt' => mb_substr(self::line($value['alt'] ?? ''), 0, 300)];
        if (is_string($value['focus'] ?? null) && preg_match('/^\d{1,3}% \d{1,3}%$/D', $value['focus']) === 1) {
            $image['focus'] = $value['focus'];
        }

        return $image;
    }

    /**
     * @param array<string, mixed> $style
     * @param array<string, mixed> $base the section's own look
     * @return array<string, mixed>
     */
    private function style(array $style, array $base): array
    {
        $pick = fn (string $key, array $allowed, string $fallback) => in_array($style[$key] ?? null, $allowed, true) ? $style[$key] : ($base[$key] ?? $fallback);
        $clean = [
            'tone' => $pick('tone', self::TONES, 'base'),
            'space' => $pick('space', self::SPACES, 'm'),
            'pattern' => $pick('pattern', self::PATTERNS, 'none'),
        ];
        $image = $this->image(array_key_exists('image', $style) ? $style['image'] : ($base['image'] ?? null));
        if ($image !== null) {
            $clean['image'] = $image;
        }
        if (is_string($style['anchor'] ?? null) && preg_match('/^[A-Za-z][\w-]{0,60}$/D', $style['anchor']) === 1) {
            $clean['anchor'] = $style['anchor'];
        }
        if (!empty($style['hidden'])) {
            $clean['hidden'] = true;
        }

        return $clean;
    }

    private static function line(mixed $value): string
    {
        return trim((string) preg_replace('/\s+/u', ' ', self::lines($value)));
    }

    private static function lines(mixed $value): string
    {
        $text = is_scalar($value) && !is_bool($value) ? (string) $value : '';
        $text = mb_check_encoding($text, 'UTF-8') ? $text : '';

        return trim((string) preg_replace(['/\r\n?/', '/[\x00-\x08\x0B-\x1F\x7F]/'], ["\n", ''], $text));
    }
}
