<?php

namespace App\Support;

use App\Models\Media;
use App\Models\Site;
use App\Support\Media\ImagePipeline;
use App\Support\Media\ProcessedImage;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

/**
 * Saves a photo for a site through the image pipeline: clean original, WebP variants
 * and LQIP under `sites/{id}/media/{hash}/`. The hash is of the file as it arrives, so the
 * same photo uploaded or imported twice is stored once. The uploaded file itself is never kept.
 */
final class MediaStore
{
    /** @param  array{0: float, 1: float}|null  $focal  x, y between 0 and 1; only used for new photos */
    public static function store(Site $site, UploadedFile $file, string $alt, ?array $focal = null): Media
    {
        return self::fromPath($site, (string) $file->getRealPath(), $alt, $focal);
    }

    /** @param  array{0: float, 1: float}|null  $focal */
    public static function fromPath(Site $site, string $path, string $alt, ?array $focal = null): Media
    {
        $folder = self::folder($site, $path);
        $existing = Media::query()->where('path_original', 'like', $folder.'/%')->first();

        if ($existing !== null) {
            // The same photo can be reused (logo, hero, gallery): keep the first description given.
            if ($existing->alt === '' && $alt !== '') {
                $existing->forceFill(['alt' => mb_substr($alt, 0, 200)])->save();
            }

            return $existing;
        }

        $image = ImagePipeline::process($path);
        $files = self::write($folder, $image);

        return Media::query()->create([
            'site_id' => $site->id,
            'disk' => 'public',
            'path_original' => $files['original'],
            'variants' => $files['variants'],
            'lqip' => $image->lqip,
            'width' => $image->width,
            'height' => $image->height,
            'mime' => $image->mime,
            'size_bytes' => strlen($image->original),
            'focal_x' => self::clamp($focal[0] ?? 0.5),
            'focal_y' => self::clamp($focal[1] ?? 0.5),
            'alt' => mb_substr($alt, 0, 200),
        ]);
    }

    /**
     * Rebuilds the files of a stored photo from its original (backfill). The original is
     * replaced by the clean one, so photos stored before the pipeline lose their EXIF too.
     */
    public static function rebuild(Media $media): void
    {
        $disk = Storage::disk($media->disk);
        $folder = dirname($media->path_original);
        $image = ImagePipeline::process($disk->path($media->path_original));
        $old = $media->path_original;
        $files = self::write($folder, $image, $media->disk);

        $media->forceFill([
            'path_original' => $files['original'],
            'variants' => $files['variants'],
            'lqip' => $image->lqip,
            'width' => $image->width,
            'height' => $image->height,
            'mime' => $image->mime,
            'size_bytes' => strlen($image->original),
        ])->save();

        if ($old !== $files['original']) {
            $disk->delete($old);
        }
    }

    /** Deletes the photo's row and its folder (original and variants). */
    public static function delete(Media $media): void
    {
        $folder = dirname($media->path_original);
        $media->delete();
        Storage::disk($media->disk)->deleteDirectory($folder);
    }

    private static function folder(Site $site, string $path): string
    {
        return "sites/{$site->id}/media/".substr((string) sha1_file($path), 0, 16);
    }

    /** @return array{original: string, variants: array<int, string>} */
    private static function write(string $folder, ProcessedImage $image, string $diskName = 'public'): array
    {
        $disk = Storage::disk($diskName);
        $original = "{$folder}/original.{$image->extension()}";
        $disk->put($original, $image->original);
        $variants = [];

        foreach ($image->variants as $width => $bytes) {
            $variants[$width] = "{$folder}/w{$width}.webp";
            $disk->put($variants[$width], $bytes);
        }

        return ['original' => $original, 'variants' => $variants];
    }

    private static function clamp(float $value): float
    {
        return round(max(0.0, min(1.0, $value)), 4);
    }
}
