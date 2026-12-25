<?php

namespace FlareWeber\Builder;

use FlareWeber\Admin\MediaRepository;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use InvalidArgumentException;
use RuntimeException;

/**
 * Free photos for a site: the ones that ship with FlareWeber, and a search
 * through the WordPress photo directory. Everything in that directory is CC0,
 * so nobody has to be credited.
 */
class PhotoSearch
{
    private const API = 'https://wordpress.org/photos/wp-json/wp/v2/';

    /** Where the directory keeps its files. Nothing is fetched from another host. */
    private const HOST = 'pd.w.org';

    private const TYPES = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'];

    private const PER_PAGE = 24;

    private const MAX_BYTES = 26214400;

    /** Large enough for a photo across the whole screen. */
    private const LONG_SIDE = 1600;

    public function __construct(private readonly Library $library, private readonly MediaRepository $media)
    {
    }

    /** @return array{results: array<int, array{id: string, name: string, thumb: string}>, more: bool} */
    public function search(string $query, int $page = 1): array
    {
        $response = $this->http()->get(self::API . 'photos', [
            'search' => $query, 'page' => $page, 'per_page' => self::PER_PAGE, 'orderby' => 'relevance',
            '_fields' => 'id,title,content,photo-thumbnail-url',
        ]);
        // Asking for a page after the last one is answered with an error.
        if ($response->status() === 400 && $page > 1) {
            return ['results' => [], 'more' => false];
        }
        if ($response->status() === 429) {
            throw new RuntimeException('The photo search is busy. Try again in a minute.');
        }
        if (!$response->successful() || !is_array($response->json())) {
            throw new RuntimeException('The photo search is not available right now.');
        }

        $results = [];
        foreach ($response->json() as $row) {
            $thumb = is_array($row) ? (string) ($row['photo-thumbnail-url'] ?? '') : '';
            if ($this->allowed($thumb)) {
                $results[] = ['id' => (string) (int) $row['id'], 'name' => $this->nameOf($row), 'thumb' => $thumb];
            }
        }

        return ['results' => $results, 'more' => $page < (int) $response->header('X-WP-TotalPages')];
    }

    /** @return array<string, mixed> the photo as an entry of the media library */
    public function importFound(string $id): array
    {
        if (preg_match('/^[1-9]\d{0,11}$/D', $id) !== 1) {
            throw new InvalidArgumentException('That photo does not exist.');
        }
        $photo = $this->http()->get(self::API . 'photos/' . $id, ['_fields' => 'title,content,featured_media']);
        $file = $photo->successful() ? $this->http()->get(self::API . 'media/' . (int) $photo->json('featured_media'), ['_fields' => 'source_url,media_details']) : null;
        $url = $file?->successful() ? $this->bestSize((array) $file->json()) : '';
        if (!$this->allowed($url)) {
            throw new RuntimeException('That photo is no longer available.');
        }

        $image = $this->http()->timeout(60)->get($url);
        $type = strtolower(trim(explode(';', $image->header('Content-Type'))[0]));
        if (!$image->successful() || !isset(self::TYPES[$type]) || strlen($image->body()) > self::MAX_BYTES || @getimagesizefromstring($image->body()) === false) {
            throw new RuntimeException('That photo could not be downloaded.');
        }
        $name = $this->nameOf((array) $photo->json());

        return $this->store($image->body(), mb_substr($name, 0, 80) . '.' . self::TYPES[$type]) + ['alt' => $name];
    }

    /** The smallest version that is still large enough. @param array<string, mixed> $file */
    private function bestSize(array $file): string
    {
        $sizes = array_filter((array) ($file['media_details']['sizes'] ?? []), fn ($size) => is_array($size) && max($size['width'] ?? 0, $size['height'] ?? 0) >= self::LONG_SIDE);
        usort($sizes, fn (array $a, array $b) => $a['width'] <=> $b['width']);

        return (string) ($sizes[0]['source_url'] ?? $file['source_url'] ?? '');
    }

    /** @param array<string, mixed> $row */
    private function nameOf(array $row): string
    {
        $text = html_entity_decode(strip_tags((string) ($row['content']['rendered'] ?? '')), ENT_QUOTES | ENT_HTML5, 'UTF-8');

        return trim(mb_substr(trim((string) preg_replace('/\s+/u', ' ', $text)), 0, 160)) ?: 'Photo';
    }

    /** Copy a photo that ships with FlareWeber into the media library, for products and posts. */
    public function importBundled(string $id): array
    {
        if (!in_array($id, array_column($this->library->json('photos'), 'id'), true)) {
            throw new InvalidArgumentException('That photo does not exist.');
        }

        return $this->store((string) file_get_contents($this->library->path('photos/' . $id . '.webp')), $id . '.webp');
    }

    /** @return array<string, mixed> */
    private function store(string $body, string $name): array
    {
        $temporary = (string) tempnam(sys_get_temp_dir(), 'fw-photo-');
        file_put_contents($temporary, $body);
        try {
            return $this->media->upload(new UploadedFile($temporary, $name, null, null, true));
        } finally {
            if (is_file($temporary)) {
                @unlink($temporary);
            }
        }
    }

    private function allowed(string $url): bool
    {
        $parts = parse_url($url);

        return ($parts['scheme'] ?? '') === 'https' && !isset($parts['port']) && ($parts['host'] ?? '') === self::HOST;
    }

    private function http(): \Illuminate\Http\Client\PendingRequest
    {
        return Http::timeout(20)->withHeaders(['Accept' => '*/*', 'User-Agent' => 'FlareWeber'])->withOptions(['allow_redirects' => false]);
    }
}
