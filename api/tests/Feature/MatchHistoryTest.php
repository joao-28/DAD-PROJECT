<?php

use App\Models\Game;
use App\Models\Move;
use App\Models\RatingHistory;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;

uses(RefreshDatabase::class);

/**
 * @return array<int, array<string, mixed>>
 */
function matchHistoryMoves(): array
{
    return [
        [
            'number' => 1,
            'color' => 'white',
            'from' => ['row' => 2, 'col' => 0],
            'to' => ['row' => 1, 'col' => 1],
            'path' => [
                ['row' => 2, 'col' => 0],
                ['row' => 1, 'col' => 1],
            ],
            'captured' => [],
            'promoted' => false,
        ],
        [
            'number' => 2,
            'color' => 'black',
            'from' => ['row' => 5, 'col' => 1],
            'to' => ['row' => 4, 'col' => 2],
            'path' => [
                ['row' => 5, 'col' => 1],
                ['row' => 4, 'col' => 2],
            ],
            'captured' => [],
            'promoted' => false,
        ],
    ];
}

test('finishing a game stores its move history for replay', function () {
    config(['services.internal.token' => 'secret-token']);

    $white = User::factory()->create();
    $black = User::factory()->create();
    $game = Game::factory()->inProgress()->create([
        'white_player_id' => $white->id,
        'black_player_id' => $black->id,
        'time_control' => 'rapid',
    ]);

    $finishedAt = now()->subMinute()->startOfSecond();

    $this->withHeader('X-Internal-Token', 'secret-token')
        ->postJson("/api/internal/games/{$game->id}/finish", [
            'result' => 'white',
            'reason' => 'capture_all',
            'finished_at' => $finishedAt->toIso8601String(),
            'moves' => matchHistoryMoves(),
        ])
        ->assertOk()
        ->assertJsonPath('data.status', 'finished')
        ->assertJsonPath('data.result', 'white')
        ->assertJsonPath('data.history_available', true)
        ->assertJsonPath('data.moves_count', 2)
        ->assertJsonPath('data.moves.0.number', 1)
        ->assertJsonPath('data.moves.0.color', 'white')
        ->assertJsonPath('data.moves.0.from', 'a6')
        ->assertJsonPath('data.moves.0.to', 'b7')
        ->assertJsonPath('data.moves.0.promoted', false)
        ->assertJsonPath('data.moves.0.player.id', $white->id)
        ->assertJsonPath('data.moves.1.number', 2)
        ->assertJsonPath('data.moves.1.color', 'black')
        ->assertJsonPath('data.moves.1.from', 'b3')
        ->assertJsonPath('data.moves.1.to', 'c4')
        ->assertJsonPath('data.moves.1.player.id', $black->id);

    $game->refresh();

    expect($game->history_saved_at)->not->toBeNull()
        ->and($game->finished_at?->toIso8601String())->toBe($finishedAt->toIso8601String())
        ->and($game->moves()->count())->toBe(2)
        ->and($game->moves()->first()->player_id)->toBe($white->id)
        ->and($game->moves()->first()->path)->toBe(matchHistoryMoves()[0]['path'])
        ->and($game->moves()->reorder('number', 'desc')->first()->player_id)->toBe($black->id);

    $this->actingAs($white, 'sanctum')
        ->getJson("/api/games/{$game->id}/history")
        ->assertOk()
        ->assertJsonPath('data.id', $game->id)
        ->assertJsonPath('data.history_available', true)
        ->assertJsonPath('data.moves_count', 2)
        ->assertJsonPath('data.moves.0.color', 'white')
        ->assertJsonPath('data.moves.0.from', 'a6')
        ->assertJsonPath('data.moves.0.path.0.row', 2)
        ->assertJsonPath('data.moves.0.path.0.col', 0)
        ->assertJsonPath('data.moves.0.path.1.row', 1)
        ->assertJsonPath('data.moves.0.path.1.col', 1)
        ->assertJsonPath('data.moves.1.player.id', $black->id);
});

test('the history endpoint requires authentication and respects game privacy', function () {
    $white = User::factory()->create();
    $black = User::factory()->create();
    $other = User::factory()->create();
    $admin = User::factory()->admin()->create();

    $game = Game::factory()->private()->finished('white')->create([
        'white_player_id' => $white->id,
        'black_player_id' => $black->id,
    ]);

    $this->getJson("/api/games/{$game->id}/history")
        ->assertUnauthorized();

    $this->actingAs($other, 'sanctum')
        ->getJson("/api/games/{$game->id}/history")
        ->assertForbidden();

    $this->actingAs($white, 'sanctum')
        ->getJson("/api/games/{$game->id}/history")
        ->assertOk()
        ->assertJsonPath('data.id', $game->id)
        ->assertJsonPath('data.history_available', false);

    $this->actingAs($admin, 'sanctum')
        ->getJson("/api/games/{$game->id}/history")
        ->assertOk();
});

test('finishing the same game twice is idempotent and settles once', function () {
    config(['services.internal.token' => 'secret-token']);

    $white = User::factory()->create([
        'rating_blitz' => 1000,
        'rating_deviation' => 350,
    ]);
    $black = User::factory()->create([
        'rating_blitz' => 1000,
        'rating_deviation' => 350,
    ]);

    $white->wallet()->create(['balance' => 500]);
    $black->wallet()->create(['balance' => 500]);

    $gameID = $this->withHeader('X-Internal-Token', 'secret-token')
        ->postJson('/api/internal/games', [
            'white_player_id' => $white->id,
            'black_player_id' => $black->id,
            'time_control' => 'blitz',
            'is_rated' => true,
            'external_id' => (string) Str::uuid(),
        ])
        ->assertCreated()
        ->json('data.id');

    $payload = [
        'result' => 'white',
        'reason' => 'capture_all',
        'moves' => matchHistoryMoves(),
    ];

    $this->withHeader('X-Internal-Token', 'secret-token')
        ->postJson("/api/internal/games/{$gameID}/finish", $payload)
        ->assertOk()
        ->assertJsonPath('data.status', 'finished')
        ->assertJsonPath('data.history_available', true)
        ->assertJsonPath('data.moves_count', 2);

    expect($white->wallet->fresh()->balance)->toBe(540)
        ->and($black->wallet->fresh()->balance)->toBe(450)
        ->and($white->fresh()->rating_blitz)->toBe(1020)
        ->and($black->fresh()->rating_blitz)->toBe(980)
        ->and(RatingHistory::query()->where('game_id', $gameID)->count())->toBe(2)
        ->and(Move::query()->where('game_id', $gameID)->count())->toBe(2);

    // The WebSocket service can retry the finish after a network hiccup.
    $this->withHeader('X-Internal-Token', 'secret-token')
        ->postJson("/api/internal/games/{$gameID}/finish", $payload)
        ->assertOk()
        ->assertJsonPath('data.moves_count', 2);

    expect($white->wallet->fresh()->balance)->toBe(540)
        ->and($black->wallet->fresh()->balance)->toBe(450)
        ->and($white->fresh()->rating_blitz)->toBe(1020)
        ->and($black->fresh()->rating_blitz)->toBe(980)
        ->and(RatingHistory::query()->where('game_id', $gameID)->count())->toBe(2)
        ->and(Move::query()->where('game_id', $gameID)->count())->toBe(2);

    $this->withHeader('X-Internal-Token', 'secret-token')
        ->postJson("/api/internal/games/{$gameID}/finish", [
            'result' => 'black',
            'reason' => 'capture_all',
            'moves' => matchHistoryMoves(),
        ])
        ->assertStatus(409);
});

test('finishing an aborted game is rejected', function () {
    config(['services.internal.token' => 'secret-token']);

    $game = Game::factory()->inProgress()->create([
        'status' => 'aborted',
    ]);

    $this->withHeader('X-Internal-Token', 'secret-token')
        ->postJson("/api/internal/games/{$game->id}/finish", [
            'result' => 'white',
            'moves' => matchHistoryMoves(),
        ])
        ->assertStatus(409);
});

test('finishing rejects malformed move history', function () {
    config(['services.internal.token' => 'secret-token']);

    $game = Game::factory()->inProgress()->create();

    $outOfOrder = matchHistoryMoves();
    $outOfOrder[0]['number'] = 2;

    $this->withHeader('X-Internal-Token', 'secret-token')
        ->postJson("/api/internal/games/{$game->id}/finish", [
            'result' => 'white',
            'moves' => $outOfOrder,
        ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('moves.0');

    $brokenPath = matchHistoryMoves();
    $brokenPath[0]['path'][1] = ['row' => 1, 'col' => 3];

    $this->withHeader('X-Internal-Token', 'secret-token')
        ->postJson("/api/internal/games/{$game->id}/finish", [
            'result' => 'white',
            'moves' => $brokenPath,
        ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('moves.0.path');

    $lightSquare = matchHistoryMoves();
    $lightSquare[0]['captured'] = [['row' => 0, 'col' => 1]];

    $this->withHeader('X-Internal-Token', 'secret-token')
        ->postJson("/api/internal/games/{$game->id}/finish", [
            'result' => 'white',
            'moves' => $lightSquare,
        ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('moves.0');

    $missingCaptured = matchHistoryMoves();
    unset($missingCaptured[0]['captured']);

    $this->withHeader('X-Internal-Token', 'secret-token')
        ->postJson("/api/internal/games/{$game->id}/finish", [
            'result' => 'white',
            'moves' => $missingCaptured,
        ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('moves.0.captured');

    expect(Move::query()->where('game_id', $game->id)->count())->toBe(0)
        ->and($game->fresh()->status)->toBe('in_progress');
});

test('finishing rejects conflicting or shortened stored move history', function () {
    config(['services.internal.token' => 'secret-token']);

    $game = Game::factory()->inProgress()->create();

    $this->withHeader('X-Internal-Token', 'secret-token')
        ->postJson("/api/internal/games/{$game->id}/finish", [
            'result' => 'white',
            'moves' => matchHistoryMoves(),
        ])
        ->assertOk();

    $conflicting = matchHistoryMoves();
    $conflicting[0]['from'] = ['row' => 2, 'col' => 2];
    $conflicting[0]['to'] = ['row' => 1, 'col' => 3];
    $conflicting[0]['path'] = [
        ['row' => 2, 'col' => 2],
        ['row' => 1, 'col' => 3],
    ];

    $this->withHeader('X-Internal-Token', 'secret-token')
        ->postJson("/api/internal/games/{$game->id}/finish", [
            'result' => 'white',
            'moves' => $conflicting,
        ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('moves');

    $this->withHeader('X-Internal-Token', 'secret-token')
        ->postJson("/api/internal/games/{$game->id}/finish", [
            'result' => 'white',
            'moves' => [matchHistoryMoves()[0]],
        ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('moves');

    expect(Move::query()->where('game_id', $game->id)->count())->toBe(2)
        ->and($game->fresh()->status)->toBe('finished');
});

test('the internal game endpoint is idempotent by external id', function () {
    config(['services.internal.token' => 'secret-token']);

    $white = User::factory()->create();
    $black = User::factory()->create();

    $white->wallet()->create(['balance' => 500]);
    $black->wallet()->create(['balance' => 500]);

    $externalID = (string) Str::uuid();
    $payload = [
        'external_id' => $externalID,
        'white_player_id' => $white->id,
        'black_player_id' => $black->id,
        'time_control' => 'blitz',
        'is_rated' => true,
    ];

    $first = $this->withHeader('X-Internal-Token', 'secret-token')
        ->postJson('/api/internal/games', $payload)
        ->assertCreated()
        ->assertJsonPath('data.entry_fee', 50)
        ->assertJsonPath('data.prize', 90);

    expect(Game::query()->count())->toBe(1)
        ->and($white->wallet->fresh()->balance)->toBe(450)
        ->and($black->wallet->fresh()->balance)->toBe(450);

    $this->withHeader('X-Internal-Token', 'secret-token')
        ->postJson('/api/internal/games', $payload)
        ->assertOk()
        ->assertJsonPath('data.id', $first->json('data.id'));

    expect(Game::query()->count())->toBe(1)
        ->and($white->wallet->fresh()->balance)->toBe(450)
        ->and($black->wallet->fresh()->balance)->toBe(450);

    $this->withHeader('X-Internal-Token', 'secret-token')
        ->postJson('/api/internal/games', [
            ...$payload,
            'time_control' => 'rapid',
        ])
        ->assertStatus(409);

    $this->withHeader('X-Internal-Token', 'secret-token')
        ->postJson('/api/internal/games', [
            ...$payload,
            'external_id' => 'not-a-uuid',
        ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('external_id');

    expect(Game::query()->count())->toBe(1)
        ->and($white->wallet->fresh()->balance)->toBe(450)
        ->and($black->wallet->fresh()->balance)->toBe(450);
});

test('match history listing exposes availability, move count and rating delta', function () {
    $white = User::factory()->create();
    $black = User::factory()->create();

    $withoutHistory = Game::factory()->finished('white')->create([
        'white_player_id' => $white->id,
        'black_player_id' => $black->id,
        'finished_at' => now()->subDay(),
    ]);

    $withHistory = Game::factory()->finished('white')->create([
        'white_player_id' => $white->id,
        'black_player_id' => $black->id,
        'finished_at' => now(),
        'history_saved_at' => now(),
    ]);

    Move::factory()->create([
        'game_id' => $withHistory->id,
        'player_id' => $white->id,
        'number' => 1,
        'from_square' => 'a6',
        'to_square' => 'b7',
        'path' => matchHistoryMoves()[0]['path'],
        'captured_squares' => [],
        'is_promotion' => false,
    ]);

    RatingHistory::factory()->create([
        'user_id' => $white->id,
        'game_id' => $withHistory->id,
        'format' => 'blitz',
        'rating_before' => 1000,
        'rating_after' => 1020,
    ]);

    $response = $this->actingAs($white, 'sanctum')
        ->getJson('/api/games?mine=1&status=finished')
        ->assertOk()
        ->assertJsonPath('data.0.id', $withHistory->id)
        ->assertJsonPath('data.0.history_available', true)
        ->assertJsonPath('data.0.moves_count', 1)
        ->assertJsonPath('data.0.rating_delta', 20)
        ->assertJsonPath('data.1.id', $withoutHistory->id)
        ->assertJsonPath('data.1.history_available', false)
        ->assertJsonPath('data.1.moves_count', 0)
        ->assertJsonPath('data.1.rating_delta', null);

    expect($response->json('data'))->toHaveCount(2);
});
