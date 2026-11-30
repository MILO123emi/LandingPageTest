<?php

namespace App\Support\Media;

use App\Models\Media;
use GdImage;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

/**
 * Copies of a stored photo in the formats link previews and browser icons accept (WhatsApp
 * does not show WebP reliably). Made on first request and kept in the photo's own folder,
 * so deleting the photo deletes them too.
 */
final class ShareImage
{
    private const WIDTH = 1200;

    private const HEIGHT = 630;

    private const ICON = 180;

    private const ICON_PADDING = 8;

    /** Path of a 1200×630 JPEG, cropped around the focal point. */
    public static function preview(Media $media): string
    {
        return self::remember($media, 'compartir.jpg', function (GdImage $source) use ($media): string {
            [$width, $height] = [imagesx($source), imagesy($source)];
            $scale = max(self::WIDTH / $width, self::HEIGHT / $height);
            $cropWidth = min($width, (int) round(self::WIDTH / $scale));
            $cropHeight = min($height, (int) round(self::HEIGHT / $scale));
            $x = max(0, min($width - $cropWidth, (int) round($media->focal_x * $width - $cropWidth / 2)));
            $y = max(0, min($height - $cropHeight, (int) round($media->focal_y * $height - $cropHeight / 2)));
            $canvas = self::canvas(self::WIDTH, self::HEIGHT);
            imagecopyresampled($canvas, $source, 0, 0, $x, $y, self::WIDTH, self::HEIGHT, $cropWidth, $cropHeight);

            return self::encode(fn () => imagejpeg($canvas, null, 82));
        });
    }

    /** Path of a square PNG with the whole logo on white. */
    public static function icon(Media $media): string
    {
        return self::remember($media, 'icono.png', function (GdImage $source): string {
            [$width, $height] = [imagesx($source), imagesy($source)];
            $scale = (self::ICON - 2 * self::ICON_PADDING) / max($width, $height);
            $newWidth = max(1, (int) round($width * $scale));
            $newHeight = max(1, (int) round($height * $scale));
            $canvas = self::canvas(self::ICON, self::ICON);
            imagecopyresampled(
                $canvas, $source,
                intdiv(self::ICON - $newWidth, 2), intdiv(self::ICON - $newHeight, 2), 0, 0,
                $newWidth, $newHeight, $width, $height,
            );

            return self::encode(fn () => imagepng($canvas, null, 6));
        });
    }

    /** @param callable(GdImage): string $make */
    private static function remember(Media $media, string $name, callable $make): string
    {
        $disk = Storage::disk($media->disk);
        $path = dirname($media->path_original).'/'.$name;

        if (! $disk->exists($path)) {
            $source = imagecreatefromstring((string) $disk->get($media->path_original));

            if ($source === false) {
                throw new RuntimeException("No se pudo leer la foto {$media->id}.");
            }

            $disk->put($path, $make($source));
        }

        return $path;
    }

    /**
     * @param  int<1, max>  $width
     * @param  int<1, max>  $height
     */
    private static function canvas(int $width, int $height): GdImage
    {
        $canvas = imagecreatetruecolor($width, $height) ?: throw new RuntimeException('GD no pudo crear la imagen.');
        imagefill($canvas, 0, 0, (int) imagecolorallocate($canvas, 255, 255, 255));

        return $canvas;
    }

    /** @param callable(): bool $write */
    private static function encode(callable $write): string
    {
        ob_start();
        $ok = $write();
        $bytes = (string) ob_get_clean();

        return $ok ? $bytes : throw new RuntimeException('GD no pudo guardar la imagen.');
    }
}
