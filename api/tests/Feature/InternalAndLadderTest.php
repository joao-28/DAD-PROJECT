<?php

use App\Models\Game;
use App\Models\RatingHistory;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

test('the internal endpoint rejects requests without the shared secret', function () {
    config(['services.internal.token' => 'secret-token']);

    $game = Game::factory()->create();

    $this->postJson("/api/internal/games/{$game->id}/finish", ['result' => 'white'])
        ->assertUnauthorized();

    $this->withHeader('X-Internal-Token', 'wrong-token')
        ->postJson("/api/internal/games/{$game->id}/finish", ['result' => 'white'])
        ->assertUnauthorized();
});

test('the internal endpoint creates an unrated casual game for the WebSocket service', function () {
    config(['services.internal.token' => 'secret-token']);

    $white = User::factory()->create();
    $black = User::factory()->create();

    $this->postJson('/api/internal/games', [
        'white_player_id' => $white->id,
        'black_player_id' => $black->id,
        'time_control' => 'rapid',
    ])->assertUnauthorized();

    $this->withHeader('X-Internal-Token', 'secret-token')
        ->postJson('/api/internal/games', [
            'white_player_id' => $white->id,
            'black_player_id' => $black->id,
            'time_control' => 'rapid',
        ])
        ->assertCreated()
        ->assertJsonPath('data.status', 'pending')
        ->assertJsonPath('data.is_rated', false)
        ->assertJsonPath('data.white_player.id', $white->id)
        ->assertJsonPath('data.black_player.id', $black->id);
});

test('the internal endpoint stores and settles a rated ranked game', function () {
    config(['services.internal.token' => 'secret-token']);

    $white = User::factory()->create(['rating_blitz' => 1000]);
    $black = User::factory()->create(['rating_blitz' => 1000]);

    $response = $this->withHeader('X-Internal-Token', 'secret-token')
        ->postJson('/api/internal/games', [
            'white_player_id' => $white->id,
            'black_player_id' => $black->id,
            'time_control' => 'blitz',
            'is_rated' => true,
        ])
        ->assertCreated()
        ->assertJsonPath('data.is_rated', true)
        ->assertJsonPath('data.time_control', 'blitz');

    $gameID = $response->json('data.id');

    $this->withHeader('X-Internal-Token', 'secret-token')
        ->postJson("/api/internal/games/{$gameID}/finish", [
            'result' => 'white',
            'reason' => 'capture_all',
        ])
        ->assertOk()
        ->assertJsonPath('data.status', 'finished');

    expect($white->fresh()->rating_blitz)->toBe(1020)
        ->and($black->fresh()->rating_blitz)->toBe(980)
        ->and($white->fresh()->rating_rapid)->toBe(1000)
        ->and(RatingHistory::query()->where('game_id', $gameID)->count())->toBe(2);
});

test('the internal endpoint settles a rated game exactly once without moving money', function () {
    config(['services.internal.token' => 'secret-token']);

    $white = User::factory()->create(['rating' => 1000, 'rating_deviation' => 350]);
    $black = User::factory()->create(['rating' => 1000, 'rating_deviation' => 350]);

    $white->wallet()->create(['balance' => 500]);
    $black->wallet()->create(['balance' => 500]);

    $game = $this->actingAs($white, 'sanctum')
        ->postJson('/api/games', [
            'opponent_id' => $black->id,
            'time_control' => 'blitz',
            'preferred_color' => 'white',
            'is_rated' => true,
        ])
        ->assertCreated()
        ->json();

    $this->withHeader('X-Internal-Token', 'secret-token')
        ->postJson("/api/internal/games/{$game['data']['id']}/finish", [
            'result' => 'white',
            'reason' => 'capture_all',
        ])
        ->assertOk()
        ->assertJsonPath('data.status', 'finished')
        ->assertJsonPath('data.result', 'white')
        ->assertJsonPath('data.winner.id', $white->id);

    expect($white->wallet->fresh()->balance)->toBe(500)
        ->and($black->wallet->fresh()->balance)->toBe(500)
        ->and($white->fresh()->rating)->toBe(1020)
        ->and($black->fresh()->rating)->toBe(980)
        ->and($white->fresh()->rating_blitz)->toBe(1020)
        ->and($black->fresh()->rating_blitz)->toBe(980)
        ->and($white->fresh()->rating_rapid)->toBe(1000)
        ->and($white->fresh()->rating_classical)->toBe(1000)
        ->and(RatingHistory::query()->count())->toBe(2);

    $this->withHeader('X-Internal-Token', 'secret-token')
        ->postJson("/api/internal/games/{$game['data']['id']}/finish", ['result' => 'white'])
        ->assertOk();

    expect($white->wallet->fresh()->balance)->toBe(500)
        ->and($black->wallet->fresh()->balance)->toBe(500)
        ->and(RatingHistory::query()->count())->toBe(2);
});

test('the ladder returns players ordered by rating with positions', function () {
    $low = User::factory()->create(['rating' => 1100]);
    $high = User::factory()->create(['rating' => 1500]);

    $this->getJson('/api/ladder')
        ->assertOk()
        ->assertJsonPath('data.0.user.id', $high->id)
        ->assertJsonPath('data.0.position', 1)
        ->assertJsonPath('data.1.user.id', $low->id)
        ->assertJsonPath('data.1.position', 2);
});

test('the ladder can be filtered by rating format', function () {
    $blitz = User::factory()->create(['rating_blitz' => 1500, 'rating_rapid' => 1200]);
    $rapid = User::factory()->create(['rating_blitz' => 1200, 'rating_rapid' => 1600]);

    $this->getJson('/api/ladder?format=blitz')
        ->assertOk()
        ->assertJsonPath('data.0.user.id', $blitz->id)
        ->assertJsonPath('data.0.format', 'blitz')
        ->assertJsonPath('data.0.rating', 1500);

    $this->getJson('/api/ladder?format=rapid')
        ->assertOk()
        ->assertJsonPath('data.0.user.id', $rapid->id)
        ->assertJsonPath('data.0.format', 'rapid')
        ->assertJsonPath('data.0.rating', 1600);
});

test('rating history is public by user id and private by default', function () {
    $user = User::factory()->create();

    RatingHistory::factory()->create([
        'user_id' => $user->id,
        'rating_before' => 1300,
        'rating_after' => 1320,
    ]);

    $this->getJson("/api/rating-history?user_id={$user->id}")
        ->assertOk()
        ->assertJsonPath('data.0.rating_delta', 20);

    $this->getJson('/api/rating-history')->assertUnauthorized();
});

test('platform settings are public but only admins can change them', function () {
    $this->getJson('/api/settings')
        ->assertOk()
        ->assertJsonPath('data.currency_name', 'Dama');

    $player = User::factory()->create();

    $this->actingAs($player, 'sanctum')
        ->patchJson('/api/settings', [
            'currency_name' => 'EuroCoin',
            'eur_to_coins_rate' => 50,
            'payment_fee_percent' => 5,
            'tournament_rake_percent' => 10,
            'ranked_entry_fee' => 0,
            'min_withdraw_coins' => 200,
        ])
        ->assertForbidden();

    $admin = User::factory()->admin()->create();

    $this->actingAs($admin, 'sanctum')
        ->patchJson('/api/settings', [
            'currency_name' => 'EuroCoin',
            'eur_to_coins_rate' => 50,
            'payment_fee_percent' => 5,
            'tournament_rake_percent' => 10,
            'ranked_entry_fee' => 0,
            'min_withdraw_coins' => 200,
        ])
        ->assertOk()
        ->assertJsonPath('data.currency_name', 'EuroCoin')
        ->assertJsonPath('data.eur_to_coins_rate', 50);
});
