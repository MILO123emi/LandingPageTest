<?php

use App\Actions\Sites\PublishSite;
use App\Enums\SectionType;
use App\Models\Section;
use App\Models\Site;
use App\Models\User;
use App\Support\Theme\Color;
use Illuminate\Testing\TestResponse;

beforeEach(function () {
    [$this->site, $this->other] = Site::factory()->count(2)->create();
    $this->site->update([
        'path' => 'demo-diseno',
        'theme' => ['palette' => 'original', 'colors' => ['primary' => '#123456'], 'font' => 'original', 'font_original' => 'warm', 'gradient' => 'suave'],
    ]);
    $this->owner = User::factory()->create();
    $this->owner->sites()->attach($this->site);
    Section::factory()->for($this->site)->type(SectionType::Hero, ['title' => 'Hola'])->create(['position' => 1]);
});

function designer(array $body): TestResponse
{
    return test()->actingAs(test()->owner)->patchJson(route('admin.editor.theme', test()->site), $body);
}

test('a palette goes to the draft and comes back as tokens', function () {
    designer(['palette' => 'ocean'])
        ->assertOk()
        ->assertJsonPath('tokens.--primary', '#0B5C8C')
        ->assertJsonPath('choice.palette', 'ocean')
        ->assertJsonPath('state.changes', ['Diseño']);

    expect($this->site->fresh())
        ->draft_theme->palette->toBe('ocean')
        ->theme->palette->toBe('original');
});

test('customers keep the published theme until it is published', function () {
    designer(['palette' => 'ocean', 'font' => 'classic', 'hero_light' => 'dark'])->assertOk();

    $this->get('/demo-diseno')->assertSee('--primary: #123456', false)->assertDontSee('#0B5C8C', false);
    $this->actingAs($this->owner)->get('/demo-diseno?edit=1')
        ->assertSee('--primary: #0B5C8C', false)
        ->assertSee('--hero-filter: brightness(.7)', false)
        ->assertSee('DM Serif Display', false);
});

test('going back to the published choices clears the draft', function () {
    designer(['palette' => 'ocean'])->assertOk();
    designer(['palette' => 'original'])->assertOk()->assertJsonPath('state.count', 0);

    expect($this->site->fresh()->draft_theme)->toBeNull();
});

test('a readable colour picked by hand builds a whole readable palette', function () {
    designer(['palette' => 'manual', 'manual' => '#7a1f5c'])
        ->assertOk()
        ->assertJsonPath('tokens.--primary', '#7A1F5C')
        ->assertJsonPath('tokens.--on-primary', '#FFFFFF')
        ->assertJsonPath('choice.manual', '#7A1F5C');

    designer(['palette' => 'citrus'])->assertOk()->assertJsonPath('choice.manual', null);
    expect($this->site->fresh()->draft_theme)->not->toHaveKey('manual');
});

test('a colour that makes the text hard to read is refused', function () {
    designer(['palette' => 'manual', 'manual' => '#F5D90A'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['manual' => 'difícil de leer']);

    expect($this->site->fresh()->draft_theme)->toBeNull();
});

test('only names from the closed lists are accepted', function (array $body) {
    designer($body)->assertUnprocessable();
})->with([
    'unknown palette' => [['palette' => 'neon']],
    'free css colour' => [['palette' => 'manual', 'manual' => 'red; background:url(x)']],
    'manual without the manual palette' => [['palette' => 'ocean', 'manual' => '#7A1F5C']],
    'font outside the panel' => [['font' => 'bold']],
    'unknown gradient' => [['gradient' => 'linear-gradient(red, blue)']],
    'unknown light' => [['hero_light' => 'blinding']],
    'nothing' => [[]],
]);

test('only the owners of the site can change its design', function () {
    $this->patchJson(route('admin.editor.theme', $this->site), ['palette' => 'ocean'])->assertNotFound();
    $this->actingAs($this->owner)->patchJson(route('admin.editor.theme', $this->other), ['palette' => 'ocean'])->assertForbidden();

    expect($this->other->fresh()->draft_theme)->toBeNull();
});

test('the editor config lists the panel options and the current choice', function () {
    designer(['gradient' => 'noche'])->assertOk();

    $this->actingAs($this->owner)->get('/demo-diseno?edit=1')
        ->assertSee('"theme":', false)
        ->assertSee('"Original de la tienda"', false)
        ->assertSee('"gradient":"noche"', false);
});

test('publishing and discarding carry the design', function () {
    designer(['palette' => 'sand'])->assertOk();
    $this->actingAs($this->owner)->postJson(route('admin.editor.publish', $this->site))->assertOk();
    expect($this->site->fresh())->theme->palette->toBe('sand')->draft_theme->toBeNull();

    designer(['palette' => 'ocean'])->assertOk();
    $this->actingAs($this->owner)->postJson(route('admin.editor.discard', $this->site))->assertOk();
    expect($this->site->fresh())->theme->palette->toBe('sand')->draft_theme->toBeNull();
});

// ---- Paleta propia -------------------------------------------------------------

function customPalette(array $overrides = []): array
{
    return ['name' => 'Oro y rojo', 'primary' => '#D70512', 'accent' => '#FFD400', 'accent_2' => '#1E3F94', ...$overrides];
}

test('a custom palette is saved, selected and painted', function () {
    designer(['palette' => 'custom', 'custom' => customPalette()])
        ->assertOk()
        ->assertJsonPath('tokens.--primary', '#D70512')
        ->assertJsonPath('tokens.--accent', '#FFD400')
        ->assertJsonPath('tokens.--accent-2', '#1E3F94')
        ->assertJsonPath('choice.palette', 'custom')
        ->assertJsonPath('choice.custom.name', 'Oro y rojo');

    expect($this->site->fresh()->draft_theme['custom'])->toBe(customPalette());

    $this->actingAs($this->owner)->get('/demo-diseno?edit=1')->assertSee('"key":"custom","label":"Oro y rojo"', false);
});

test('a dark accent is lightened until the slogan reads', function () {
    $response = designer(['palette' => 'custom', 'custom' => customPalette(['accent' => '#D4AF37'])])->assertOk();

    $accent = $response->json('tokens.--accent');
    expect($accent)->not->toBe('#D4AF37')
        ->and(Color::contrast('#D70512', $accent))->toBeGreaterThanOrEqual(3.0)
        ->and(Color::contrast($response->json('tokens.--ink'), $accent))->toBeGreaterThanOrEqual(4.5)
        ->and(Color::contrast($response->json('tokens.--accent-2'), $accent))->toBeGreaterThanOrEqual(4.5)
        ->and($response->json('choice.custom.accent'))->toBe($accent);
});

test('the custom palette stays saved when another palette is chosen', function () {
    designer(['palette' => 'custom', 'custom' => customPalette()])->assertOk();
    designer(['palette' => 'ocean'])->assertOk()->assertJsonPath('choice.custom.name', 'Oro y rojo');

    expect($this->site->fresh()->draft_theme['custom']['name'])->toBe('Oro y rojo');

    designer(['palette' => 'custom'])->assertOk()->assertJsonPath('tokens.--primary', '#D70512');
});

test('the custom palette is published with the rest of the design', function () {
    designer(['palette' => 'custom', 'custom' => customPalette()])->assertOk();
    PublishSite::handle($this->site->fresh(), $this->owner);

    expect($this->site->fresh()->theme['custom']['name'])->toBe('Oro y rojo');
    $this->get('/demo-diseno')->assertSee('--primary: #D70512', false);
});

test('choosing the custom palette without one saved fails', function () {
    designer(['palette' => 'custom'])->assertUnprocessable()->assertJsonValidationErrors(['palette']);
});

test('a custom main colour that makes the text hard to read is refused', function () {
    designer(['palette' => 'custom', 'custom' => customPalette(['primary' => '#F5D90A'])])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['custom.primary' => 'difícil de leer']);
});

test('the palette name is kept as plain text', function () {
    designer(['palette' => 'custom', 'custom' => customPalette(['name' => '<b>Mía</b>'])])->assertOk();

    $this->actingAs($this->owner)->get('/demo-diseno?edit=1')->assertDontSee('"label":"<b>', false);
});

test('a custom palette only takes plain colours and a short name', function (array $custom) {
    designer(['palette' => 'custom', 'custom' => customPalette($custom)])->assertUnprocessable();
})->with([
    'long name' => [['name' => str_repeat('a', 25)]],
    'empty name' => [['name' => '']],
    'css word' => [['accent' => 'red']],
    'css injection' => [['accent_2' => '#000; background:url(x)']],
]);
