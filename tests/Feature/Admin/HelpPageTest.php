<?php

use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

test('a signed in admin sees the guide', function () {
    $this->actingAs(User::factory()->create())
        ->get(route('admin.help'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('admin/Help'));
});

test('guests get a 404, like the rest of the panel', function () {
    $this->get(route('admin.help'))->assertNotFound();
});

test('an admin with a temporary password changes it first', function () {
    $user = User::factory()->create();
    $user->forceFill(['must_change_password' => true])->save();

    $this->actingAs($user)
        ->get(route('admin.help'))
        ->assertRedirect();
});

test('every screenshot the guide shows exists', function () {
    $page = file_get_contents(resource_path('js/pages/admin/Help.vue'));
    preg_match_all("#src: '(/guide/[a-z-]+\.webp)'#", $page, $matches);

    expect($matches[1])->not->toBeEmpty();

    foreach ($matches[1] as $src) {
        expect(public_path($src))->toBeFile();
    }
});
