<?php

use App\Enums\SectionType;
use App\Models\Section;
use App\Models\Site;
use App\Models\User;

beforeEach(function () {
    $this->site = Site::factory()->create(['path' => 'demo-editar', 'name' => 'Tienda Editable']);
    $this->other = Site::factory()->create(['path' => 'demo-ajena', 'name' => 'Tienda Ajena']);
    $this->owner = User::factory()->create();
    $this->owner->sites()->attach($this->site);

    $this->hero = Section::factory()->for($this->site)->type(SectionType::Hero, ['title' => 'Título publicado'])
        ->create(['position' => 1, 'draft_content' => ['title' => 'Título en borrador']]);
});

test('a guest asking for edit mode gets the published page with no editor at all', function () {
    $this->get('/demo-editar?edit=1')->assertOk()
        ->assertSee('Título publicado')
        ->assertDontSee('Título en borrador')
        ->assertDontSee('data-edit', false)
        ->assertDontSee('vx-config', false)
        ->assertDontSee('class="vxb"', false);
});

test('an admin of another site cannot open edit mode', function () {
    $stranger = User::factory()->create();
    $stranger->sites()->attach($this->other);

    $this->actingAs($stranger)->get('/demo-editar?edit=1')->assertOk()
        ->assertSee('Título publicado')
        ->assertDontSee('Título en borrador')
        ->assertDontSee('data-edit', false);
});

test('the owner edits the draft, with editable fields and no caching', function () {
    $response = $this->actingAs($this->owner)->get('/demo-editar?edit=1')->assertOk()
        ->assertSee('Título en borrador')
        ->assertDontSee('Título publicado')
        ->assertSee('data-edit="'.$this->hero->id.':title"', false)
        ->assertSee('data-edit-max="60"', false)
        ->assertSee('vx-config', false)
        ->assertDontSee('class="vxb"', false);

    expect($response->headers->get('Cache-Control'))->toContain('no-store');
});

test('a section hidden in the draft still shows for customers, dimmed for the owner', function () {
    Section::factory()->for($this->site)->type(SectionType::About, ['title' => 'Sobre nosotros'])
        ->create(['position' => 2, 'draft_is_visible' => false]);

    $this->get('/demo-editar')->assertSee('Sobre nosotros');
    // In edit mode it stays, dimmed, so the owner can show it again.
    $this->actingAs($this->owner)->get('/demo-editar?edit=1')
        ->assertSee('Sobre nosotros')->assertSee('data-section-hidden="1"', false);
});

test('the owner sees the floating bar with her sites only', function () {
    $this->actingAs($this->owner)->get('/demo-editar')->assertOk()
        ->assertSee('class="vxb"', false)
        ->assertSee('/demo-editar?edit=1', false)
        ->assertSee('Título publicado')
        ->assertDontSee('Tienda Ajena');
});

test('the bar on a site she does not manage has no edit link', function () {
    $this->actingAs($this->owner)->get('/demo-ajena')->assertOk()
        ->assertSee('class="vxb"', false)
        ->assertDontSee('/demo-ajena?edit=1', false);
});

test('logging out from a public page returns to that page', function () {
    $this->actingAs($this->owner)
        ->post(route('logout'), ['return_to' => '/demo-editar'])
        ->assertRedirect('/demo-editar');

    $this->assertGuest();
});

test('logging out never redirects to another host', function (string $target) {
    $this->actingAs($this->owner)
        ->post(route('logout'), ['return_to' => $target])
        ->assertRedirect(route('home'));
})->with(['https://evil.example/', '//evil.example', '/\\evil.example']);
