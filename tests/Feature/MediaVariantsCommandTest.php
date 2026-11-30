<?php

use App\Models\Media;
use App\Models\Site;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    Storage::fake('public');
    $this->site = Site::factory()->create();
});

function legacyPhoto(Site $site, string $name = 'a'): Media
{
    $image = imagecreatetruecolor(1200, 800);
    imagefilledrectangle($image, 100, 100, 700, 500, (int) imagecolorallocate($image, 200, 80, 40));
    ob_start();
    imagepng($image);
    $folder = "sites/{$site->id}/media/{$name}000000000000000";
    Storage::disk('public')->put("{$folder}/original.png", (string) ob_get_clean());

    return Media::factory()->for($site)->create(['path_original' => "{$folder}/original.png", 'mime' => 'image/png', 'width' => 1200, 'height' => 800]);
}

test('old photos get a clean original, variants and a preview', function () {
    $media = legacyPhoto($this->site);

    $this->artisan('vitrina:media-variants')->expectsOutputToContain('Fotos procesadas: 1. Con problemas: 0.')->assertSuccessful();

    $media->refresh();
    $disk = Storage::disk('public');
    expect($media->path_original)->toEndWith('/original.jpg')
        ->and($media->mime)->toBe('image/jpeg')
        ->and(array_keys($media->variants))->toBe([480, 960])
        ->and($media->lqip)->not->toBeNull();
    $disk->assertExists($media->path_original);
    $disk->assertMissing(dirname($media->path_original).'/original.png');
    $disk->assertExists($media->variants[960]);
});

test('running it again skips photos that are done, unless forced', function () {
    legacyPhoto($this->site);

    $this->artisan('vitrina:media-variants')->assertSuccessful();
    $this->artisan('vitrina:media-variants')->expectsOutputToContain('Fotos procesadas: 0.')->assertSuccessful();
    $this->artisan('vitrina:media-variants --force')->expectsOutputToContain('Fotos procesadas: 1.')->assertSuccessful();
});

test('a missing file is reported and the rest still run', function () {
    Media::factory()->for($this->site)->create(['path_original' => 'sites/1/media/missing/original.jpg']);
    legacyPhoto($this->site, 'b');

    $this->artisan('vitrina:media-variants')->expectsOutputToContain('Fotos procesadas: 1. Con problemas: 1.')->assertFailed();
});
