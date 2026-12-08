<?php

use App\Models\Tournament;
use App\Models\TournamentParticipant;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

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
