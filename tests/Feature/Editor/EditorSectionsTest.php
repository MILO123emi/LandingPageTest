<?php

use App\Enums\SectionType;
use App\Models\Media;
use App\Models\Section;
use App\Models\Site;
use App\Models\User;
use Illuminate\Foundation\Testing\TestCase;

beforeEach(function () {
    [$this->site, $this->other] = Site::factory()->count(2)->create();
    $this->site->update(['path' => 'demo-secciones']);
    $this->owner = User::factory()->create();
    $this->owner->sites()->attach($this->site);

    $this->hero = Section::factory()->for($this->site)->type(SectionType::Hero, ['title' => 'Hola'])->create(['position' => 1]);
    $this->steps = Section::factory()->for($this->site)->type(SectionType::HowItWorks, [
        'title' => 'Cómo comprar',
        'steps' => [['title' => 'Uno'], ['title' => 'Dos'], ['title' => 'Tres']],
    ])->create(['position' => 2]);
    $this->about = Section::factory()->for($this->site)->type(SectionType::About, ['title' => 'Nosotros Texto'])->create(['position' => 3]);
    $this->footer = Section::factory()->for($this->site)->type(SectionType::Footer, ['tagline' => 'Pie'])->create(['position' => 4]);
    $this->foreign = Section::factory()->for($this->other)->type(SectionType::About, ['title' => 'Ajena'])->create();
});

function editor(): TestCase
{
    return test()->actingAs(test()->owner);
}

test('steps switch between numbers and icons, and the icons can be changed', function () {
    editor()->patchJson(route('admin.editor.sections.update', [$this->site, $this->steps->id]), ['field' => 'variant', 'value' => 'icons', 'previous' => 'numbers'])->assertOk();
    editor()->patchJson(route('admin.editor.sections.update', [$this->site, $this->steps->id]), ['field' => 'steps.1.icon', 'value' => 'heart'])->assertOk();

    expect($this->steps->fresh()->draft_content)->variant->toBe('icons')
        ->and($this->steps->fresh()->draft_content['steps'][1]['icon'])->toBe('heart');

    editor()->get('/demo-secciones?edit=1')->assertSee('steps steps-icons', false)->assertSee('data-edit-icon="'.$this->steps->id.':steps.1.icon"', false);
    auth()->logout();
    $this->get('/demo-secciones')->assertDontSee('steps-icons', false);
});

test('only the fixed variants are accepted', function () {
    editor()->patchJson(route('admin.editor.sections.update', [$this->site, $this->steps->id]), ['field' => 'variant', 'value' => 'carousel'])
        ->assertUnprocessable();
    editor()->patchJson(route('admin.editor.sections.update', [$this->site, $this->about->id]), ['field' => 'variant', 'value' => 'icons'])
        ->assertUnprocessable();
});

test('the cover and the gallery switch between their fixed layouts', function () {
    $photo = Media::factory()->for($this->site)->create();
    $gallery = Section::factory()->for($this->site)->type(SectionType::Gallery, [
        'title' => 'Fotos',
        'items' => array_fill(0, 3, ['caption' => '', 'media_id' => $photo->id]),
    ])->create(['position' => 5]);

    editor()->get('/demo-secciones?edit=1')
        ->assertSee('data-section-variant="full"', false)
        ->assertSee('data-section-variant="mosaic"', false);

    editor()->patchJson(route('admin.editor.sections.update', [$this->site, $this->hero->id]), ['field' => 'variant', 'value' => 'split', 'previous' => 'full'])->assertOk();
    editor()->patchJson(route('admin.editor.sections.update', [$this->site, $gallery->id]), ['field' => 'variant', 'value' => 'carousel', 'previous' => 'mosaic'])->assertOk();

    editor()->get('/demo-secciones?edit=1')->assertSee('hero hero-split', false)->assertSee('gallery gallery-carousel', false);
    auth()->logout();
    $this->get('/demo-secciones')->assertDontSee('hero-split', false)->assertDontSee('gallery-carousel', false);

    editor()->postJson(route('admin.editor.publish', $this->site))->assertOk();
    auth()->logout();
    $this->get('/demo-secciones')->assertSee('hero hero-split', false)->assertSee('gallery gallery-carousel', false);
});

test('the cover and the gallery accept only their own layouts', function () {
    $gallery = Section::factory()->for($this->site)->type(SectionType::Gallery, ['items' => []])->create(['position' => 5]);

    editor()->patchJson(route('admin.editor.sections.update', [$this->site, $this->hero->id]), ['field' => 'variant', 'value' => 'carousel'])
        ->assertUnprocessable();
    editor()->patchJson(route('admin.editor.sections.update', [$this->site, $gallery->id]), ['field' => 'variant', 'value' => 'split'])
        ->assertUnprocessable();
});

test('steps can grow to four and not past it', function () {
    editor()->postJson(route('admin.editor.sections.items.store', [$this->site, $this->steps->id]), ['list' => 'steps'])->assertOk();
    expect($this->steps->fresh()->draft_content['steps'][3])->toBe(['title' => 'Nuevo paso', 'body' => '', 'icon' => 'star']);

    editor()->postJson(route('admin.editor.sections.items.store', [$this->site, $this->steps->id]), ['list' => 'steps'])
        ->assertUnprocessable()->assertJson(['message' => 'Ya llegaste al máximo de esta lista.']);
});

test('an item is removed only if the list is as the editor saw it and above the minimum', function () {
    $remove = fn (int $index, int $count) => editor()->deleteJson(
        route('admin.editor.sections.items.destroy', [$this->site, $this->steps->id]),
        ['list' => 'steps', 'index' => $index, 'count' => $count],
    );

    $remove(0, 3)->assertStatus(409);
    editor()->postJson(route('admin.editor.sections.items.store', [$this->site, $this->steps->id]), ['list' => 'steps'])->assertOk();
    $remove(1, 3)->assertStatus(409);
    $remove(1, 4)->assertOk();

    expect(array_column($this->steps->fresh()->draft_content['steps'], 'title'))->toBe(['Uno', 'Tres', 'Nuevo paso']);
});

test('a gallery photo must belong to the site', function () {
    $gallery = Section::factory()->for($this->site)->type(SectionType::Gallery, ['items' => []])->create(['position' => 5]);
    $foreignPhoto = Media::factory()->for($this->other)->create();
    $photo = Media::factory()->for($this->site)->create();

    editor()->postJson(route('admin.editor.sections.items.store', [$this->site, $gallery->id]), ['list' => 'items'])
        ->assertUnprocessable()->assertJsonValidationErrors('media_id');
    editor()->postJson(route('admin.editor.sections.items.store', [$this->site, $gallery->id]), ['list' => 'items', 'media_id' => $foreignPhoto->id])
        ->assertUnprocessable();
    editor()->postJson(route('admin.editor.sections.items.store', [$this->site, $gallery->id]), ['list' => 'items', 'media_id' => $photo->id])
        ->assertOk();

    expect($gallery->fresh()->draft_content['items'])->toBe([['caption' => '', 'media_id' => $photo->id]]);
});

test('a hidden section stays for customers until published and shows dimmed in edit mode', function () {
    editor()->patchJson(route('admin.editor.sections.visibility', [$this->site, $this->about->id]), ['visible' => false])
        ->assertOk()->assertJson(['state' => ['changes' => ['Sobre la tienda']]]);

    editor()->get('/demo-secciones?edit=1')->assertSee('Nosotros Texto')->assertSee('data-section-hidden="1"', false);
    auth()->logout();
    $this->get('/demo-secciones')->assertSee('Nosotros Texto');

    editor()->postJson(route('admin.editor.publish', $this->site))->assertOk();
    auth()->logout();
    $this->get('/demo-secciones')->assertDontSee('Nosotros Texto');
});

test('the cover and the footer cannot be hidden', function () {
    editor()->patchJson(route('admin.editor.sections.visibility', [$this->site, $this->hero->id]), ['visible' => false])
        ->assertUnprocessable();
});

test('reordering keeps the cover first and the footer last, and reads as one change', function () {
    editor()->patchJson(route('admin.editor.sections.order', $this->site), ['ids' => [$this->about->id, $this->steps->id]])
        ->assertOk()->assertJson(['state' => ['count' => 1, 'changes' => ['Orden de las secciones']]]);

    editor()->get('/demo-secciones?edit=1')->assertSeeInOrder(['Hola', 'Nosotros Texto', 'Cómo comprar']);
    auth()->logout();
    $this->get('/demo-secciones')->assertSeeInOrder(['Hola', 'Cómo comprar', 'Nosotros Texto']);
});

test('reordering must list exactly the movable sections of the site', function (Closure $ids) {
    editor()->patchJson(route('admin.editor.sections.order', $this->site), ['ids' => $ids()])->assertStatus(409);
})->with([
    'missing one' => [fn () => [test()->about->id]],
    'with the cover' => [fn () => [test()->hero->id, test()->about->id, test()->steps->id]],
    'with another site' => [fn () => [test()->about->id, test()->steps->id, test()->foreign->id]],
]);

test('another admin cannot change sections, lists or order', function () {
    $stranger = User::factory()->create();
    $stranger->sites()->attach($this->other);
    $this->actingAs($stranger);

    $this->patchJson(route('admin.editor.sections.visibility', [$this->site, $this->about->id]), ['visible' => false])->assertForbidden();
    $this->postJson(route('admin.editor.sections.items.store', [$this->site, $this->steps->id]), ['list' => 'steps'])->assertForbidden();
    $this->patchJson(route('admin.editor.sections.order', $this->site), ['ids' => [$this->about->id, $this->steps->id]])->assertForbidden();
    $this->postJson(route('admin.editor.sections.items.store', [$this->other, $this->steps->id]), ['list' => 'steps'])->assertNotFound();

    expect($this->steps->fresh()->draft_content)->toBeNull()->and($this->about->fresh()->draft_is_visible)->toBeNull();
});

test('section data in edit mode is HTML-escaped', function () {
    editor()->get('/demo-secciones?edit=1')
        ->assertSee('data-section-variants="{&quot;label&quot;:&quot;Dise', false)
        ->assertSee('data-edit-add="Agregar paso"', false);
});
