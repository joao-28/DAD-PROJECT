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

test('a rated game charges both players the entry fee and advertises the prize', function () {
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
        ->assertJsonPath('data.is_public', true)
        ->assertJsonPath('data.entry_fee', 50)
        ->assertJsonPath('data.prize', 90);

    expect($white->wallet->fresh()->balance)->toBe(450)
        ->and($black->wallet->fresh()->balance)->toBe(450);
});

test('a rated game is rejected when a player cannot pay the entry fee', function () {
    $white = User::factory()->create();
    $black = User::factory()->create();

    $white->wallet()->create(['balance' => 500]);
    $black->wallet()->create(['balance' => 20]);

    $this->actingAs($white, 'sanctum')
        ->postJson('/api/games', [
            'opponent_id' => $black->id,
            'time_control' => 'blitz',
            'is_rated' => true,
        ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('balance');

    expect(Game::query()->count())->toBe(0)
        ->and($white->wallet->fresh()->balance)->toBe(500)
        ->and($black->wallet->fresh()->balance)->toBe(20);
});

test('a ranked game is always public even when a private table is requested', function () {
    $white = User::factory()->create();
    $black = User::factory()->create();

    $white->wallet()->create(['balance' => 500]);
    $black->wallet()->create(['balance' => 500]);

    $this->actingAs($white, 'sanctum')
        ->postJson('/api/games', [
            'opponent_id' => $black->id,
            'time_control' => 'rapid',
            'is_rated' => true,
            'is_public' => false,
        ])
        ->assertCreated()
        ->assertJsonPath('data.is_public', true);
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

test('a ranked draw refunds the entry fee to both players', function () {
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

    expect($white->wallet->fresh()->balance)->toBe(600)
        ->and($black->wallet->fresh()->balance)->toBe(600)
        ->and($game->fresh()->winner_id)->toBeNull();

    $this->actingAs($white, 'sanctum')
        ->postJson("/api/games/{$game->id}/actions", ['action' => 'accept_draw'])
        ->assertUnprocessable();

    expect($white->wallet->fresh()->balance)->toBe(600)
        ->and($black->wallet->fresh()->balance)->toBe(600);
});

test('a ranked win pays the prize to the winner only', function () {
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
        ->and($black->wallet->fresh()->balance)->toBe(700);
});

test('aborting a ranked game refunds both entry fees', function () {
    $white = User::factory()->create();
    $black = User::factory()->create();

    $white->wallet()->create(['balance' => 500]);
    $black->wallet()->create(['balance' => 500]);

    $game = Game::factory()->rated()->create([
        'white_player_id' => $white->id,
        'black_player_id' => $black->id,
        'status' => 'pending',
        'entry_fee' => 100,
        'prize' => 200,
    ]);

    $this->actingAs($white, 'sanctum')
        ->postJson("/api/games/{$game->id}/actions", ['action' => 'abort'])
        ->assertOk()
        ->assertJsonPath('data.status', 'aborted');

    expect($white->wallet->fresh()->balance)->toBe(600)
        ->and($black->wallet->fresh()->balance)->toBe(600);
});
