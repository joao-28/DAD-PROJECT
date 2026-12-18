<?php

use App\Models\BugReport;
use App\Models\Game;
use App\Models\RatingHistory;
use App\Models\ShopItem;
use App\Models\ShopPurchase;
use App\Models\User;
use App\Models\WalletTransaction;
use Database\Seeders\ShopSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

test('the shop lists active pre-generated items and marks free items as owned', function () {
    $free = ShopItem::factory()->free()->create(['key' => 'free-theme']);
    $paid = ShopItem::factory()->create(['key' => 'paid-theme', 'price' => 150]);
    ShopItem::factory()->inactive()->create();

    $this->getJson('/api/shop')
        ->assertOk()
        ->assertJsonCount(2, 'data')
        ->assertJsonFragment(['key' => 'free-theme', 'owned' => true])
        ->assertJsonFragment(['key' => 'paid-theme', 'owned' => false]);

    $user = User::factory()->create();
    ShopPurchase::factory()->for($user)->for($paid, 'shopItem')->create(['price_paid' => 150]);

    $this->actingAs($user, 'sanctum')
        ->getJson('/api/shop')
        ->assertOk()
        ->assertJsonFragment(['key' => 'paid-theme', 'owned' => true]);
});

test('buying an item debits the wallet once and is idempotent', function () {
    $user = User::factory()->create();
    $user->wallet()->create(['balance' => 500]);
    $item = ShopItem::factory()->create(['key' => 'premium', 'price' => 120]);

    $this->actingAs($user, 'sanctum')
        ->postJson("/api/shop/{$item->id}/purchase")
        ->assertCreated()
        ->assertJsonPath('item.owned', true)
        ->assertJsonPath('wallet.balance', 380);

    $this->actingAs($user, 'sanctum')
        ->postJson("/api/shop/{$item->id}/purchase")
        ->assertOk()
        ->assertJsonPath('wallet.balance', 380);

    expect($user->wallet->fresh()->balance)->toBe(380)
        ->and(ShopPurchase::query()->where('user_id', $user->id)->count())->toBe(1)
        ->and(WalletTransaction::query()->where('type', 'purchase')->count())->toBe(1);
});

test('buying an item requires enough balance', function () {
    $user = User::factory()->create();
    $user->wallet()->create(['balance' => 50]);
    $item = ShopItem::factory()->create(['price' => 120]);

    $this->actingAs($user, 'sanctum')
        ->postJson("/api/shop/{$item->id}/purchase")
        ->assertUnprocessable()
        ->assertJsonValidationErrors('balance');

    expect($user->wallet->fresh()->balance)->toBe(50)
        ->and(ShopPurchase::query()->count())->toBe(0)
        ->and(WalletTransaction::query()->count())->toBe(0);
});

test('free shop items need no purchase and inactive items are hidden', function () {
    $user = User::factory()->create();
    $user->wallet()->create(['balance' => 50]);
    $free = ShopItem::factory()->free()->create();
    $inactive = ShopItem::factory()->inactive()->create();

    $this->actingAs($user, 'sanctum')
        ->postJson("/api/shop/{$free->id}/purchase")
        ->assertOk()
        ->assertJsonPath('item.owned', true)
        ->assertJsonPath('wallet.balance', 50);

    $this->actingAs($user, 'sanctum')
        ->postJson("/api/shop/{$inactive->id}/purchase")
        ->assertNotFound();
});

test('the shop purchase requires authentication', function () {
    $item = ShopItem::factory()->create();

    $this->postJson("/api/shop/{$item->id}/purchase")->assertUnauthorized();
});

test('the shop seeder is idempotent', function () {
    $this->seed(ShopSeeder::class);
    $count = ShopItem::query()->count();

    $this->seed(ShopSeeder::class);

    expect(ShopItem::query()->count())->toBe($count)
        ->and(ShopItem::query()->where('type', 'theme')->count())->toBeGreaterThan(0)
        ->and(ShopItem::query()->where('type', 'pieces')->count())->toBeGreaterThan(0)
        ->and(ShopItem::query()->where('type', 'king')->count())->toBeGreaterThan(0);
});

test('a guest can report a bug with an email', function () {
    $this->postJson('/api/bug-reports', [
        'subject' => 'Peça desapareceu',
        'description' => 'A peça desapareceu durante a captura múltipla.',
        'email' => 'guest@example.com',
        'page_url' => '/training',
    ])
        ->assertCreated()
        ->assertJsonPath('data.user_id', null)
        ->assertJsonPath('data.email', 'guest@example.com')
        ->assertJsonPath('data.status', 'open');

    expect(BugReport::query()->count())->toBe(1);
});

test('a guest bug report requires a valid email', function () {
    $this->postJson('/api/bug-reports', [
        'subject' => 'Problema',
        'description' => 'Descrição suficientemente longa para validar.',
    ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('email');
});

test('an authenticated user can report a bug without typing an email', function () {
    $user = User::factory()->create(['email' => 'player@example.com']);

    $this->actingAs($user, 'sanctum')
        ->postJson('/api/bug-reports', [
            'subject' => 'Chat sem atualizar',
            'description' => 'As mensagens não aparecem no painel lateral.',
        ])
        ->assertCreated()
        ->assertJsonPath('data.user_id', $user->id)
        ->assertJsonPath('data.email', 'player@example.com');
});

test('only admins can list or update bug reports', function () {
    $report = BugReport::factory()->create();
    $player = User::factory()->create();
    $admin = User::factory()->admin()->create();

    $this->actingAs($player, 'sanctum')
        ->getJson('/api/admin/bug-reports')
        ->assertForbidden();

    $this->actingAs($admin, 'sanctum')
        ->getJson('/api/admin/bug-reports')
        ->assertOk()
        ->assertJsonPath('data.0.id', $report->id);

    $this->actingAs($admin, 'sanctum')
        ->patchJson("/api/admin/bug-reports/{$report->id}", ['status' => 'resolved'])
        ->assertOk()
        ->assertJsonPath('data.status', 'resolved');
});

test('game resources expose the authenticated player rating delta', function () {
    $white = User::factory()->create();
    $black = User::factory()->create();
    $game = Game::factory()->rated()->finished('white')->create([
        'white_player_id' => $white->id,
        'black_player_id' => $black->id,
    ]);

    RatingHistory::factory()->create([
        'user_id' => $white->id,
        'game_id' => $game->id,
        'rating_before' => 1200,
        'rating_after' => 1218,
    ]);
    RatingHistory::factory()->create([
        'user_id' => $black->id,
        'game_id' => $game->id,
        'rating_before' => 1200,
        'rating_after' => 1182,
    ]);

    $this->actingAs($white, 'sanctum')
        ->getJson("/api/games/{$game->id}")
        ->assertOk()
        ->assertJsonPath('data.rating_delta', 18);

    $this->actingAs($black, 'sanctum')
        ->getJson("/api/games/{$game->id}")
        ->assertOk()
        ->assertJsonPath('data.rating_delta', -18);

    $this->actingAs($white, 'sanctum')
        ->getJson('/api/games?mine=1&status=finished')
        ->assertOk()
        ->assertJsonPath('data.0.rating_delta', 18);
});
