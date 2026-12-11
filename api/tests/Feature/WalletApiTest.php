<?php

use App\Models\PlatformSetting;
use App\Models\User;
use App\Models\WalletTransaction;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

test('a deposit credits the balance minus the platform fee', function () {
    $user = User::factory()->create();
    $user->wallet()->create(['balance' => 0]);

    $this->actingAs($user, 'sanctum')
        ->postJson('/api/wallet/deposit', [
            'type' => 'VISA',
            'reference' => '4111111111111111',
            'value' => 10,
        ])
        ->assertCreated()
        ->assertJsonPath('wallet.balance', 900)
        ->assertJsonPath('transaction.type', 'deposit')
        ->assertJsonPath('transaction.status', 'completed')
        ->assertJsonPath('transaction.gateway', 'VISA');

    expect($user->wallet->fresh()->balance)->toBe(900)
        ->and(WalletTransaction::query()->where('type', 'deposit')->count())->toBe(1);
});

test('a deposit is rejected when the gateway refuses the reference', function () {
    $user = User::factory()->create();
    $user->wallet()->create(['balance' => 0]);

    $this->actingAs($user, 'sanctum')
        ->postJson('/api/wallet/deposit', [
            'type' => 'VISA',
            'reference' => '4011111111111111',
            'value' => 10,
        ])
        ->assertUnprocessable();

    expect($user->wallet->fresh()->balance)->toBe(0)
        ->and(WalletTransaction::query()->count())->toBe(0);
});

test('the gateway method limits are enforced', function () {
    $user = User::factory()->create();
    $user->wallet()->create(['balance' => 0]);

    $this->actingAs($user, 'sanctum')
        ->postJson('/api/wallet/deposit', [
            'type' => 'MBWAY',
            'reference' => '912345678',
            'value' => 10,
        ])
        ->assertUnprocessable();

    expect($user->wallet->fresh()->balance)->toBe(0);
});

test('a withdrawal request stays pending until an admin approves it', function () {
    $user = User::factory()->create();
    $user->wallet()->create(['balance' => 1000]);

    $this->actingAs($user, 'sanctum')
        ->postJson('/api/wallet/withdraw', [
            'type' => 'VISA',
            'reference' => '4111111111111111',
            'value' => 10,
        ])
        ->assertCreated()
        ->assertJsonPath('wallet.balance', 1000)
        ->assertJsonPath('payout_eur', 9)
        ->assertJsonPath('transaction.type', 'withdraw')
        ->assertJsonPath('transaction.status', 'pending');

    expect($user->wallet->fresh()->balance)->toBe(1000);

    $transaction = WalletTransaction::query()->where('type', 'withdraw')->firstOrFail();
    $admin = User::factory()->admin()->create();

    $this->actingAs($admin, 'sanctum')
        ->postJson("/api/admin/withdrawals/{$transaction->id}/approve")
        ->assertOk()
        ->assertJsonPath('transaction.status', 'completed');

    expect($user->wallet->fresh()->balance)->toBe(0);
});

test('an admin can reject a pending withdrawal without moving coins', function () {
    $user = User::factory()->create();
    $user->wallet()->create(['balance' => 1000]);

    $this->actingAs($user, 'sanctum')
        ->postJson('/api/wallet/withdraw', [
            'type' => 'VISA',
            'reference' => '4111111111111111',
            'value' => 10,
        ])
        ->assertCreated();

    $transaction = WalletTransaction::query()->where('type', 'withdraw')->firstOrFail();
    $admin = User::factory()->admin()->create();

    $this->actingAs($admin, 'sanctum')
        ->postJson("/api/admin/withdrawals/{$transaction->id}/reject", [
            'reason' => 'Dados incompletos',
        ])
        ->assertOk()
        ->assertJsonPath('transaction.status', 'rejected');

    expect($user->wallet->fresh()->balance)->toBe(1000);
});

test('a pending withdrawal reserves the available balance', function () {
    $user = User::factory()->create();
    $user->wallet()->create(['balance' => 1000]);

    $this->actingAs($user, 'sanctum')
        ->postJson('/api/wallet/withdraw', [
            'type' => 'VISA',
            'reference' => '4111111111111111',
            'value' => 10,
        ])
        ->assertCreated();

    $this->actingAs($user, 'sanctum')
        ->postJson('/api/wallet/withdraw', [
            'type' => 'VISA',
            'reference' => '4111111111111111',
            'value' => 10,
        ])
        ->assertUnprocessable();

    expect($user->wallet->fresh()->balance)->toBe(1000);
});

test('only administrators can review withdrawals', function () {
    $user = User::factory()->create();
    $user->wallet()->create(['balance' => 1000]);

    $this->actingAs($user, 'sanctum')
        ->getJson('/api/admin/withdrawals')
        ->assertForbidden();
});

test('a withdrawal is rejected without enough balance', function () {
    $user = User::factory()->create();
    $user->wallet()->create(['balance' => 50]);

    $this->actingAs($user, 'sanctum')
        ->postJson('/api/wallet/withdraw', [
            'type' => 'VISA',
            'reference' => '4111111111111111',
            'value' => 10,
        ])
        ->assertUnprocessable();

    expect($user->wallet->fresh()->balance)->toBe(50);
});

test('a withdrawal below the configured minimum is rejected', function () {
    PlatformSetting::current()->update(['min_withdraw_coins' => 500]);

    $user = User::factory()->create();
    $user->wallet()->create(['balance' => 1000]);

    $this->actingAs($user, 'sanctum')
        ->postJson('/api/wallet/withdraw', [
            'type' => 'VISA',
            'reference' => '4111111111111111',
            'value' => 1,
        ])
        ->assertUnprocessable();

    expect($user->wallet->fresh()->balance)->toBe(1000);
});

test('a player can list their own transactions', function () {
    $user = User::factory()->create();
    $user->wallet()->create(['balance' => 900]);

    $user->wallet->transactions()->create([
        'user_id' => $user->id,
        'type' => 'deposit',
        'direction' => 'credit',
        'amount' => 900,
        'balance_after' => 900,
        'status' => 'completed',
    ]);

    $this->actingAs($user, 'sanctum')
        ->getJson('/api/wallet/transactions')
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.amount', 900);
});
