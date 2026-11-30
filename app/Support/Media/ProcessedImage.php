<?php

namespace App\Support\Media;

/** The result of ImagePipeline::process(): every file a photo needs, still in memory. */
final readonly class ProcessedImage
{
    /**
     * @param  string  $original  re-encoded original (no EXIF), JPEG or PNG bytes
     * @param  array<int, string>  $variants  WebP bytes keyed by width, smallest first
     * @param  string|null  $lqip  tiny blurred preview as a data URI, null for transparent images
     */
    public function __construct(
        public string $original,
        public string $mime,
        public int $width,
        public int $height,
        public array $variants,
        public ?string $lqip,
    ) {}

    public function extension(): string
    {
        return $this->mime === 'image/png' ? 'png' : 'jpg';
    }
}
