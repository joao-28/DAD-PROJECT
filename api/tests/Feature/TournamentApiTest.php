<?php

use App\Models\PlatformSetting;
use App\Models\Tournament;
use App\Models\TournamentParticipant;
use App\Models\User;
use App\Services\GameSettlementService;
use App\Services\TournamentService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;

uses(RefreshDatabase::class);

function tournamentPayload(array $overrides = []): array
{
    return array_merge([
        'name' => 'Spring Cup',
        'description' => 'A test tournament.',
        'format' => 'single_elimination',
        'time_control' => 'blitz',
        'entry_fee' => 100,
        'max_players' => 8,
        'starts_at' => now()->addDay()->toIso8601String(),
        'payout_scheme' => [60, 25, 15],
    ], $overrides);
}

test('only an admin can create, update or delete tournaments', function () {
    $player = User::factory()->create();

    $this->actingAs($player, 'sanctum')
        ->postJson('/api/tournaments', tournamentPayload())
        ->assertForbidden();

    $tournament = Tournament::factory()->create();

    $this->actingAs($player, 'sanctum')
        ->patchJson("/api/tournaments/{$tournament->id}", ['name' => 'Hacked'])
        ->assertForbidden();

    $this->actingAs($player, 'sanctum')
        ->deleteJson("/api/tournaments/{$tournament->id}")
        ->assertForbidden();
});

test('an admin creates a draft tournament with a valid payout scheme', function () {
    $admin = User::factory()->admin()->create();

    $this->actingAs($admin, 'sanctum')
        ->postJson('/api/tournaments', tournamentPayload())
        ->assertCreated()
        ->assertJsonPath('data.status', 'draft')
        ->assertJsonPath('data.prize_pool', 0)
        ->assertJsonPath('data.payout_scheme', [60, 25, 15]);
});

test('the payout scheme must add up to one hundred percent', function () {
    $admin = User::factory()->admin()->create();

    $this->actingAs($admin, 'sanctum')
        ->postJson('/api/tournaments', tournamentPayload(['payout_scheme' => [50, 20]]))
        ->assertUnprocessable();
});

test('a player pays the entry fee and joins a tournament with a ten percent rake', function () {
    $admin = User::factory()->admin()->create();
    $player = User::factory()->create();
    $player->wallet()->create(['balance' => 500]);

    $tournament = Tournament::factory()->create([
        'created_by' => $admin->id,
        'entry_fee' => 100,
        'max_players' => 8,
        'status' => 'registration',
        'starts_at' => now()->addDay(),
    ]);

    $this->actingAs($player, 'sanctum')
        ->postJson("/api/tournaments/{$tournament->id}/register")
        ->assertCreated()
        ->assertJsonPath('data.seed', 1)
        ->assertJsonPath('data.status', 'registered');

    expect($player->wallet->fresh()->balance)->toBe(400)
        ->and($tournament->fresh()->prize_pool)->toBe(90)
        ->and(TournamentParticipant::query()->count())->toBe(1);
});

test('a player cannot join the same tournament twice', function () {
    $player = User::factory()->create();
    $player->wallet()->create(['balance' => 500]);

    $tournament = Tournament::factory()->create([
        'entry_fee' => 100,
        'status' => 'registration',
        'starts_at' => now()->addDay(),
    ]);

    $this->actingAs($player, 'sanctum')
        ->postJson("/api/tournaments/{$tournament->id}/register")
        ->assertCreated();

    $this->actingAs($player, 'sanctum')
        ->postJson("/api/tournaments/{$tournament->id}/register")
        ->assertUnprocessable();
});

test('a player outside the rating range cannot join', function () {
    $player = User::factory()->create(['rating' => 1300]);
    $player->wallet()->create(['balance' => 500]);

    $tournament = Tournament::factory()->create([
        'min_rating' => 1400,
        'status' => 'registration',
        'starts_at' => now()->addDay(),
    ]);

    $this->actingAs($player, 'sanctum')
        ->postJson("/api/tournaments/{$tournament->id}/register")
        ->assertUnprocessable();
});

test('registration is closed once the tournament is running', function () {
    $player = User::factory()->create();
    $player->wallet()->create(['balance' => 500]);

    $tournament = Tournament::factory()->create([
        'status' => 'running',
        'starts_at' => now()->subHour(),
    ]);

    $this->actingAs($player, 'sanctum')
        ->postJson("/api/tournaments/{$tournament->id}/register")
        ->assertUnprocessable();
});

test('leaving a tournament refunds the entry fee', function () {
    $player = User::factory()->create();
    $player->wallet()->create(['balance' => 500]);

    $tournament = Tournament::factory()->create([
        'entry_fee' => 100,
        'status' => 'registration',
        'starts_at' => now()->addDay(),
    ]);

    $this->actingAs($player, 'sanctum')
        ->postJson("/api/tournaments/{$tournament->id}/register")
        ->assertCreated();

    $this->actingAs($player, 'sanctum')
        ->deleteJson("/api/tournaments/{$tournament->id}/register")
        ->assertNoContent();

    expect($player->wallet->fresh()->balance)->toBe(500)
        ->and($tournament->fresh()->prize_pool)->toBe(0)
        ->and(TournamentParticipant::query()->count())->toBe(0);
});

test('an admin creates an arena tournament with a time window', function () {
    $admin = User::factory()->admin()->create();
    $startsAt = now()->addDay()->startOfMinute();

    $response = $this->actingAs($admin, 'sanctum')
        ->postJson('/api/tournaments', tournamentPayload([
            'name' => 'Arena Blitz',
            'format' => 'arena',
            'duration_minutes' => 60,
            'starts_at' => $startsAt->toIso8601String(),
        ]))
        ->assertCreated()
        ->assertJsonPath('data.format', 'arena')
        ->assertJsonPath('data.duration_minutes', 60);

    expect(Carbon::parse($response->json('data.ends_at'))->equalTo($startsAt->copy()->addHour()))
        ->toBeTrue();
});

test('arena tournaments require a duration', function () {
    $admin = User::factory()->admin()->create();

    $this->actingAs($admin, 'sanctum')
        ->postJson('/api/tournaments', tournamentPayload([
            'format' => 'arena',
            'duration_minutes' => null,
        ]))
        ->assertUnprocessable()
        ->assertJsonValidationErrors('duration_minutes');
});

test('arena players join while running, pair by score and receive prizes when time runs out', function () {
    $admin = User::factory()->admin()->create();
    $players = User::factory()->count(3)->create();

    foreach ($players as $player) {
        $player->wallet()->create(['balance' => 500]);
    }

    $tournament = Tournament::factory()->create([
        'name' => 'Arena Test',
        'format' => 'arena',
        'duration_minutes' => 60,
        'time_control' => 'blitz',
        'created_by' => $admin->id,
        'entry_fee' => 100,
        'max_players' => 8,
        'status' => 'registration',
        'starts_at' => now()->addDay(),
        'ends_at' => now()->addDay()->addHour(),
        'prize_pool' => 0,
        'payout_scheme' => [100],
    ]);

    $this->actingAs($players[0], 'sanctum')
        ->postJson("/api/tournaments/{$tournament->id}/register")
        ->assertCreated();

    $this->actingAs($players[1], 'sanctum')
        ->postJson("/api/tournaments/{$tournament->id}/register")
        ->assertCreated();

    $this->actingAs($admin, 'sanctum')
        ->postJson("/api/tournaments/{$tournament->id}/start")
        ->assertOk()
        ->assertJsonPath('data.status', 'running');

    // Arena stays open for new players while it is running
    $this->actingAs($players[2], 'sanctum')
        ->postJson("/api/tournaments/{$tournament->id}/register")
        ->assertCreated();

    $paired = $this->actingAs($players[0], 'sanctum')
        ->postJson("/api/tournaments/{$tournament->id}/pair")
        ->assertOk()
        ->assertJsonPath('data.waiting', false);

    $gameId = $paired->json('data.game_id');

    // The opponent receives the same pending game
    $this->actingAs($players[1], 'sanctum')
        ->postJson("/api/tournaments/{$tournament->id}/pair")
        ->assertOk()
        ->assertJsonPath('data.game_id', $gameId);

    // The third player waits while everyone else is busy
    $this->actingAs($players[2], 'sanctum')
        ->postJson("/api/tournaments/{$tournament->id}/pair")
        ->assertOk()
        ->assertJsonPath('data.waiting', true)
        ->assertJsonPath('data.game_id', null);

    $game = $tournament->games()->findOrFail($gameId);
    $winnerId = $game->white_player_id;

    app(GameSettlementService::class)->finish($game, 'white', 'capture_all');

    $tournament->refresh();

    expect($tournament->games()->where('status', 'finished')->count())->toBe(1)
        ->and($tournament->participants()->where('user_id', $winnerId)->value('score'))->toBe(2)
        ->and($tournament->participants()->where('user_id', $winnerId)->value('wins'))->toBe(1);

    $this->travel(61)->minutes();

    $this->getJson("/api/tournaments/{$tournament->id}")
        ->assertOk()
        ->assertJsonPath('data.status', 'finished');

    $winnerParticipant = $tournament->participants()->where('user_id', $winnerId)->first();

    expect($winnerParticipant->placement)->toBe(1)
        ->and($winnerParticipant->prize)->toBe(270)
        ->and(User::query()->find($winnerId)->wallet->balance)->toBe(500 - 100 + 270);
});

test('tournament creation rejects unsupported formats, invalid statuses and incompatible values', function () {
    $admin = User::factory()->admin()->create();

    $this->actingAs($admin, 'sanctum')
        ->postJson('/api/tournaments', tournamentPayload([
            'name' => 'Unsupported Format',
            'format' => 'round_robin',
        ]))
        ->assertUnprocessable()
        ->assertJsonValidationErrors('format');

    $this->actingAs($admin, 'sanctum')
        ->postJson('/api/tournaments', tournamentPayload([
            'name' => 'Invalid Status',
            'status' => 'running',
        ]))
        ->assertUnprocessable()
        ->assertJsonValidationErrors('status');

    $this->actingAs($admin, 'sanctum')
        ->postJson('/api/tournaments', tournamentPayload([
            'name' => 'Bad Bracket Size',
            'max_players' => 32,
        ]))
        ->assertUnprocessable()
        ->assertJsonValidationErrors('max_players');

    $this->actingAs($admin, 'sanctum')
        ->postJson('/api/tournaments', tournamentPayload([
            'name' => 'Too Many Payout Places',
            'payout_scheme' => [100, 0, 0, 0, 0, 0, 0, 0, 0],
        ]))
        ->assertUnprocessable()
        ->assertJsonValidationErrors('payout_scheme');

    $this->actingAs($admin, 'sanctum')
        ->postJson('/api/tournaments', tournamentPayload([
            'name' => 'Rating Range',
            'min_rating' => 1600,
            'max_rating' => 1400,
        ]))
        ->assertUnprocessable()
        ->assertJsonValidationErrors('min_rating');
});

test('tournament updates reject structural changes and invalid status transitions', function () {
    $admin = User::factory()->admin()->create();
    $player = User::factory()->create();
    $player->wallet()->create(['balance' => 500]);

    $tournament = Tournament::factory()->create([
        'created_by' => $admin->id,
        'status' => 'registration',
        'starts_at' => now()->addDay(),
    ]);

    $this->actingAs($player, 'sanctum')
        ->postJson("/api/tournaments/{$tournament->id}/register")
        ->assertCreated();

    $this->actingAs($admin, 'sanctum')
        ->patchJson("/api/tournaments/{$tournament->id}", [
            'format' => 'arena',
            'duration_minutes' => 60,
        ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('format');

    $this->actingAs($admin, 'sanctum')
        ->patchJson("/api/tournaments/{$tournament->id}", ['time_control' => 'rapid'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('time_control');

    $this->actingAs($admin, 'sanctum')
        ->patchJson("/api/tournaments/{$tournament->id}", ['status' => 'running'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('status');

    $this->actingAs($admin, 'sanctum')
        ->patchJson("/api/tournaments/{$tournament->id}", ['max_players' => 32])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('max_players');

    $running = Tournament::factory()->create([
        'created_by' => $admin->id,
        'status' => 'running',
        'starts_at' => now()->subHour(),
    ]);

    $this->actingAs($admin, 'sanctum')
        ->patchJson("/api/tournaments/{$running->id}", ['entry_fee' => 200])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('entry_fee');

    $this->actingAs($admin, 'sanctum')
        ->patchJson("/api/tournaments/{$running->id}", ['description' => 'Updated description'])
        ->assertOk()
        ->assertJsonPath('data.description', 'Updated description');
});

test('refunds and prize pool use the fee and rake stored for each participant', function () {
    PlatformSetting::current()->update(['tournament_rake_percent' => 10]);

    $admin = User::factory()->admin()->create();
    $first = User::factory()->create();
    $second = User::factory()->create();
    $first->wallet()->create(['balance' => 500]);
    $second->wallet()->create(['balance' => 500]);

    $tournament = Tournament::factory()->create([
        'created_by' => $admin->id,
        'entry_fee' => 100,
        'max_players' => 8,
        'status' => 'registration',
        'starts_at' => now()->addDay(),
        'payout_scheme' => [100],
    ]);

    $this->actingAs($first, 'sanctum')
        ->postJson("/api/tournaments/{$tournament->id}/register")
        ->assertCreated();

    $this->actingAs($admin, 'sanctum')
        ->patchJson("/api/tournaments/{$tournament->id}", ['entry_fee' => 200])
        ->assertOk();

    PlatformSetting::current()->update(['tournament_rake_percent' => 20]);

    $this->actingAs($second, 'sanctum')
        ->postJson("/api/tournaments/{$tournament->id}/register")
        ->assertCreated();

    $firstParticipant = $tournament->participants()->where('user_id', $first->id)->firstOrFail();
    $secondParticipant = $tournament->participants()->where('user_id', $second->id)->firstOrFail();

    expect((int) $firstParticipant->entry_fee_paid)->toBe(100)
        ->and((int) $firstParticipant->prize_pool_contribution)->toBe(90)
        ->and((int) $secondParticipant->entry_fee_paid)->toBe(200)
        ->and((int) $secondParticipant->prize_pool_contribution)->toBe(160)
        ->and((int) $tournament->fresh()->prize_pool)->toBe(250);

    $this->actingAs($second, 'sanctum')
        ->deleteJson("/api/tournaments/{$tournament->id}/register")
        ->assertNoContent();

    expect($second->wallet->fresh()->balance)->toBe(500)
        ->and((int) $tournament->fresh()->prize_pool)->toBe(90);

    $this->actingAs($admin, 'sanctum')
        ->patchJson("/api/tournaments/{$tournament->id}", ['entry_fee' => 300])
        ->assertOk();

    $this->actingAs($admin, 'sanctum')
        ->postJson("/api/tournaments/{$tournament->id}/cancel")
        ->assertOk()
        ->assertJsonPath('data.status', 'cancelled');

    expect($first->wallet->fresh()->balance)->toBe(500)
        ->and((int) $tournament->fresh()->prize_pool)->toBe(0);

    $this->actingAs($admin, 'sanctum')
        ->postJson("/api/tournaments/{$tournament->id}/cancel")
        ->assertUnprocessable();

    expect($first->wallet->fresh()->balance)->toBe(500)
        ->and($second->wallet->fresh()->balance)->toBe(500);
});

test('arenas auto-start with two participants, allow late registration and finalize when paired after expiry', function () {
    $admin = User::factory()->admin()->create();
    $first = User::factory()->create();
    $second = User::factory()->create();
    $first->wallet()->create(['balance' => 500]);
    $second->wallet()->create(['balance' => 500]);

    $arena = Tournament::factory()->create([
        'created_by' => $admin->id,
        'format' => 'arena',
        'duration_minutes' => 60,
        'time_control' => 'blitz',
        'entry_fee' => 100,
        'max_players' => 8,
        'status' => 'registration',
        'starts_at' => now()->subMinutes(10),
        'ends_at' => now()->addMinutes(50),
        'prize_pool' => 0,
        'payout_scheme' => [100],
    ]);

    $this->actingAs($first, 'sanctum')
        ->postJson("/api/tournaments/{$arena->id}/register")
        ->assertCreated();

    expect($arena->fresh()->status)->toBe('registration');

    $this->actingAs($second, 'sanctum')
        ->postJson("/api/tournaments/{$arena->id}/register")
        ->assertCreated();

    $arena->refresh();

    expect($arena->status)->toBe('running')
        ->and($arena->starts_at)->not->toBeNull()
        ->and($arena->ends_at)->not->toBeNull()
        ->and($arena->ends_at->isFuture())->toBeTrue();

    $paired = $this->actingAs($first, 'sanctum')
        ->postJson("/api/tournaments/{$arena->id}/pair")
        ->assertOk()
        ->assertJsonPath('data.waiting', false);

    $gameId = $paired->json('data.game_id');

    $this->travel(61)->minutes();

    $this->actingAs($first, 'sanctum')
        ->postJson("/api/tournaments/{$arena->id}/pair")
        ->assertUnprocessable();

    $arena->refresh();
    $winnerParticipant = $arena->participants()->where('user_id', $first->id)->firstOrFail();

    expect($arena->status)->toBe('finished')
        ->and((int) $winnerParticipant->placement)->toBe(1)
        ->and((int) $winnerParticipant->prize)->toBe(180)
        ->and($first->wallet->fresh()->balance)->toBe(580);

    $game = $arena->games()->findOrFail($gameId);

    expect($game->status)->toBe('aborted')
        ->and($game->result_reason)->toBe('tournament_ended')
        ->and($game->finished_at)->not->toBeNull();
});

test('cancelling an arena with an open game aborts it without double refunds', function () {
    $admin = User::factory()->admin()->create();
    $first = User::factory()->create();
    $second = User::factory()->create();
    $first->wallet()->create(['balance' => 500]);
    $second->wallet()->create(['balance' => 500]);

    $arena = Tournament::factory()->create([
        'created_by' => $admin->id,
        'format' => 'arena',
        'duration_minutes' => 60,
        'time_control' => 'blitz',
        'entry_fee' => 100,
        'max_players' => 8,
        'status' => 'registration',
        'starts_at' => now()->addHour(),
        'ends_at' => now()->addHours(2),
        'prize_pool' => 0,
        'payout_scheme' => [100],
    ]);

    $this->actingAs($first, 'sanctum')
        ->postJson("/api/tournaments/{$arena->id}/register")
        ->assertCreated();

    $this->actingAs($second, 'sanctum')
        ->postJson("/api/tournaments/{$arena->id}/register")
        ->assertCreated();

    $this->actingAs($admin, 'sanctum')
        ->postJson("/api/tournaments/{$arena->id}/start")
        ->assertOk()
        ->assertJsonPath('data.status', 'running');

    $paired = $this->actingAs($first, 'sanctum')
        ->postJson("/api/tournaments/{$arena->id}/pair")
        ->assertOk();

    $gameId = $paired->json('data.game_id');

    $this->actingAs($admin, 'sanctum')
        ->postJson("/api/tournaments/{$arena->id}/cancel")
        ->assertOk()
        ->assertJsonPath('data.status', 'cancelled');

    $game = $arena->games()->findOrFail($gameId);

    expect($game->status)->toBe('aborted')
        ->and($game->result_reason)->toBe('tournament_cancelled')
        ->and($game->finished_at)->not->toBeNull()
        ->and($first->wallet->fresh()->balance)->toBe(500)
        ->and($second->wallet->fresh()->balance)->toBe(500);

    $this->actingAs($admin, 'sanctum')
        ->postJson("/api/tournaments/{$arena->id}/cancel")
        ->assertUnprocessable();

    expect($first->wallet->fresh()->balance)->toBe(500)
        ->and($second->wallet->fresh()->balance)->toBe(500);

    config(['services.internal.token' => 'secret-token']);

    $this->withHeader('X-Internal-Token', 'secret-token')
        ->postJson("/api/internal/games/{$game->id}/finish", ['result' => 'white'])
        ->assertStatus(409);
});

test('aborted knockout games count as walkovers and prizes are rounded and paid once', function () {
    $admin = User::factory()->admin()->create();
    $players = collect([2000, 1900, 1800, 1700])->map(function (int $rating) {
        $player = User::factory()->create(['rating' => $rating]);
        $player->wallet()->create(['balance' => 500]);

        return $player;
    });

    $tournament = Tournament::factory()->create([
        'created_by' => $admin->id,
        'format' => 'single_elimination',
        'time_control' => 'blitz',
        'entry_fee' => 50,
        'max_players' => 8,
        'status' => 'registration',
        'starts_at' => now()->addDay(),
        'prize_pool' => 0,
        'payout_scheme' => [60, 25, 15],
    ]);

    foreach ($players as $player) {
        $this->actingAs($player, 'sanctum')
            ->postJson("/api/tournaments/{$tournament->id}/register")
            ->assertCreated();
    }

    expect((int) $tournament->fresh()->prize_pool)->toBe(180);

    $this->actingAs($admin, 'sanctum')
        ->postJson("/api/tournaments/{$tournament->id}/start")
        ->assertOk()
        ->assertJsonPath('data.status', 'running');

    $quarterFinals = $tournament->games()->where('round_number', 1)->orderBy('id')->get();
    $settlements = app(GameSettlementService::class);

    expect($quarterFinals)->toHaveCount(2);

    $settlements->abort($quarterFinals[0], 'first_move_timeout');

    expect($tournament->games()->where('round_number', 2)->count())->toBe(0);

    $settlements->abort($quarterFinals[1], 'connection_lost');

    $final = $tournament->games()->where('round_number', 2)->firstOrFail();

    expect($final->white_player_id)->toBe($players[3]->id)
        ->and($final->black_player_id)->toBe($players[1]->id)
        ->and($final->status)->toBe('pending');

    $settlements->finish($final, 'white', 'capture_all');
    $tournament->refresh();

    $places = $tournament->participants()->pluck('prize', 'user_id');

    expect($tournament->status)->toBe('finished')
        ->and((int) $places[$players[3]->id])->toBe(108)
        ->and((int) $places[$players[1]->id])->toBe(45)
        ->and((int) $places[$players[0]->id])->toBe(13)
        ->and((int) $places[$players[2]->id])->toBe(13)
        ->and($players[3]->wallet->fresh()->balance)->toBe(558)
        ->and($players[1]->wallet->fresh()->balance)->toBe(495)
        ->and($players[0]->wallet->fresh()->balance)->toBe(463)
        ->and($players[2]->wallet->fresh()->balance)->toBe(463);

    $settlements->finish($final->fresh(), 'white', 'capture_all');
    $settlements->abort($quarterFinals[0]->fresh(), 'first_move_timeout');
    app(TournamentService::class)->advance($tournament->fresh());

    expect($players[3]->wallet->fresh()->balance)->toBe(558)
        ->and($players[1]->wallet->fresh()->balance)->toBe(495)
        ->and($players[0]->wallet->fresh()->balance)->toBe(463)
        ->and($players[2]->wallet->fresh()->balance)->toBe(463);
});

test('a drawn knockout game creates a replay once and uses blitz after the first replay', function () {
    $admin = User::factory()->admin()->create();
    $players = User::factory()->count(4)->create();

    foreach ($players as $player) {
        $player->wallet()->create(['balance' => 500]);
    }

    $tournament = Tournament::factory()->create([
        'created_by' => $admin->id,
        'format' => 'single_elimination',
        'time_control' => 'rapid',
        'entry_fee' => 0,
        'max_players' => 8,
        'status' => 'registration',
        'starts_at' => now()->addDay(),
        'prize_pool' => 0,
        'payout_scheme' => [100],
    ]);

    foreach ($players as $player) {
        $this->actingAs($player, 'sanctum')
            ->postJson("/api/tournaments/{$tournament->id}/register")
            ->assertCreated();
    }

    $this->actingAs($admin, 'sanctum')
        ->postJson("/api/tournaments/{$tournament->id}/start")
        ->assertOk();

    $games = $tournament->games()->where('round_number', 1)->orderBy('id')->get();
    $firstGame = $games[0];
    $pairKey = fn ($game) => min($game->white_player_id, $game->black_player_id).'-'.max($game->white_player_id, $game->black_player_id);
    $pairGames = fn () => $tournament->games()->where('round_number', 1)->get()
        ->filter(fn ($game) => $pairKey($game) === $pairKey($firstGame))
        ->values();

    $settlements = app(GameSettlementService::class);
    $settlements->finish($firstGame, 'draw', 'agreement');

    expect($pairGames())->toHaveCount(2);

    $firstReplay = $pairGames()->last();

    expect($firstReplay->white_player_id)->toBe($firstGame->black_player_id)
        ->and($firstReplay->black_player_id)->toBe($firstGame->white_player_id)
        ->and($firstReplay->time_control)->toBe('rapid')
        ->and($firstReplay->status)->toBe('pending');

    app(TournamentService::class)->advance($tournament->fresh());

    expect($pairGames())->toHaveCount(2);

    $settlements->finish($firstReplay, 'draw', 'agreement');

    expect($pairGames())->toHaveCount(3);

    $secondReplay = $pairGames()->last();

    expect($secondReplay->time_control)->toBe('blitz')
        ->and($secondReplay->status)->toBe('pending');

    app(TournamentService::class)->advance($tournament->fresh());

    expect($pairGames())->toHaveCount(3);

    $settlements->finish($secondReplay, 'white', 'capture_all');

    expect($pairGames()->last()->status)->toBe('finished')
        ->and($tournament->games()->where('round_number', 2)->count())->toBe(0);

    $settlements->finish($games[1], 'white', 'capture_all');

    expect($tournament->games()->where('round_number', 2)->count())->toBe(1);
});
