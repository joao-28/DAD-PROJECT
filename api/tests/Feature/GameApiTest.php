<?php

use App\Models\Game;
use App\Models\Move;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

test('a player creates a casual game with the requested color', function () {
    $white = User::factory()->create();
    $black = User::factory()->create();

    $this->actingAs($white, 'sanctum')
        ->postJson('/api/games', [
            'opponent_id' => $black->id,
            'time_control' => 'blitz',
            'preferred_color' => 'white',
        ])
        ->assertCreated()
        ->assertJsonPath('data.status', 'pending')
        ->assertJsonPath('data.white_player.id', $white->id)
        ->assertJsonPath('data.black_player.id', $black->id);

    expect(Game::query()->count())->toBe(1);
});

test('a rated game is free to play and does not charge the wallets', function () {
    $white = User::factory()->create();
    $black = User::factory()->create();

    $white->wallet()->create(['balance' => 500]);
    $black->wallet()->create(['balance' => 500]);

    $this->actingAs($white, 'sanctum')
        ->postJson('/api/games', [
            'opponent_id' => $black->id,
            'time_control' => 'rapid',
            'preferred_color' => 'white',
            'is_rated' => true,
        ])
        ->assertCreated()
        ->assertJsonPath('data.is_rated', true)
        ->assertJsonPath('data.entry_fee', 0)
        ->assertJsonPath('data.prize', 0);

    expect($white->wallet->fresh()->balance)->toBe(500)
        ->and($black->wallet->fresh()->balance)->toBe(500);
});

test('a rated game does not require a wallet balance', function () {
    $white = User::factory()->create();
    $black = User::factory()->create();

    $white->wallet()->create(['balance' => 0]);
    $black->wallet()->create(['balance' => 0]);

    $this->actingAs($white, 'sanctum')
        ->postJson('/api/games', [
            'opponent_id' => $black->id,
            'time_control' => 'blitz',
            'is_rated' => true,
        ])
        ->assertCreated()
        ->assertJsonPath('data.entry_fee', 0)
        ->assertJsonPath('data.prize', 0);

    expect(Game::query()->count())->toBe(1);
});

test('a private game is hidden from other players but visible to admins', function () {
    $game = Game::factory()->private()->create();
    $other = User::factory()->create();

    $this->actingAs($other, 'sanctum')
        ->getJson("/api/games/{$game->id}")
        ->assertForbidden();

    $admin = User::factory()->admin()->create();

    $this->actingAs($admin, 'sanctum')
        ->getJson("/api/games/{$game->id}")
        ->assertOk();
});

test('players alternate moves and the game starts on the first move', function () {
    $white = User::factory()->create();
    $black = User::factory()->create();

    $game = Game::factory()->create([
        'white_player_id' => $white->id,
        'black_player_id' => $black->id,
        'status' => 'in_progress',
        'started_at' => now(),
    ]);

    $this->actingAs($white, 'sanctum')
        ->postJson("/api/games/{$game->id}/moves", ['from' => 'd3', 'to' => 'c4'])
        ->assertCreated()
        ->assertJsonPath('data.number', 1)
        ->assertJsonPath('data.from', 'd3')
        ->assertJsonPath('data.to', 'c4');

    $this->actingAs($white, 'sanctum')
        ->postJson("/api/games/{$game->id}/moves", ['from' => 'f3', 'to' => 'e4'])
        ->assertUnprocessable();

    $this->actingAs($black, 'sanctum')
        ->postJson("/api/games/{$game->id}/moves", ['from' => 'e6', 'to' => 'f5'])
        ->assertCreated()
        ->assertJsonPath('data.number', 2);

    expect(Move::query()->where('game_id', $game->id)->count())->toBe(2)
        ->and($game->fresh()->status)->toBe('in_progress');
});

test('resigning ends the game in favour of the opponent', function () {
    $white = User::factory()->create();
    $black = User::factory()->create();

    $game = Game::factory()->create([
        'white_player_id' => $white->id,
        'black_player_id' => $black->id,
        'status' => 'in_progress',
        'started_at' => now(),
    ]);

    $this->actingAs($white, 'sanctum')
        ->postJson("/api/games/{$game->id}/actions", ['action' => 'resign'])
        ->assertOk()
        ->assertJsonPath('data.status', 'finished')
        ->assertJsonPath('data.result', 'black')
        ->assertJsonPath('data.result_reason', 'resign')
        ->assertJsonPath('data.winner.id', $black->id);
});

test('a ranked draw only updates the rating and does not move money', function () {
    $white = User::factory()->create();
    $black = User::factory()->create();

    $white->wallet()->create(['balance' => 500]);
    $black->wallet()->create(['balance' => 500]);

    $game = Game::factory()->rated()->create([
        'white_player_id' => $white->id,
        'black_player_id' => $black->id,
        'status' => 'in_progress',
        'started_at' => now(),
        'entry_fee' => 100,
        'prize' => 200,
    ]);

    $this->actingAs($white, 'sanctum')
        ->postJson("/api/games/{$game->id}/actions", ['action' => 'accept_draw'])
        ->assertOk()
        ->assertJsonPath('data.result', 'draw');

    expect($white->wallet->fresh()->balance)->toBe(500)
        ->and($black->wallet->fresh()->balance)->toBe(500)
        ->and($game->fresh()->winner_id)->toBeNull();
});

test('a ranked win does not pay a coin prize', function () {
    $white = User::factory()->create();
    $black = User::factory()->create();

    $white->wallet()->create(['balance' => 500]);
    $black->wallet()->create(['balance' => 500]);

    $game = Game::factory()->rated()->create([
        'white_player_id' => $white->id,
        'black_player_id' => $black->id,
        'status' => 'in_progress',
        'started_at' => now(),
        'entry_fee' => 100,
        'prize' => 200,
    ]);

    $this->actingAs($white, 'sanctum')
        ->postJson("/api/games/{$game->id}/actions", ['action' => 'resign'])
        ->assertOk()
        ->assertJsonPath('data.winner.id', $black->id);

    expect($white->wallet->fresh()->balance)->toBe(500)
        ->and($black->wallet->fresh()->balance)->toBe(500);
});
