<?php

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;

uses(RefreshDatabase::class);

test('a player can register and receives a wallet and a token', function () {
    $this->postJson('/api/register', [
        'name' => 'New Player',
        'email' => 'new.player@example.com',
        'password' => 'secret-password',
    ])
        ->assertCreated()
        ->assertJsonStructure([
            'token',
            'token_type',
            'user' => ['id', 'name', 'email', 'role', 'wallet' => ['balance']],
        ])
        ->assertJsonPath('user.role', 'player')
        ->assertJsonPath('user.wallet.balance', 0);

    $user = User::query()->where('email', 'new.player@example.com')->first();

    expect($user)->not->toBeNull()
        ->and($user->wallet)->not->toBeNull();
});

test('registration rejects a duplicate email', function () {
    User::factory()->create(['email' => 'taken@example.com']);

    $this->postJson('/api/register', [
        'name' => 'Another Player',
        'email' => 'taken@example.com',
        'password' => 'secret-password',
    ])->assertUnprocessable();
});

test('a player can read and update their own profile', function () {
    $user = User::factory()->create(['name' => 'Old Name']);
    $user->wallet()->create(['balance' => 250]);

    $this->actingAs($user, 'sanctum')
        ->getJson('/api/users/me')
        ->assertOk()
        ->assertJsonPath('data.name', 'Old Name')
        ->assertJsonPath('data.wallet.balance', 250);

    $this->actingAs($user, 'sanctum')
        ->patchJson('/api/users/me', ['name' => 'New Name'])
        ->assertOk()
        ->assertJsonPath('data.name', 'New Name');
});

test('a player can change their own password after confirming the current one', function () {
    $user = User::factory()->create(['password' => 'old-password-123']);

    $this->actingAs($user, 'sanctum')
        ->patchJson('/api/users/me', [
            'current_password' => 'old-password-123',
            'password' => 'new-password-123',
            'password_confirmation' => 'new-password-123',
        ])
        ->assertOk();

    $user->refresh();

    expect(Hash::check('new-password-123', $user->password))->toBeTrue()
        ->and(Hash::check('old-password-123', $user->password))->toBeFalse();
});

test('an admin can change their own password too', function () {
    $admin = User::factory()->create([
        'role' => 'admin',
        'password' => 'admin-password-123',
    ]);

    $this->actingAs($admin, 'sanctum')
        ->patchJson('/api/users/me', [
            'current_password' => 'admin-password-123',
            'password' => 'new-admin-password',
            'password_confirmation' => 'new-admin-password',
        ])
        ->assertOk();

    expect(Hash::check('new-admin-password', $admin->fresh()->password))->toBeTrue();
});

test('changing the password requires the correct current password and confirmation', function () {
    $user = User::factory()->create(['password' => 'old-password-123']);

    $this->actingAs($user, 'sanctum')
        ->patchJson('/api/users/me', [
            'current_password' => 'wrong-password',
            'password' => 'new-password-123',
            'password_confirmation' => 'new-password-123',
        ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('current_password');

    $this->actingAs($user, 'sanctum')
        ->patchJson('/api/users/me', [
            'current_password' => 'old-password-123',
            'password' => 'new-password-123',
            'password_confirmation' => 'different-password',
        ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('password');

    expect(Hash::check('old-password-123', $user->fresh()->password))->toBeTrue();
});

test('changing the password revokes other sessions but keeps the current token', function () {
    $user = User::factory()->create(['password' => 'old-password-123']);
    $current = $user->createToken('current')->plainTextToken;
    $user->createToken('other');

    $this->withToken($current)
        ->patchJson('/api/users/me', [
            'current_password' => 'old-password-123',
            'password' => 'new-password-123',
            'password_confirmation' => 'new-password-123',
        ])
        ->assertOk();

    expect($user->tokens()->count())->toBe(1)
        ->and($user->tokens()->first()->name)->toBe('current');
});

test('a player cannot read another profile through the admin endpoint', function () {
    $user = User::factory()->create();
    $other = User::factory()->create();

    $this->actingAs($user, 'sanctum')
        ->getJson("/api/users/{$other->id}")
        ->assertForbidden();
});
