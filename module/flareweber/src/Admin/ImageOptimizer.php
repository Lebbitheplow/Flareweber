<?php

namespace FlareWeber\Admin;

/** Shrinks uploaded photos in place. Does nothing when GD can't handle the file. */
class ImageOptimizer
{
    public const MAX_EDGE = 2560;

    private const QUALITY = 82;

    /** GD holds the whole picture in memory, about five bytes per pixel. */
    private const MAX_PIXELS = 60000000;

    public static function optimize(string $path): void
    {
        $info = function_exists('imagecreatetruecolor') ? @getimagesize($path) : false;
        if ($info === false || $info[0] * $info[1] > self::MAX_PIXELS) {
            return;
        }

        [$width, $height, $type] = $info;
        $read = match ($type) {
            IMAGETYPE_JPEG => 'imagecreatefromjpeg',
            IMAGETYPE_PNG => 'imagecreatefrompng',
            IMAGETYPE_WEBP => 'imagecreatefromwebp',
            default => null, // GIFs may be animated, SVGs are not bitmaps
        };
        if ($read === null || !function_exists($read) || ($type === IMAGETYPE_WEBP && self::isAnimatedWebp($path))) {
            return;
        }

        $large = max($width, $height) > self::MAX_EDGE;
        $rotation = $type === IMAGETYPE_JPEG ? self::rotation($path) : 0;
        if (!$large && $type === IMAGETYPE_PNG) {
            return;
        }

        $image = @$read($path);
        if ($image === false) {
            return;
        }

        if ($type !== IMAGETYPE_JPEG) {
            imagepalettetotruecolor($image);
            imagealphablending($image, false);
            imagesavealpha($image, true);
        }
        if ($large) {
            $scale = self::MAX_EDGE / max($width, $height);
            $resized = imagescale($image, max(1, (int) round($width * $scale)), max(1, (int) round($height * $scale)), IMG_BICUBIC);
            if ($resized === false) {
                return;
            }
            $image = $resized;
            imagealphablending($image, false);
            imagesavealpha($image, true);
        }
        if ($rotation !== 0) {
            $image = imagerotate($image, $rotation, 0) ?: $image;
        }

        $temporary = $path . '.tmp';
        $written = match ($type) {
            IMAGETYPE_JPEG => imagejpeg($image, $temporary, self::QUALITY),
            IMAGETYPE_PNG => imagepng($image, $temporary, 9),
            IMAGETYPE_WEBP => imagewebp($image, $temporary, self::QUALITY),
        };

        // Keep the original when recompressing gained nothing.
        $better = $written && ($large || $rotation !== 0 || filesize($temporary) < filesize($path) * 0.95);
        if (!$better || !rename($temporary, $path)) {
            @unlink($temporary);
        }
        clearstatcache(true, $path);
    }

    /** Recompressing drops the EXIF orientation flag, so apply it to the pixels. */
    private static function rotation(string $path): int
    {
        $exif = function_exists('exif_read_data') ? @exif_read_data($path) : false;

        return match ((int) ($exif['Orientation'] ?? 1)) {
            3 => 180,
            6 => -90,
            8 => 90,
            default => 0,
        };
    }

    private static function isAnimatedWebp(string $path): bool
    {
        return str_contains((string) file_get_contents($path, false, null, 0, 64), 'ANIM');
    }
}
