<?php

namespace FlareWeber\Admin;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use MicroweberPackages\Media\Models\Media;

/** Images attached to a post or product (rows in Microweber's media table). */
class ContentImages
{
    public function __construct(private readonly MediaRepository $library, private readonly ContentEditor $editor)
    {
    }

    /** @return array<int, array{id: int, url: string}> */
    public function list(int $contentId): array
    {
        return $this->rows($contentId)->get()
            ->map(fn (Media $row) => ['id' => (int) $row->id, 'url' => $this->library->absoluteUrl((string) $row->filename)])
            ->filter(fn (array $image) => $image['url'] !== '')
            ->values()
            ->all();
    }

    /** Add an uploaded file or a picture that is already in the media library. */
    public function add(int $contentId, ?UploadedFile $file, ?string $url): int
    {
        if ($file !== null) {
            $url = $this->library->upload($file)['url'];
        } elseif (!$this->library->isLocal((string) $url)) {
            throw new InvalidArgumentException('Choose a picture from the media library.');
        }

        $extension = strtolower(pathinfo((string) parse_url((string) $url, PHP_URL_PATH), PATHINFO_EXTENSION));
        if (!in_array($extension, MediaRepository::IMAGE_EXTENSIONS, true)) {
            throw new InvalidArgumentException('That file is not a picture.');
        }

        $media = new Media();
        $media->forceFill([
            'rel_type' => 'content',
            'rel_id' => (string) $contentId,
            'media_type' => 'picture',
            'filename' => $this->library->storedUrl((string) $url),
            'position' => (int) $this->rows($contentId)->max('position') + 1,
        ])->save();
        $this->touch($contentId);

        return (int) $media->id;
    }

    /** Replace every image with one, used for a post's cover. */
    public function replace(int $contentId, ?UploadedFile $file, ?string $url): void
    {
        $old = $this->rows($contentId)->pluck('id')->all();
        $this->add($contentId, $file, $url);
        Media::query()->whereIn('id', $old)->delete();
        $this->touch($contentId);
    }

    public function clear(int $contentId): void
    {
        $this->rows($contentId)->delete();
        $this->touch($contentId);
    }

    /** Detaches the picture; the file stays in the media library. */
    public function remove(int $contentId, int $imageId): bool
    {
        $deleted = $this->rows($contentId)->where('id', $imageId)->delete() > 0;
        $this->touch($contentId);

        return $deleted;
    }

    /** @param array<int, mixed> $ids */
    public function reorder(int $contentId, array $ids): void
    {
        foreach (array_values($ids) as $position => $id) {
            Media::query()->where('rel_type', 'content')->where('rel_id', $contentId)->where('id', (int) $id)
                ->update(['position' => $position + 1]);
        }
        $this->touch($contentId);
    }

    private function rows(int $contentId)
    {
        return Media::query()->where('rel_type', 'content')->where('rel_id', $contentId)
            ->where('media_type', 'picture')->orderBy('position')->orderBy('id');
    }

    private function touch(int $contentId): void
    {
        DB::table('content')->where('id', $contentId)->update(['updated_at' => now()]);
        $this->editor->clearCache();
    }
}
