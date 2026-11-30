<?php

use App\Enums\SectionType;
use App\Models\Section;
use App\Models\Site;
use App\Models\User;

beforeEach(function () {
    $this->site = Site::factory()->create(['path' => 'demo-movimiento']);
    Section::factory()->for($this->site)->type(SectionType::Hero, ['title' => 'Hola'])->create(['position' => 1]);
});

test('public page carries the motion gate, off until the script runs', function () {
    $html = $this->get('/demo-movimiento')->assertOk()
        ->assertSee("classList.add('motion')", false)
        ->assertSee('motion-ready', false)
        ->getContent();

    expect($html)->toContain('<html lang="es-HN">');
});

test('edit mode has no motion gate, so swapped sections never stay hidden', function () {
    $owner = User::factory()->create();
    $owner->sites()->attach($this->site);

    $this->actingAs($owner)->get('/demo-movimiento?edit=1')->assertOk()
        ->assertDontSee("classList.add('motion')", false);
});
