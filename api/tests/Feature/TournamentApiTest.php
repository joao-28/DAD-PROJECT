<?php

use App\Models\Tournament;
use App\Models\TournamentParticipant;
use App\Models\User;
use App\Services\GameSettlementService;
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
