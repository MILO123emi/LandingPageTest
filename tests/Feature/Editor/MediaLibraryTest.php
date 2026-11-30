<?php

use App\Enums\SectionType;
use App\Models\Category;
use App\Models\Media;
use App\Models\Product;
use App\Models\Section;
use App\Models\Site;
use App\Models\SiteRevision;
use App\Models\User;
use App\Support\Media\MediaUsage;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    Storage::fake('public');
    [$this->site, $this->other] = Site::factory()->count(2)->create();
    $this->owner = User::factory()->create();
    $this->owner->sites()->attach($this->site);
});

function uploadPhoto(array $extra = [], ?UploadedFile $file = null)
{
    return test()->actingAs(test()->owner)->post(route('admin.editor.media.store', test()->site), [
        'photo' => $file ?? UploadedFile::fake()->image('foto.jpg', 1600, 1000),
        'alt' => 'Frutas',
    ] + $extra, ['Accept' => 'application/json']);
}

function storedPhoto(Site $site): Media
{
    $folder = "sites/{$site->id}/media/".substr(sha1((string) random_int(1, PHP_INT_MAX)), 0, 16);
    Storage::disk('public')->put("{$folder}/original.jpg", 'x');
    Storage::disk('public')->put("{$folder}/w480.webp", 'x');

    return Media::factory()->for($site)->create(['path_original' => "{$folder}/original.jpg", 'variants' => [480 => "{$folder}/w480.webp"]]);
}

test('an upload is stored as a clean original with WebP variants, preview and focal point', function () {
    $response = uploadPhoto(['focal_x' => '0.25', 'focal_y' => '0.8'])->assertCreated();

    $media = Media::query()->withoutGlobalScopes()->findOrFail($response->json('media.id'));
    $disk = Storage::disk('public');

    expect($media->mime)->toBe('image/jpeg')
        ->and($media->path_original)->toEndWith('/original.jpg')
        ->and(array_keys($media->variants))->toBe([480, 960, 1440])
        ->and($media->lqip)->toStartWith('data:image/webp;base64,')
        ->and($media->focal_x)->toBe(0.25)
        ->and($media->focal_y)->toBe(0.8)
        ->and($response->json('media.thumb'))->toEndWith('/w480.webp');

    $disk->assertExists($media->path_original);
    foreach ($media->variants as $path) {
        $disk->assertExists($path);
    }
});

test('the same photo uploaded twice is stored once', function () {
    $file = UploadedFile::fake()->image('foto.jpg', 800, 600);
    $first = uploadPhoto([], $file)->json('media.id');
    $second = uploadPhoto(['focal_x' => 0.1, 'focal_y' => 0.1], $file)->json('media.id');

    expect($second)->toBe($first)
        ->and(Media::query()->withoutGlobalScopes()->count())->toBe(1)
        ->and(Media::query()->withoutGlobalScopes()->find($first)->focal_x)->toBe(0.5);
});

test('a focal point outside the photo is rejected', function () {
    uploadPhoto(['focal_x' => 1.5, 'focal_y' => 0.5])->assertUnprocessable()->assertJsonValidationErrors('focal_x');
    uploadPhoto(['focal_x' => 0.5])->assertUnprocessable()->assertJsonValidationErrors('focal_y');
});

test('an unused photo is deleted with its files', function () {
    $photo = storedPhoto($this->site);

    $this->actingAs($this->owner)->deleteJson(route('admin.editor.media.destroy', [$this->site, $photo->id]))
        ->assertOk()->assertJson(['deleted' => $photo->id]);

    expect(Media::query()->withoutGlobalScopes()->find($photo->id))->toBeNull();
    Storage::disk('public')->assertMissing(dirname($photo->path_original).'/w480.webp');
});

test('a photo in use anywhere cannot be deleted', function (string $place) {
    $photo = storedPhoto($this->site);
    $id = $photo->id;

    match ($place) {
        'live cover' => Section::factory()->for($this->site)->type(SectionType::Hero, ['title' => 'Hola', 'background_media_id' => $id])->create(),
        'draft cover' => Section::factory()->for($this->site)->type(SectionType::Hero, ['title' => 'Hola'])->create(['draft_content' => ['title' => 'Hola', 'background_media_id' => (string) $id]]),
        'product' => Product::factory()->for(Category::factory()->for($this->site))->create(['site_id' => $this->site->id, 'media_id' => $id]),
        'product draft' => Product::factory()->for(Category::factory()->for($this->site))->create(['site_id' => $this->site->id, 'draft' => ['media_id' => $id]]),
        'category' => Category::factory()->for($this->site)->create(['media_id' => $id]),
        'settings' => $this->site->update(['draft_settings' => ['logo_media_id' => $id]]),
        'history' => SiteRevision::query()->create(['site_id' => $this->site->id, 'snapshot' => ['settings' => null, 'theme' => null, 'sections' => [['id' => 1, 'type' => 'gallery', 'position' => 1, 'is_visible' => true, 'content' => ['items' => [['media_id' => $id]]]]]]]),
    };

    expect(MediaUsage::isUsed($this->site->fresh(), $id))->toBeTrue();

    $this->actingAs($this->owner)->deleteJson(route('admin.editor.media.destroy', [$this->site, $id]))
        ->assertUnprocessable()->assertJsonPath('message', 'Esta foto se usa en la página o en una versión guardada. Cambiala allí antes de borrarla.');

    expect(Media::query()->withoutGlobalScopes()->find($id))->not->toBeNull();
    Storage::disk('public')->assertExists($photo->path_original);
})->with(['live cover', 'draft cover', 'product', 'product draft', 'category', 'settings', 'history']);

test('the library marks which photos are in use', function () {
    $used = storedPhoto($this->site);
    $free = storedPhoto($this->site);
    $this->site->update(['settings' => ['logo_media_id' => $used->id]]);

    $media = collect($this->actingAs($this->owner)->getJson(route('admin.editor.media', $this->site))->assertOk()->json('media'))->keyBy('id');

    expect($media[$used->id]['used'])->toBeTrue()
        ->and($media[$free->id]['used'])->toBeFalse()
        ->and($media[$free->id]['thumb'])->toEndWith('/w480.webp');
});

test('a photo of another site cannot be deleted and strangers cannot delete', function () {
    $foreign = storedPhoto($this->other);
    $mine = storedPhoto($this->site);

    $this->actingAs($this->owner)->deleteJson(route('admin.editor.media.destroy', [$this->site, $foreign->id]))->assertNotFound();
    $this->actingAs(User::factory()->create())->deleteJson(route('admin.editor.media.destroy', [$this->site, $mine->id]))->assertForbidden();

    expect(Media::query()->withoutGlobalScopes()->count())->toBe(2);
});
