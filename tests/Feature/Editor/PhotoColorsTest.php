<?php

use App\Enums\SectionType;
use App\Models\Media;
use App\Models\Section;
use App\Models\Site;
use App\Models\User;
use App\Support\Theme\Color;
use App\Support\Theme\DesignOptions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

function greenPalette(): array
{
    return [
        'Vibrant' => ['hex' => '#2E8B3A', 'population' => 900],
        'Muted' => ['hex' => '#6E8F6A', 'population' => 400],
        'DarkVibrant' => ['hex' => '#14501E', 'population' => 300],
        'DarkMuted' => ['hex' => '#2F3B2C', 'population' => 200],
        'LightVibrant' => ['hex' => '#F2A23A', 'population' => 150],
        'LightMuted' => ['hex' => '#D8DCCB', 'population' => 500],
    ];
}

beforeEach(function () {
    Storage::fake('public');
    [$this->site, $this->other] = Site::factory()->count(2)->create();
    $this->site->update(['path' => 'demo-colores', 'theme' => ['palette' => 'ocean']]);
    $this->owner = User::factory()->create();
    $this->owner->sites()->attach($this->site);

    $this->photo = Media::factory()->for($this->site)->create(['palette' => greenPalette()]);
    $this->bare = Media::factory()->for($this->site)->create(['palette' => null]);
    $this->foreign = Media::factory()->for($this->other)->create();
    $this->hero = Section::factory()->for($this->site)
        ->type(SectionType::Hero, ['title' => 'Hola', 'background_media_id' => $this->photo->id])
        ->create(['position' => 1]);
});

test('"De tus fotos" builds a readable palette from the cover photo', function () {
    $response = $this->actingAs($this->owner)
        ->patchJson(route('admin.editor.theme', $this->site), ['palette' => 'auto'])
        ->assertOk()
        ->assertJsonPath('choice.palette', 'auto')
        ->assertJsonPath('tokens.--on-primary', '#FFFFFF');

    $draft = $this->site->fresh()->draft_theme;
    expect($draft['palette'])->toBe('auto')
        ->and($draft['auto']['primary'])->toBe($response->json('tokens.--primary'))
        // Green photo: the main colour stays green.
        ->and(Color::toOklch($draft['auto']['primary'])[2])->toBeBetween(120, 160);
});

test('"De tus fotos" is refused while the cover photo has no colours', function () {
    $this->hero->update(['content' => ['title' => 'Hola', 'background_media_id' => $this->bare->id]]);

    $this->actingAs($this->owner)
        ->patchJson(route('admin.editor.theme', $this->site), ['palette' => 'auto'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['palette' => 'colores de la foto']);

    expect($this->site->fresh()->draft_theme)->toBeNull();
});

test('the panel offers "De tus fotos" first, with the cover photo', function () {
    $this->actingAs($this->owner)->get('/demo-colores?edit=1')
        ->assertOk()
        ->assertSee('De tus fotos');

    $options = DesignOptions::for($this->site);
    expect($options['palettes'][0]['key'])->toBe('auto')
        ->and($options['palettes'][0]['swatch'])->toHaveCount(4)
        ->and($options['cover'])->toMatchArray(['id' => $this->photo->id, 'has_colors' => true]);
});

test('colours of a library photo are stored cleaned', function () {
    $this->actingAs($this->owner)
        ->putJson(route('admin.editor.media.colors', [$this->site, $this->bare->id]), ['palette' => [
            'Vibrant' => ['hex' => '#aa3311', 'population' => 50],
        ]])
        ->assertOk();

    expect($this->bare->fresh()->palette)->toBe(['Vibrant' => ['hex' => '#AA3311', 'population' => 50]]);
});

test('colours with unknown names or bad values are refused', function (array $palette) {
    $this->actingAs($this->owner)
        ->putJson(route('admin.editor.media.colors', [$this->site, $this->bare->id]), ['palette' => $palette])
        ->assertUnprocessable();

    expect($this->bare->fresh()->palette)->toBeNull();
})->with([
    'unknown swatch' => [['Evil' => ['hex' => '#000000', 'population' => 1]]],
    'css instead of hex' => [['Vibrant' => ['hex' => 'red;}', 'population' => 1]]],
    'negative population' => [['Vibrant' => ['hex' => '#000000', 'population' => -4]]],
    'extra key' => [['Vibrant' => ['hex' => '#000000', 'population' => 1, 'x' => 1]]],
]);

test('another shop\'s photo cannot get colours', function () {
    $this->actingAs($this->owner)
        ->putJson(route('admin.editor.media.colors', [$this->site, $this->foreign->id]), ['palette' => greenPalette()])
        ->assertNotFound();

    expect($this->foreign->fresh()->palette)->toBeNull();
});

test('guests and other owners cannot store colours', function () {
    $this->putJson(route('admin.editor.media.colors', [$this->site, $this->bare->id]), ['palette' => greenPalette()])
        ->assertNotFound();

    $this->actingAs(User::factory()->create())
        ->putJson(route('admin.editor.media.colors', [$this->site, $this->bare->id]), ['palette' => greenPalette()])
        ->assertForbidden();
});

test('an uploaded photo keeps the colours the browser measured', function () {
    $this->actingAs($this->owner)
        ->post(route('admin.editor.media.store', $this->site), [
            'photo' => UploadedFile::fake()->image('tienda.jpg', 800, 600),
            'palette' => json_encode(greenPalette()),
        ], ['Accept' => 'application/json'])
        ->assertCreated();

    expect(Media::query()->withoutGlobalScopes()->latest('id')->first()->palette['Vibrant']['hex'])->toBe('#2E8B3A');
});

test('with "De tus fotos" chosen, a new cover photo brings its colours', function () {
    $this->actingAs($this->owner)->patchJson(route('admin.editor.theme', $this->site), ['palette' => 'auto'])->assertOk();
    $before = $this->site->fresh()->draft_theme['auto']['primary'];

    $red = Media::factory()->for($this->site)->create(['palette' => [
        'Vibrant' => ['hex' => '#C0262D', 'population' => 900],
        'LightMuted' => ['hex' => '#E8D6D0', 'population' => 300],
    ]]);

    $this->actingAs($this->owner)
        ->patchJson(route('admin.editor.sections.update', [$this->site, $this->hero->id]), [
            'field' => 'background_media_id', 'value' => (string) $red->id, 'previous' => (string) $this->photo->id,
        ])
        ->assertOk()
        ->assertJsonPath('design.cover.id', $red->id)
        ->assertJsonPath('design.choice.palette', 'auto');

    $after = $this->site->fresh()->draft_theme['auto']['primary'];
    expect($after)->not->toBe($before);
});

test('with another palette chosen, a new cover photo leaves the colours alone', function () {
    $this->actingAs($this->owner)
        ->patchJson(route('admin.editor.sections.update', [$this->site, $this->hero->id]), [
            'field' => 'background_media_id', 'value' => (string) $this->bare->id, 'previous' => (string) $this->photo->id,
        ])
        ->assertOk()
        ->assertJsonPath('design.tokens', null)
        ->assertJsonPath('design.cover.has_colors', false);

    expect($this->site->fresh()->draft_theme)->toBeNull();
});

test('customers see the photo colours only after publishing', function () {
    $this->actingAs($this->owner)->patchJson(route('admin.editor.theme', $this->site), ['palette' => 'auto'])->assertOk();
    $primary = $this->site->fresh()->draft_theme['auto']['primary'];

    auth()->logout();
    $this->get('/demo-colores')->assertDontSee("--primary: {$primary}", false);

    $this->actingAs($this->owner)->postJson(route('admin.editor.publish', $this->site))->assertOk();
    auth()->logout();
    $this->get('/demo-colores')->assertSee("--primary: {$primary}", false);
});
