<?php

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

test('a player cannot list or create users', function () {
    $player = User::factory()->create();

    $this->actingAs($player, 'sanctum')->getJson('/api/users')->assertForbidden();
    $this->actingAs($player, 'sanctum')->postJson('/api/users', [
        'name' => 'Hacker',
        'email' => 'hacker@example.com',
        'password' => 'password',
    ])->assertForbidden();
});

test('an admin can list, create and update users', function () {
    $admin = User::factory()->admin()->create();

    $this->actingAs($admin, 'sanctum')
        ->getJson('/api/users')
        ->assertOk()
        ->assertJsonCount(1, 'data');

    $this->actingAs($admin, 'sanctum')
        ->postJson('/api/users', [
            'name' => 'Second Admin',
            'email' => 'second.admin@example.com',
            'password' => 'password',
            'role' => 'admin',
        ])
        ->assertCreated()
        ->assertJsonPath('data.role', 'admin')
        ->assertJsonPath('data.wallet.balance', 0);

    $target = User::query()->where('email', 'second.admin@example.com')->firstOrFail();

    $this->actingAs($admin, 'sanctum')
        ->patchJson("/api/users/{$target->id}", ['name' => 'Renamed Admin'])
        ->assertOk()
        ->assertJsonPath('data.name', 'Renamed Admin');
});

test('an admin cannot delete their own account', function () {
    $admin = User::factory()->admin()->create();

    $this->actingAs($admin, 'sanctum')
        ->deleteJson("/api/users/{$admin->id}")
        ->assertForbidden();

    expect(User::query()->find($admin->id))->not->toBeNull();
});

test('an admin can delete another user', function () {
    $admin = User::factory()->admin()->create();
    $target = User::factory()->create();

    $this->actingAs($admin, 'sanctum')
        ->deleteJson("/api/users/{$target->id}")
        ->assertNoContent();

    expect(User::query()->find($target->id))->toBeNull();
});
