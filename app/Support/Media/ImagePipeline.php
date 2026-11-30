<?php

namespace App\Support\Media;

use GdImage;
use RuntimeException;

/**
 * Turns an uploaded photo into what the page serves (PLAN §8): the original re-encoded
 * without EXIF (GPS included) and capped at 2400 px, WebP variants under 400 KB and a
 * tiny LQIP. Uses GD only, one image at a time, freeing each copy as soon as it is done.
 */
final class ImagePipeline
{
    public const MAX_SIDE = 2400;

    public const WIDTHS = [480, 960, 1440, 1920];

    public const MAX_VARIANT_BYTES = 400 * 1024;

    private const QUALITIES = [78, 70, 62, 55, 48];

    private const LQIP_WIDTH = 24;

    private const MIMES = ['image/jpeg', 'image/png', 'image/webp'];

    /**
     * 25 MP (6000 x 4000) needs ~100 MB of pixels in GD. System libgd allocates outside PHP's
     * memory_limit, so this cap is what protects the 1 GB server; bigger photos are refused.
     */
    public const MAX_PIXELS = 25_000_000;

    public static function process(string $path): ProcessedImage
    {
        $info = @getimagesize($path);

        if ($info === false || ! in_array($info['mime'], self::MIMES, true)) {
            throw new RuntimeException('La foto no es una imagen JPG, PNG o WebP.');
        }

        if ($info[0] * $info[1] > self::MAX_PIXELS) {
            throw new RuntimeException('La foto tiene demasiados píxeles. Probá con una más pequeña o tomala de nuevo.');
        }

        // Shrink before rotating, so only one full-size copy is ever in memory.
        $image = self::fit(self::load($path, $info['mime']), self::MAX_SIDE);
        $image = self::orient($image, $path, $info['mime']);

        $alpha = $info['mime'] !== 'image/jpeg' && self::hasAlpha($image);
        $width = imagesx($image);
        $height = imagesy($image);

        $original = $alpha
            ? self::encode(fn () => imagepng($image, null, 6))
            : self::encode(fn () => imagejpeg($image, null, 85));

        $variants = [];
        $widths = array_values(array_filter(self::WIDTHS, fn (int $w): bool => $w <= $width)) ?: [$width];

        foreach ($widths as $target) {
            $copy = self::resize($image, $target);
            $bytes = self::webp($copy);
            unset($copy);

            // Too heavy even at the lowest quality: the browser takes the next smaller width.
            if ($bytes !== null) {
                $variants[$target] = $bytes;
            }
        }

        if ($variants === []) {
            $variants[$widths[0]] = self::encode(fn () => imagewebp(self::resize($image, $widths[0]), null, 48));
        }

        $lqip = null;

        if (! $alpha) {
            $tiny = self::resize($image, self::LQIP_WIDTH);
            $lqip = 'data:image/webp;base64,'.base64_encode(self::encode(fn () => imagewebp($tiny, null, 40)));
            unset($tiny);
        }

        unset($image);

        return new ProcessedImage($original, $alpha ? 'image/png' : 'image/jpeg', $width, $height, $variants, $lqip);
    }

    private static function load(string $path, string $mime): GdImage
    {
        $image = match ($mime) {
            'image/jpeg' => @imagecreatefromjpeg($path),
            'image/png' => @imagecreatefrompng($path),
            default => @imagecreatefromwebp($path),
        };

        if (! $image instanceof GdImage) {
            throw new RuntimeException('No se pudo leer la foto. Probá con otra.');
        }

        if (! imageistruecolor($image)) {
            imagepalettetotruecolor($image);
        }

        imagealphablending($image, false);
        imagesavealpha($image, true);

        return $image;
    }

    /** Applies the camera's EXIF orientation, so a phone photo is not shown sideways. */
    private static function orient(GdImage $image, string $path, string $mime): GdImage
    {
        if ($mime !== 'image/jpeg' || ! function_exists('exif_read_data')) {
            return $image;
        }

        $exif = @exif_read_data($path);
        $orientation = is_array($exif) ? (int) ($exif['Orientation'] ?? 1) : 1;

        if (in_array($orientation, [2, 4, 5, 7], true)) {
            imageflip($image, IMG_FLIP_HORIZONTAL);
        }

        $angle = match ($orientation) {
            3, 4 => 180,
            5, 6 => 270,
            7, 8 => 90,
            default => 0,
        };

        if ($angle === 0) {
            return $image;
        }

        $rotated = imagerotate($image, $angle, 0);

        return $rotated instanceof GdImage ? $rotated : $image;
    }

    /** Scales down so the longest side is at most $max; never scales up. */
    private static function fit(GdImage $image, int $max): GdImage
    {
        $width = imagesx($image);
        $height = imagesy($image);

        if (max($width, $height) <= $max) {
            return $image;
        }

        $targetWidth = $width >= $height ? $max : (int) round($width * $max / $height);

        return self::resize($image, $targetWidth);
    }

    private static function resize(GdImage $image, int $width): GdImage
    {
        $width = max(1, $width);
        $sourceWidth = imagesx($image);
        $sourceHeight = imagesy($image);
        $height = max(1, (int) round($sourceHeight * $width / $sourceWidth));

        $copy = imagecreatetruecolor($width, $height);

        if (! $copy instanceof GdImage) {
            throw new RuntimeException('No hay memoria para procesar la foto.');
        }

        imagealphablending($copy, false);
        imagesavealpha($copy, true);
        imagefill($copy, 0, 0, (int) imagecolorallocatealpha($copy, 0, 0, 0, 127));
        imagecopyresampled($copy, $image, 0, 0, 0, 0, $width, $height, $sourceWidth, $sourceHeight);

        return $copy;
    }

    /** True when any pixel of a 64 px sample is not fully opaque. */
    private static function hasAlpha(GdImage $image): bool
    {
        $sample = self::resize($image, min(64, imagesx($image)));

        for ($x = 0, $w = imagesx($sample); $x < $w; $x++) {
            for ($y = 0, $h = imagesy($sample); $y < $h; $y++) {
                if (((imagecolorat($sample, $x, $y) >> 24) & 0x7F) > 0) {
                    return true;
                }
            }
        }

        return false;
    }

    /** WebP at the first quality that keeps the file under the size cap, or null if none does. */
    private static function webp(GdImage $image): ?string
    {
        foreach (self::QUALITIES as $quality) {
            $bytes = self::encode(fn () => imagewebp($image, null, $quality));

            if (strlen($bytes) <= self::MAX_VARIANT_BYTES) {
                return $bytes;
            }
        }

        return null;
    }

    /** @param  callable(): bool  $write */
    private static function encode(callable $write): string
    {
        ob_start();
        $ok = $write();
        $bytes = (string) ob_get_clean();

        if (! $ok || $bytes === '') {
            throw new RuntimeException('No se pudo guardar la foto. Probá con otra.');
        }

        return $bytes;
    }
}
