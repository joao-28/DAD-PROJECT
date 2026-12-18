<?php

use App\Models\PlatformSetting;
use App\Models\User;
use App\Models\WalletTransaction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;

uses(RefreshDatabase::class);

test('a deposit credits the balance minus the platform fee', function () {
    Http::fake([
        '*/api/payments' => Http::response(['id' => 'pay_123'], 201),
    ]);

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
        ->assertJsonPath('transaction.gateway', 'VISA')
        ->assertJsonPath('transaction.external_id', 'pay_123');

    Http::assertSent(function ($request) {
        return str_ends_with($request->url(), '/api/payments')
            && $request['type'] === 'VISA'
            && $request['reference'] === '4111111111111111'
            && $request['value'] === 10;
    });

    expect($user->wallet->fresh()->balance)->toBe(900)
        ->and(WalletTransaction::query()->where('type', 'deposit')->count())->toBe(1);
});

test('a deposit is rejected when the gateway refuses the reference', function () {
    Http::fake([
        '*/api/payments' => Http::response(['message' => 'Invalid reference'], 422),
    ]);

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
    Http::fake([
        '*/api/payments' => Http::response(['message' => 'Value over the limit'], 422),
    ]);

    $user = User::factory()->create();
    $user->wallet()->create(['balance' => 0]);

    $this->actingAs($user, 'sanctum')
        ->postJson('/api/wallet/deposit', [
            'type' => 'MBWAY',
            'reference' => '912345678',
            'value' => 10,
        ])
        ->assertUnprocessable();

    Http::assertSent(fn ($request) => str_ends_with($request->url(), '/api/payments'));

    expect($user->wallet->fresh()->balance)->toBe(0);
});

test('a deposit fails cleanly when the gateway is unreachable', function () {
    Http::fake([
        '*/api/payments' => Http::response(null, 503),
    ]);

    $user = User::factory()->create();
    $user->wallet()->create(['balance' => 0]);

    $this->actingAs($user, 'sanctum')
        ->postJson('/api/wallet/deposit', [
            'type' => 'VISA',
            'reference' => '4111111111111111',
            'value' => 10,
        ])
        ->assertUnprocessable();

    expect($user->wallet->fresh()->balance)->toBe(0)
        ->and(WalletTransaction::query()->count())->toBe(0);
});

test('a withdrawal request stays pending until an admin approves it', function () {
    Http::fake([
        '*/api/withdraws' => Http::response(['id' => 'wd_123'], 201),
    ]);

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

    Http::assertNothingSent();

    $transaction = WalletTransaction::query()->where('type', 'withdraw')->firstOrFail();
    $admin = User::factory()->admin()->create();

    $this->actingAs($admin, 'sanctum')
        ->postJson("/api/admin/withdrawals/{$transaction->id}/approve")
        ->assertOk()
        ->assertJsonPath('transaction.status', 'completed')
        ->assertJsonPath('transaction.external_id', 'wd_123');

    Http::assertSent(function ($request) {
        return str_ends_with($request->url(), '/api/withdraws')
            && $request['type'] === 'VISA'
            && $request['reference'] === '4111111111111111'
            && $request['value'] === 9;
    });

    expect($user->wallet->fresh()->balance)->toBe(0);
});

test('a withdrawal stays pending when the gateway rejects it on approval', function () {
    Http::fake([
        '*/api/withdraws' => Http::response(['message' => 'Insufficient funds'], 422),
    ]);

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
        ->postJson("/api/admin/withdrawals/{$transaction->id}/approve")
        ->assertUnprocessable();

    expect($transaction->fresh()->status)->toBe('pending')
        ->and($user->wallet->fresh()->balance)->toBe(1000);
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
