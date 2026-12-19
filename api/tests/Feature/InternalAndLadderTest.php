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

    $white->wallet()->create(['balance' => 500]);
    $black->wallet()->create(['balance' => 500]);

    $response = $this->withHeader('X-Internal-Token', 'secret-token')
        ->postJson('/api/internal/games', [
            'white_player_id' => $white->id,
            'black_player_id' => $black->id,
            'time_control' => 'blitz',
            'is_rated' => true,
        ])
        ->assertCreated()
        ->assertJsonPath('data.is_rated', true)
        ->assertJsonPath('data.is_public', true)
        ->assertJsonPath('data.entry_fee', 50)
        ->assertJsonPath('data.prize', 90)
        ->assertJsonPath('data.time_control', 'blitz');

    expect($white->wallet->fresh()->balance)->toBe(450)
        ->and($black->wallet->fresh()->balance)->toBe(450);

    $gameID = $response->json('data.id');

    $this->withHeader('X-Internal-Token', 'secret-token')
        ->postJson("/api/internal/games/{$gameID}/finish", [
            'result' => 'white',
            'reason' => 'capture_all',
        ])
        ->assertOk()
        ->assertJsonPath('data.status', 'finished');

    expect($white->wallet->fresh()->balance)->toBe(540)
        ->and($black->wallet->fresh()->balance)->toBe(450)
        ->and($white->fresh()->rating_blitz)->toBe(1020)
        ->and($black->fresh()->rating_blitz)->toBe(980)
        ->and($white->fresh()->rating_rapid)->toBe(1000)
        ->and(RatingHistory::query()->where('game_id', $gameID)->count())->toBe(2);
});

test('the internal endpoint rejects a ranked game when a player cannot pay', function () {
    config(['services.internal.token' => 'secret-token']);

    $white = User::factory()->create();
    $black = User::factory()->create();

    $white->wallet()->create(['balance' => 500]);
    $black->wallet()->create(['balance' => 10]);

    $this->withHeader('X-Internal-Token', 'secret-token')
        ->postJson('/api/internal/games', [
            'white_player_id' => $white->id,
            'black_player_id' => $black->id,
            'time_control' => 'blitz',
            'is_rated' => true,
        ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('balance');

    expect(Game::query()->count())->toBe(0)
        ->and($white->wallet->fresh()->balance)->toBe(500)
        ->and($black->wallet->fresh()->balance)->toBe(10);
});

test('the internal endpoint settles a rated game exactly once', function () {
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

    expect($white->wallet->fresh()->balance)->toBe(450)
        ->and($black->wallet->fresh()->balance)->toBe(450);

    $this->withHeader('X-Internal-Token', 'secret-token')
        ->postJson("/api/internal/games/{$game['data']['id']}/finish", [
            'result' => 'white',
            'reason' => 'capture_all',
        ])
        ->assertOk()
        ->assertJsonPath('data.status', 'finished')
        ->assertJsonPath('data.result', 'white')
        ->assertJsonPath('data.winner.id', $white->id);

    expect($white->wallet->fresh()->balance)->toBe(540)
        ->and($black->wallet->fresh()->balance)->toBe(450)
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

    expect($white->wallet->fresh()->balance)->toBe(540)
        ->and($black->wallet->fresh()->balance)->toBe(450)
        ->and(RatingHistory::query()->count())->toBe(2);
});

test('the internal endpoint aborts a ranked game and refunds both entry fees', function () {
    config(['services.internal.token' => 'secret-token']);

    $white = User::factory()->create(['rating_blitz' => 1000]);
    $black = User::factory()->create(['rating_blitz' => 1000]);

    $white->wallet()->create(['balance' => 500]);
    $black->wallet()->create(['balance' => 500]);

    $gameID = $this->withHeader('X-Internal-Token', 'secret-token')
        ->postJson('/api/internal/games', [
            'white_player_id' => $white->id,
            'black_player_id' => $black->id,
            'time_control' => 'blitz',
            'is_rated' => true,
        ])
        ->assertCreated()
        ->json('data.id');

    expect($white->wallet->fresh()->balance)->toBe(450)
        ->and($black->wallet->fresh()->balance)->toBe(450);

    $this->withHeader('X-Internal-Token', 'secret-token')
        ->postJson("/api/internal/games/{$gameID}/abort", [
            'reason' => 'first_move_timeout',
            'finished_at' => now()->toIso8601String(),
        ])
        ->assertOk()
        ->assertJsonPath('data.status', 'aborted')
        ->assertJsonPath('data.result', null)
        ->assertJsonPath('data.result_reason', 'first_move_timeout');

    expect($white->wallet->fresh()->balance)->toBe(500)
        ->and($black->wallet->fresh()->balance)->toBe(500)
        ->and($white->fresh()->rating_blitz)->toBe(1000)
        ->and($black->fresh()->rating_blitz)->toBe(1000)
        ->and(RatingHistory::query()->where('game_id', $gameID)->count())->toBe(0);

    // Retrying the abort must not refund the entry fee twice.
    $this->withHeader('X-Internal-Token', 'secret-token')
        ->postJson("/api/internal/games/{$gameID}/abort", [
            'reason' => 'first_move_timeout',
        ])
        ->assertOk()
        ->assertJsonPath('data.status', 'aborted')
        ->assertJsonPath('data.result_reason', 'first_move_timeout');

    expect($white->wallet->fresh()->balance)->toBe(500)
        ->and($black->wallet->fresh()->balance)->toBe(500);
});

test('the internal endpoint stores websocket moves for replay', function () {
    config(['services.internal.token' => 'secret-token']);

    $white = User::factory()->create();
    $black = User::factory()->create();
    $game = Game::factory()->inProgress()->create([
        'white_player_id' => $white->id,
        'black_player_id' => $black->id,
        'time_control' => 'rapid',
    ]);

    $payload = [
        'player_id' => $white->id,
        'number' => 1,
        'from' => 'b6',
        'to' => 'c5',
        'path' => [
            ['row' => 2, 'col' => 1],
            ['row' => 3, 'col' => 2],
        ],
        'captured' => [],
        'is_promotion' => false,
    ];

    $this->withHeader('X-Internal-Token', 'secret-token')
        ->postJson("/api/internal/games/{$game->id}/moves", $payload)
        ->assertCreated()
        ->assertJsonPath('data.number', 1)
        ->assertJsonPath('data.from', 'b6')
        ->assertJsonPath('data.to', 'c5');

    // The Node engine may retry a move; the unique number keeps it idempotent.
    $this->withHeader('X-Internal-Token', 'secret-token')
        ->postJson("/api/internal/games/{$game->id}/moves", $payload)
        ->assertCreated();

    expect($game->moves()->count())->toBe(1)
        ->and($game->moves()->first()->path)->toBe($payload['path']);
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

test('stats summarise the authenticated player finished games', function () {
    $user = User::factory()->create();
    $opponent = User::factory()->create();

    Game::factory()->finished('white')->create([
        'white_player_id' => $user->id,
        'black_player_id' => $opponent->id,
        'time_control' => 'blitz',
    ]);
    Game::factory()->finished('black')->create([
        'white_player_id' => $user->id,
        'black_player_id' => $opponent->id,
        'time_control' => 'blitz',
    ]);
    Game::factory()->finished('draw')->create([
        'white_player_id' => $opponent->id,
        'black_player_id' => $user->id,
        'time_control' => 'rapid',
    ]);

    RatingHistory::factory()->create([
        'user_id' => $user->id,
        'format' => 'blitz',
        'rating_before' => 1000,
        'rating_after' => 1016,
    ]);

    $this->actingAs($user, 'sanctum')
        ->getJson('/api/stats')
        ->assertOk()
        ->assertJsonPath('data.summary.games', 3)
        ->assertJsonPath('data.summary.wins', 1)
        ->assertJsonPath('data.summary.losses', 1)
        ->assertJsonPath('data.summary.draws', 1)
        ->assertJsonPath('data.formats.blitz.games', 2)
        ->assertJsonPath('data.formats.rapid.games', 1)
        ->assertJsonPath('data.rating_history.blitz.0.rating_before', 1000)
        ->assertJsonPath('data.rating_history.blitz.0.rating_after', 1016)
        ->assertJsonPath('data.rating_history.blitz.0.rating_delta', 16);
});
