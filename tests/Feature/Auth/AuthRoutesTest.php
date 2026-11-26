<?php

use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

// The hidden path changes per server, so its URLs come from the server at
// runtime instead of being compiled into the public JS bundle.
test('the login page receives the hidden auth URLs from the server', function () {
    $prefix = '/'.config('vitrina.admin_path');

    $this->get(route('login'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('authRoutes.login', $prefix.'/login')
            ->where('authRoutes.loginStore', $prefix.'/login')
            ->where('authRoutes.logout', $prefix.'/logout')
            ->where('authRoutes.recoveryCreate', $prefix.'/recuperar')
            ->where('authRoutes.recoveryStore', $prefix.'/recuperar')
            ->where('authRoutes.recoveryEdit', $prefix.'/recuperar/codigo')
            ->where('authRoutes.recoveryUpdate', $prefix.'/recuperar/codigo')
            ->where('authRoutes.confirmStore', $prefix.'/user/confirm-password'));
});

test('signed in admins also receive the logout URL', function () {
    $this->actingAs(User::factory()->create())->get('/admin')
        ->assertInertia(fn (Assert $page) => $page->where('authRoutes.logout', '/'.config('vitrina.admin_path').'/logout'));
});
