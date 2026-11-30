<?php

use App\Support\Media\ImagePipeline;

function pipelineImage(int $width, int $height, string $type = 'jpeg', bool $transparent = false): string
{
    $image = imagecreatetruecolor($width, $height);
    imagealphablending($image, false);
    imagesavealpha($image, true);
    mt_srand(7);

    for ($i = 0; $i < 400; $i++) {
        $x = mt_rand(0, $width - 1);
        $y = mt_rand(0, $height - 1);
        $color = imagecolorallocatealpha($image, mt_rand(0, 255), mt_rand(0, 255), mt_rand(0, 255), $transparent ? mt_rand(0, 127) : 0);
        imagefilledrectangle($image, $x, $y, min($width - 1, $x + mt_rand(5, 300)), min($height - 1, $y + mt_rand(5, 300)), (int) $color);
    }

    $path = tempnam(sys_get_temp_dir(), 'pipe');
    $type === 'png' ? imagepng($image, $path) : imagejpeg($image, $path, 92);

    return (string) $path;
}

/** Inserts an EXIF block (orientation + a GPS-like maker string) right after the JPEG SOI marker. */
function withExif(string $path, int $orientation): string
{
    // TIFF header, one IFD with two entries (orientation, camera make), then the make string at offset 38.
    $tiff = 'II*'."\0".pack('V', 8)
        .pack('v', 2)
        .pack('vvVvv', 0x0112, 3, 1, $orientation, 0)
        .pack('vvVV', 0x010F, 2, 4, 38)
        .pack('V', 0)
        .'GPS'."\0";
    $segment = 'Exif'."\0\0".$tiff;
    $jpeg = (string) file_get_contents($path);
    file_put_contents($path, "\xFF\xD8\xFF\xE1".pack('n', strlen($segment) + 2).$segment.substr($jpeg, 2));

    return $path;
}

function decoded(string $bytes): array
{
    $info = getimagesizefromstring($bytes);
    expect($info)->not->toBeFalse();

    return $info;
}

it('removes EXIF and applies the camera orientation', function () {
    $path = withExif(pipelineImage(600, 300), 6);
    expect(exif_read_data($path)['Orientation'] ?? null)->toBe(6);

    $result = ImagePipeline::process($path);

    expect($result->mime)->toBe('image/jpeg')
        ->and($result->width)->toBe(300)
        ->and($result->height)->toBe(600)
        ->and($result->original)->not->toContain('Exif')
        ->and($result->original)->not->toContain('GPS');
});

it('caps the original at 2400 px and makes WebP variants under 400 KB', function () {
    $result = ImagePipeline::process(pipelineImage(3200, 2000));

    expect($result->width)->toBe(2400)
        ->and($result->height)->toBe(1500)
        ->and(array_keys($result->variants))->toBe([480, 960, 1440, 1920]);

    foreach ($result->variants as $width => $bytes) {
        $info = decoded($bytes);
        expect($info['mime'])->toBe('image/webp')
            ->and($info[0])->toBe($width)
            ->and(strlen($bytes))->toBeLessThanOrEqual(ImagePipeline::MAX_VARIANT_BYTES);
    }

    expect($result->lqip)->toStartWith('data:image/webp;base64,')
        ->and(strlen((string) $result->lqip))->toBeLessThan(1400);
});

it('never makes variants wider than the photo', function () {
    expect(array_keys(ImagePipeline::process(pipelineImage(1000, 700))->variants))->toBe([480, 960])
        ->and(array_keys(ImagePipeline::process(pipelineImage(300, 300))->variants))->toBe([300]);
});

it('keeps transparency as PNG without a blurred preview', function () {
    $result = ImagePipeline::process(pipelineImage(500, 500, 'png', transparent: true));

    expect($result->mime)->toBe('image/png')
        ->and($result->extension())->toBe('png')
        ->and($result->lqip)->toBeNull()
        ->and(decoded($result->variants[480])['mime'])->toBe('image/webp');
});

it('turns an opaque PNG into a JPEG', function () {
    $result = ImagePipeline::process(pipelineImage(500, 400, 'png'));

    expect($result->mime)->toBe('image/jpeg')
        ->and($result->lqip)->not->toBeNull();
});

it('rejects files that are not photos', function () {
    $path = (string) tempnam(sys_get_temp_dir(), 'pipe');
    file_put_contents($path, '<?php echo 1;');

    ImagePipeline::process($path);
})->throws(RuntimeException::class, 'La foto no es una imagen JPG, PNG o WebP.');

it('refuses photos with more pixels than the server can hold', function () {
    $path = (string) tempnam(sys_get_temp_dir(), 'pipe');
    // A valid PNG header claiming 6000 x 5000 is enough: the size check runs before decoding.
    file_put_contents($path, "\x89PNG\r\n\x1a\n".pack('N', 13).'IHDR'.pack('NN', 6000, 5000)."\x08\x02\x00\x00\x00".pack('N', 0));

    ImagePipeline::process($path);
})->throws(RuntimeException::class, 'demasiados píxeles');

it('drops a width that stays over 400 KB even at the lowest quality', function () {
    $image = imagecreatetruecolor(1920, 1100);
    mt_srand(11);

    for ($x = 0; $x < 1920; $x++) {
        for ($y = 0; $y < 1100; $y++) {
            imagesetpixel($image, $x, $y, mt_rand(0, 0xFFFFFF));
        }
    }

    $path = (string) tempnam(sys_get_temp_dir(), 'pipe');
    imagejpeg($image, $path, 95);
    $result = ImagePipeline::process($path);

    expect($result->variants)->not->toHaveKey(1920)
        ->and($result->variants)->toHaveKey(480);

    foreach ($result->variants as $bytes) {
        expect(strlen($bytes))->toBeLessThanOrEqual(ImagePipeline::MAX_VARIANT_BYTES);
    }
});
