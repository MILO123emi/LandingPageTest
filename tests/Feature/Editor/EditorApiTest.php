<?php

use App\Enums\SectionType;
use App\Models\Section;
use App\Models\Site;
use App\Models\User;

beforeEach(function () {
    [$this->site, $this->other] = Site::factory()->count(2)->create();
    $this->site->update(['path' => 'demo-api']);
    $this->owner = User::factory()->create();
    $this->owner->sites()->attach($this->site);

    $this->hero = Section::factory()->for($this->site)
        ->type(SectionType::Hero, ['title' => 'Bienvenidos', 'cta_label' => 'Ver productos'])->create(['position' => 1]);
    $this->steps = Section::factory()->for($this->site)->type(SectionType::HowItWorks, [
        'title' => 'Cómo comprar',
        'steps' => [['title' => 'Elegí', 'body' => 'Mirá'], ['title' => 'Escribí', 'body' => 'Por WhatsApp']],
    ])->create(['position' => 2]);
    $this->foreign = Section::factory()->for($this->other)->type(SectionType::Hero, ['title' => 'Ajena'])->create();
});

function saveField(Section $section, string $field, mixed $value, string $previous = '', ?Site $site = null)
{
    return test()->actingAs(test()->owner)->patchJson(
        route('admin.editor.sections.update', [$site ?? test()->site, $section->id]),
        ['field' => $field, 'value' => $value, 'previous' => $previous],
    );
}

test('a text goes to the draft and customers keep seeing the published one', function () {
    saveField($this->hero, 'title', 'Ofertas de la semana', 'Bienvenidos')
        ->assertOk()
        ->assertJson(['value' => 'Ofertas de la semana', 'state' => ['count' => 1, 'changes' => ['Portada']]]);

    $hero = $this->hero->fresh();
    expect($hero->draft_content['title'])->toBe('Ofertas de la semana')
        ->and($hero->content['title'])->toBe('Bienvenidos');

    auth()->logout();
    $this->get('/demo-api')->assertSee('Bienvenidos')->assertDontSee('Ofertas de la semana');
});

test('a list item text is saved at its index', function () {
    saveField($this->steps, 'steps.1.title', 'Pedí', 'Escribí')->assertOk();

    expect($this->steps->fresh()->draft_content['steps'][1])->toBe(['title' => 'Pedí', 'body' => 'Por WhatsApp']);
});

test('fields outside the schema or items that do not exist are rejected', function (string $field) {
    saveField($this->steps, $field, 'Hola')->assertUnprocessable()->assertJsonValidationErrors('field');

    expect($this->steps->fresh()->draft_content)->toBeNull();
})->with(['steps.5.title', 'steps.0.price', 'background_media_id', 'subtitle', 'steps..title', '../title']);

test('the per-type limits and required fields are enforced', function () {
    saveField($this->hero, 'title', str_repeat('a', 61), 'Bienvenidos')
        ->assertUnprocessable()->assertJsonValidationErrors(['value' => 'Usá 60 letras como máximo.']);
    saveField($this->hero, 'title', '   ', 'Bienvenidos')
        ->assertUnprocessable()->assertJsonValidationErrors(['value' => 'Este texto no puede quedar vacío.']);
    saveField($this->hero, 'eyebrow', '')->assertOk();
});

test('texts are stored plain: one line, no control characters, and escaped on screen', function () {
    saveField($this->hero, 'title', "<b>Hola</b>\n\u{0007}mundo\u{202E}", 'Bienvenidos')->assertOk();

    expect($this->hero->fresh()->draft_content['title'])->toBe('<b>Hola</b> mundo');

    $this->actingAs($this->owner)->get('/demo-api?edit=1')
        ->assertSee('&lt;b&gt;Hola&lt;/b&gt; mundo', false)
        ->assertDontSee('<b>Hola</b>', false);
});

test('a change made in another tab is not overwritten', function () {
    saveField($this->hero, 'title', 'Primera pestaña', 'Bienvenidos')->assertOk();

    saveField($this->hero, 'title', 'Segunda pestaña', 'Bienvenidos')
        ->assertStatus(409)
        ->assertJson(['message' => 'Esto se cambió en otra pestaña. Recargá para ver lo último.']);

    expect($this->hero->fresh()->draft_content['title'])->toBe('Primera pestaña');
});

test('typing the published text back leaves nothing to publish', function () {
    saveField($this->hero, 'title', 'Otro', 'Bienvenidos')->assertOk();
    saveField($this->hero, 'title', 'Bienvenidos', 'Otro')->assertOk()->assertJson(['state' => ['count' => 0]]);

    expect($this->hero->fresh()->draft_content)->toBeNull();
});

test('an admin cannot touch the editor of another site', function () {
    $this->actingAs($this->owner);

    $this->patchJson(route('admin.editor.sections.update', [$this->other, $this->foreign->id]), ['field' => 'title', 'value' => 'X'])->assertForbidden();
    $this->postJson(route('admin.editor.publish', $this->other))->assertForbidden();
    $this->postJson(route('admin.editor.discard', $this->other))->assertForbidden();
    $this->getJson(route('admin.editor.state', $this->other))->assertForbidden();

    expect($this->foreign->fresh()->draft_content)->toBeNull();
});

test('a section of another site cannot be reached through her own site', function () {
    saveField($this->foreign, 'title', 'X', 'Ajena')->assertNotFound();

    expect($this->foreign->fresh()->draft_content)->toBeNull();
});

test('guests get a 404 from the editor endpoints', function () {
    $this->patchJson(route('admin.editor.sections.update', [$this->site, $this->hero->id]), ['field' => 'title', 'value' => 'X'])->assertNotFound();
});

test('publishing makes the draft public and clears it', function () {
    saveField($this->hero, 'title', 'Nueva portada', 'Bienvenidos')->assertOk();

    $this->postJson(route('admin.editor.publish', $this->site))->assertOk()->assertJson(['state' => ['count' => 0]]);

    expect($this->hero->fresh())->content->title->toBe('Nueva portada')->draft_content->toBeNull();

    auth()->logout();
    $this->get('/demo-api')->assertSee('Nueva portada');
});

test('discarding drops every unpublished change, settings and theme included', function () {
    saveField($this->hero, 'title', 'Borrador', 'Bienvenidos')->assertOk();
    $this->site->update(['draft_settings' => ['whatsapp' => '50499999999'], 'draft_theme' => ['mode' => 'manual']]);

    $this->getJson(route('admin.editor.state', $this->site))
        ->assertJson(['state' => ['count' => 3, 'changes' => ['Portada', 'Datos de contacto y ajustes', 'Diseño']]]);

    $this->postJson(route('admin.editor.discard', $this->site))->assertOk()->assertJson(['state' => ['count' => 0]]);

    expect($this->hero->fresh()->draft_content)->toBeNull()
        ->and($this->site->fresh())->draft_settings->toBeNull()->draft_theme->toBeNull()
        ->and($this->hero->fresh()->content['title'])->toBe('Bienvenidos');
});
