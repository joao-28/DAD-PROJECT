<?php

use App\Models\BugReport;
use App\Models\Game;
use App\Models\User;
use App\Services\WalletService;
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

test('a player cannot ban or unban users', function () {
    $player = User::factory()->create();
    $target = User::factory()->create();

    $this->actingAs($player, 'sanctum')
        ->postJson("/api/users/{$target->id}/ban", ['reason' => 'Spam'])
        ->assertForbidden();

    $this->actingAs($player, 'sanctum')
        ->postJson("/api/users/{$target->id}/unban")
        ->assertForbidden();
});

test('an admin can ban and unban a player and their tokens are revoked', function () {
    $admin = User::factory()->admin()->create();
    $player = User::factory()->create();
    $player->wallet()->create(['balance' => 100]);
    $player->createToken('auth_token');

    $this->actingAs($admin, 'sanctum')
        ->postJson("/api/users/{$player->id}/ban", ['reason' => 'Multi-accounting'])
        ->assertOk()
        ->assertJsonPath('data.is_banned', true)
        ->assertJsonPath('data.ban_reason', 'Multi-accounting')
        ->assertJsonPath('data.wallet.balance', 100);

    expect($player->fresh()->banned_at)->not->toBeNull()
        ->and($player->tokens()->count())->toBe(0);

    $this->actingAs($admin, 'sanctum')
        ->postJson("/api/users/{$player->id}/unban")
        ->assertOk()
        ->assertJsonPath('data.is_banned', false)
        ->assertJsonPath('data.ban_reason', null);

    expect($player->fresh()->banned_at)->toBeNull();
});

test('an admin cannot ban their own account', function () {
    $admin = User::factory()->admin()->create();

    $this->actingAs($admin, 'sanctum')
        ->postJson("/api/users/{$admin->id}/ban", ['reason' => 'Test'])
        ->assertForbidden();

    expect($admin->fresh()->isBanned())->toBeFalse();
});

test('a banned account cannot log in or use its token', function () {
    $banned = User::factory()->banned('Cheating')->create([
        'email' => 'banned@example.com',
    ]);
    $token = $banned->createToken('auth_token')->plainTextToken;

    $this->withHeader('Authorization', "Bearer {$token}")
        ->getJson('/api/users/me')
        ->assertForbidden();

    $this->postJson('/api/login', [
        'email' => 'banned@example.com',
        'password' => 'password',
    ])->assertUnprocessable();

    expect($banned->tokens()->count())->toBe(0);
});

test('an admin can read platform statistics', function () {
    $admin = User::factory()->admin()->create();
    $player = User::factory()->create();
    User::factory()->banned()->create();

    $wallets = app(WalletService::class);
    $wallets->credit($player, 900, 'deposit', 'Deposit', ['eur' => 10]);
    $wallets->requestWithdrawal($player, 100, 'Withdrawal', ['eur' => 10, 'payout_eur' => 9]);

    Game::factory()->rated()->create([
        'white_player_id' => $player->id,
        'black_player_id' => $admin->id,
    ]);
    Game::factory()->create([
        'white_player_id' => $player->id,
        'black_player_id' => $admin->id,
    ]);
    BugReport::factory()->create(['user_id' => $player->id, 'status' => 'open']);
    BugReport::factory()->create(['user_id' => $player->id, 'status' => 'resolved']);

    $this->getJson('/api/admin/statistics')->assertUnauthorized();

    $this->actingAs($admin, 'sanctum')
        ->getJson('/api/admin/statistics')
        ->assertOk()
        ->assertJsonPath('data.users.total', 3)
        ->assertJsonPath('data.users.banned', 1)
        ->assertJsonPath('data.games.total', 2)
        ->assertJsonPath('data.games.ranked', 1)
        ->assertJsonPath('data.games.casual', 1)
        ->assertJsonPath('data.finance.deposits_coins', 900)
        ->assertJsonPath('data.finance.deposits_eur', 10)
        ->assertJsonPath('data.finance.pending_withdrawals', 1)
        ->assertJsonPath('data.finance.pending_withdrawals_coins', 100)
        ->assertJsonPath('data.finance.total_wallets_balance', 900)
        ->assertJsonPath('data.support.open_bug_reports', 1)
        ->assertJsonPath('data.support.total_bug_reports', 2);
});

test('an admin can browse and filter the global financial ledger', function () {
    $admin = User::factory()->admin()->create();
    $player = User::factory()->create(['name' => 'Ledger Player']);
    $other = User::factory()->create(['name' => 'Other Player']);

    $wallets = app(WalletService::class);
    $wallets->credit($player, 900, 'deposit', 'Deposit', ['eur' => 10]);
    $wallets->credit($other, 450, 'deposit', 'Deposit', ['eur' => 5]);
    $wallets->debit($player, 50, 'entry_fee', 'Ranked entry fee');

    $this->actingAs($player, 'sanctum')
        ->getJson('/api/admin/transactions')
        ->assertForbidden();

    $this->actingAs($admin, 'sanctum')
        ->getJson('/api/admin/transactions')
        ->assertOk()
        ->assertJsonPath('meta.total', 3)
        ->assertJsonPath('data.0.type', 'entry_fee');

    $this->actingAs($admin, 'sanctum')
        ->getJson('/api/admin/transactions?type=deposit&search=Ledger')
        ->assertOk()
        ->assertJsonPath('meta.total', 1)
        ->assertJsonPath('data.0.type', 'deposit')
        ->assertJsonPath('data.0.user.id', $player->id)
        ->assertJsonPath('data.0.amount', 900);
});
