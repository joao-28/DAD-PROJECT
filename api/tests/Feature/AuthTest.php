<?php

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

test('login returns a token and the authenticated user', function () {
    $user = User::factory()->create(['email' => 'player@example.com']);

    $this->postJson('/api/login', [
        'email' => 'player@example.com',
        'password' => 'password',
    ])
        ->assertOk()
        ->assertJsonStructure([
            'token',
            'token_type',
            'user' => ['id', 'name', 'email'],
        ])
        ->assertJsonPath('user.id', $user->id);
});

test('login rejects invalid credentials', function () {
    User::factory()->create(['email' => 'player@example.com']);

    $this->postJson('/api/login', [
        'email' => 'player@example.com',
        'password' => 'wrong-password',
    ])->assertUnprocessable();
});

test('the authenticated user endpoint requires a token', function () {
    $this->getJson('/api/users/me')->assertUnauthorized();
});

test('the authenticated user endpoint returns the current user', function () {
    $user = User::factory()->create();

    $this->actingAs($user, 'sanctum')
        ->getJson('/api/users/me')
        ->assertOk()
        ->assertJsonPath('data.id', $user->id);
});
