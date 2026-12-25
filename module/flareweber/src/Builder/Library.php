<?php

namespace FlareWeber\Builder;

use RuntimeException;

/**
 * Everything the page builder ships with, read from the builder/ folder:
 * sections, starter sites, page templates, palettes, fonts, photos and icons.
 *
 * A section file is an HTML comment holding JSON (name, category fields,
 * default content) followed by a template:
 *
 *   {{key}} {{a.b}} {{.}}   escaped text; {{br key}} keeps line breaks; {{&key}} rich text
 *   {{#key}}..{{/key}}      when filled, once per item of a list; {{^key}}..{{/key}} when empty
 *   {{@n}} {{@h}}           number of the list item; h1 for the first heading of a page, h2 for the others
 *   {{img key "class"}} {{btn key "class"}} {{icon key}} {{icon =name}} {{href key}}
 *   {{map key}} {{video key}} {{frame key}}
 *   {{e key}} {{e}}         marks text and list items the editor can change in place
 *   {{>name}}               a shared part from sections/_partials
 */
class Library
{
    /** Address of the module's builder folder below the site address. */
    private const PUBLIC_PATH = '/userfiles/modules/flareweber/builder';

    /** @var array<string, mixed> */
    private array $files = [];

    /** @var array<string, array<string, mixed>>|null */
    private ?array $sections = null;

    /** @var array<string, array<string, mixed>>|null */
    private ?array $photos = null;

    public function __construct(private readonly ?string $root = null, private readonly ?string $url = null)
    {
    }

    public function path(string $file = ''): string
    {
        return ($this->root ?? dirname(__DIR__, 2) . '/builder') . ($file !== '' ? '/' . $file : '');
    }

    public function url(string $file = ''): string
    {
        $base = $this->url ?? rtrim((string) parse_url(function_exists('site_url') ? (string) \site_url() : '', PHP_URL_PATH), '/') . self::PUBLIC_PATH;

        return $base . ($file !== '' ? '/' . $file : '');
    }

    /** Changes with every update of the files, so browsers do not keep old ones. */
    public function version(): string
    {
        return substr(md5(implode('|', array_map(fn (string $file) => (string) @filemtime($this->path($file)), ['engine.js', 'icons.json', 'icon-tags.json', 'photos.json']))), 0, 10);
    }

    /** @return array<int|string, mixed> palettes, fonts, photos, icons or icon-tags */
    public function json(string $name): array
    {
        return $this->files[$name] ??= $this->read($this->path($name . '.json'));
    }

    /** @return array<string, array{id: string, name: string, category: string, tags: string, html: string, fields: array<string, array<string, mixed>>, defaults: array<string, mixed>, style: array<string, mixed>, data?: string, only?: string, form?: bool}> */
    public function sections(): array
    {
        if ($this->sections !== null) {
            return $this->sections;
        }

        $sections = [];
        foreach (glob($this->path('sections') . '/[a-z]*/*.html') ?: [] as $file) {
            $id = basename($file, '.html');
            if (preg_match('/^<!--\s*(\{.*?\})\s*-->\s*(.*)$/s', (string) file_get_contents($file), $m) !== 1
                || !is_array($meta = json_decode($m[1], true))) {
                throw new RuntimeException("Section {$id} has no readable description.");
            }

            $fields = [];
            foreach (array_filter(explode(' ', $meta['use'] ?? '')) as $key) {
                $fields[$key] = $this->field($key);
            }
            foreach ($meta['fields'] ?? [] as $key => $field) {
                $fields[$key] = $this->field($field);
            }

            $style = $meta['style'] ?? [];
            if (isset($meta['image'])) {
                $style['image'] = $meta['image'];
            }
            $sections[$id] = [
                'id' => $id,
                'name' => $meta['name'],
                'category' => basename(dirname($file)),
                'tags' => $meta['tags'] ?? '',
                'html' => $this->template($m[2]),
                'fields' => $fields,
                'defaults' => self::complete($fields, $this->withPhotos($meta['defaults'] ?? [])),
                'style' => $this->withPhotos($style),
            ] + array_intersect_key($meta, ['data' => 1, 'only' => 1, 'form' => 1, 'limit' => 1]);
        }

        return $this->sections = $sections;
    }

    /** Header, footer, product and post templates. */
    public function chrome(string $name): string
    {
        return $this->files['chrome/' . $name] ??= $this->template((string) file_get_contents($this->path('chrome/' . basename($name) . '.html')));
    }

    /** @return array<int, array<string, mixed>> page templates or starter sites, in the order they are shown */
    public function templates(string $kind): array
    {
        $list = [];
        foreach (glob($this->path($kind === 'pages' ? 'pages' : 'templates') . '/*.json') ?: [] as $file) {
            $list[] = ['id' => basename($file, '.json')] + $this->withPhotos($this->read($file));
        }
        usort($list, fn (array $a, array $b) => [$a['order'] ?? 99, $a['name']] <=> [$b['order'] ?? 99, $b['name']]);

        return $list;
    }

    /** @return array<string, mixed>|null */
    public function find(string $kind, string $id): ?array
    {
        foreach ($this->templates($kind) as $template) {
            if ($template['id'] === $id) {
                return $template;
            }
        }

        return null;
    }

    /**
     * Give list items and sections a value for every field. The template
     * language looks further out for a key it does not find.
     *
     * @param array<string, array<string, mixed>> $fields
     * @param array<string, mixed> $values
     * @return array<string, mixed>
     */
    public static function complete(array $fields, array $values): array
    {
        $out = [];
        foreach ($fields as $key => $field) {
            $value = $values[$key] ?? self::blank($field);
            if ($field['type'] === 'list') {
                $value = array_map(fn ($item) => self::complete($field['fields'], is_array($item) ? $item : []), array_values(is_array($value) ? $value : []));
            }
            $out[$key] = $value;
        }

        return $out;
    }

    /** @param array<string, mixed> $field */
    public static function blank(array $field): mixed
    {
        return match ($field['type']) {
            'image' => null,
            'button' => ['label' => '', 'href' => ''],
            'toggle' => false,
            'number' => $field['min'] ?? 0,
            'category' => 0,
            'select' => (string) array_key_first($field['options']),
            'list' => [],
            default => '',
        };
    }

    /** Replace "photo:<id>" anywhere in the data with that photo. */
    public function withPhotos(mixed $data): mixed
    {
        if (is_array($data)) {
            return array_map(fn ($value) => $this->withPhotos($value), $data);
        }
        if (!is_string($data) || !str_starts_with($data, 'photo:')) {
            return $data;
        }
        $this->photos ??= array_column($this->json('photos'), null, 'id');
        $id = substr($data, 6);
        if (!isset($this->photos[$id])) {
            throw new RuntimeException("Unknown photo {$id}.");
        }

        return ['src' => $this->url('photos/' . $id . '.webp'), 'alt' => (string) $this->photos[$id]['name']];
    }

    /** @return array<string, mixed> */
    private function field(string|array $field): array
    {
        if (is_string($field)) {
            $field = $this->json('fields')[$field] ?? throw new RuntimeException("Unknown field {$field}.");
        }
        if ($field['type'] === 'list') {
            $field['fields'] = array_map(fn ($item) => $this->field($item), $field['fields']);
        }

        return $field;
    }

    private function template(string $html, int $depth = 0): string
    {
        if ($depth > 5) {
            throw new RuntimeException('Section parts include each other.');
        }

        // Indentation is for people; in a page it is only weight.
        return (string) preg_replace_callback('/\{\{>([a-z]+)\}\}/', function (array $m) use ($depth) {
            return $this->template((string) file_get_contents($this->path('sections/_partials/' . $m[1] . '.html')), $depth + 1);
        }, trim((string) preg_replace('/>\s*\n\s*</', ">\n<", $html)));
    }

    /** @return array<int|string, mixed> */
    private function read(string $file): array
    {
        $data = is_file($file) ? json_decode((string) file_get_contents($file), true) : null;

        return is_array($data) ? $data : throw new RuntimeException('Cannot read ' . basename($file) . '.');
    }
}
