<?php

use App\Models\User;

it('redirects guests to the admin login', function () {
    $this->get('/admin')->assertRedirect('/admin/login');
});

it('lets a signed-in user open the admin panel', function () {
    $this->actingAs(User::factory()->create())
        ->get('/admin')
        ->assertOk();
});

it('keeps deactivated users out of the admin panel', function () {
    $this->actingAs(User::factory()->inactive()->create())
        ->get('/admin')
        ->assertForbidden();
});
