<?php

use App\Enums\SectionType;
use App\Models\Media;
use App\Models\Section;
use App\Models\Site;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    Storage::fake('public');
    [$this->site, $this->other] = Site::factory()->count(2)->create();
    $this->site->update(['path' => 'demo-fotos']);
    $this->owner = User::factory()->create();
    $this->owner->sites()->attach($this->site);

    $this->photo = Media::factory()->for($this->site)->create(['alt' => 'Pasillo']);
    $this->foreignPhoto = Media::factory()->for($this->other)->create();
    $this->hero = Section::factory()->for($this->site)->type(SectionType::Hero, ['title' => 'Hola'])->create(['position' => 1]);
    $this->about = Section::factory()->for($this->site)->type(SectionType::About, [
        'title' => 'Nosotros',
        'highlights' => [['icon' => 'leaf', 'text' => 'Natural']],
    ])->create(['position' => 2]);
});

function saveMediaField(Section $section, string $field, mixed $value, string $previous = '')
{
    return test()->actingAs(test()->owner)->patchJson(
        route('admin.editor.sections.update', [test()->site, $section->id]),
        ['field' => $field, 'value' => $value, 'previous' => $previous],
    );
}

test('the cover photo goes to the draft as a numeric id', function () {
    saveMediaField($this->hero, 'background_media_id', (string) $this->photo->id)->assertOk();

    expect($this->hero->fresh()->draft_content['background_media_id'])->toBe($this->photo->id)
        ->and($this->hero->fresh()->content)->not->toHaveKey('background_media_id');
});

test('a photo of another site cannot be used', function () {
    saveMediaField($this->hero, 'background_media_id', $this->foreignPhoto->id)
        ->assertUnprocessable()->assertJsonValidationErrors(['value' => 'Esa foto ya no está en la biblioteca.']);

    expect($this->hero->fresh()->draft_content)->toBeNull();
});

test('icons come only from the fixed set', function () {
    saveMediaField($this->about, 'highlights.0.icon', 'heart', 'leaf')->assertOk();
    expect($this->about->fresh()->draft_content['highlights'][0]['icon'])->toBe('heart');

    saveMediaField($this->about, 'highlights.0.icon', '<svg onload=alert(1)>', 'heart')
        ->assertUnprocessable()->assertJsonValidationErrors('value');
});

test('a text field cannot receive a photo id and a photo field cannot receive text', function () {
    saveMediaField($this->hero, 'background_media_id', 'hola')->assertUnprocessable();
    saveMediaField($this->about, 'highlights.0.text', ['x'])->assertUnprocessable();
});

test('the owner uploads a photo to her library', function () {
    $response = $this->actingAs($this->owner)->post(route('admin.editor.media.store', $this->site), [
        'photo' => UploadedFile::fake()->image('foto.jpg', 1200, 900),
        'alt' => 'Frutas frescas',
    ], ['Accept' => 'application/json'])->assertCreated();

    $media = Media::query()->withoutGlobalScopes()->findOrFail($response->json('media.id'));
    expect($media->site_id)->toBe($this->site->id)
        ->and($media->alt)->toBe('Frutas frescas')
        ->and($media->path_original)->toStartWith("sites/{$this->site->id}/media/");
    Storage::disk('public')->assertExists($media->path_original);
});

test('files that are not photos are rejected with a clear message', function () {
    $this->actingAs($this->owner)->post(route('admin.editor.media.store', $this->site), [
        'photo' => UploadedFile::fake()->create('virus.php', 10, 'text/plain'),
    ], ['Accept' => 'application/json'])
        ->assertUnprocessable()->assertJsonValidationErrors(['photo' => 'Usá una foto JPG, PNG o WebP.']);
});

test('the library lists only photos of her site', function () {
    $this->actingAs($this->owner)->getJson(route('admin.editor.media', $this->site))
        ->assertOk()
        ->assertJsonCount(1, 'media')
        ->assertJsonPath('media.0.id', $this->photo->id);
});

test('an admin cannot upload to or browse another site', function () {
    $this->actingAs($this->owner)->post(route('admin.editor.media.store', $this->other), [
        'photo' => UploadedFile::fake()->image('foto.jpg'),
    ], ['Accept' => 'application/json'])->assertForbidden();
    $this->actingAs($this->owner)->getJson(route('admin.editor.media', $this->other))->assertForbidden();
});

test('edit mode marks photos and icons, the public page does not', function () {
    $this->get('/demo-fotos')->assertDontSee('data-edit-media', false)->assertDontSee('data-edit-icon', false);

    $this->actingAs($this->owner)->get('/demo-fotos?edit=1')->assertOk()
        ->assertSee('data-edit-media="'.$this->hero->id.':background_media_id"', false)
        ->assertSee('data-edit-icon="'.$this->about->id.':highlights.0.icon"', false)
        ->assertSee('id="vx-icons"', false);
});
