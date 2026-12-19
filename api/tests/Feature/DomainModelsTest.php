<?php

use App\Models\Game;
use App\Models\Move;
use App\Models\PlatformSetting;
use App\Models\RatingHistory;
use App\Models\Tournament;
use App\Models\TournamentParticipant;
use App\Models\User;
use App\Models\Wallet;
use App\Models\WalletTransaction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;

uses(RefreshDatabase::class);

test('a game stores players, moves and casts its flags', function () {
    $white = User::factory()->create();
    $black = User::factory()->create();

    $game = Game::create([
        'white_player_id' => $white->id,
        'black_player_id' => $black->id,
        'time_control' => 'blitz',
        'status' => 'in_progress',
        'is_rated' => true,
        'is_public' => true,
    ]);

    Move::create([
        'game_id' => $game->id,
        'player_id' => $white->id,
        'number' => 1,
        'from_square' => 'c3',
        'to_square' => 'd4',
        'captured_squares' => [],
    ]);

    expect($game->whitePlayer->is($white))->toBeTrue()
        ->and($game->blackPlayer->is($black))->toBeTrue()
        ->and($game->moves)->toHaveCount(1)
        ->and($game->is_rated)->toBeTrue();
});

test('a tournament stores participants and payout scheme', function () {
    $admin = User::factory()->create(['role' => 'admin']);
    $player = User::factory()->create();

    $tournament = Tournament::create([
        'name' => 'Blitz Cup',
        'format' => 'single_elimination',
        'time_control' => 'blitz',
        'entry_fee' => 100,
        'max_players' => 8,
        'status' => 'registration',
        'starts_at' => now()->addDay(),
        'payout_scheme' => [60, 25, 15],
        'created_by' => $admin->id,
    ]);

    TournamentParticipant::create([
        'tournament_id' => $tournament->id,
        'user_id' => $player->id,
        'status' => 'registered',
        'registered_at' => now(),
    ]);

    expect($tournament->creator->is($admin))->toBeTrue()
        ->and($tournament->participants)->toHaveCount(1)
        ->and($tournament->payout_scheme)->toBe([60, 25, 15]);
});

test('wallet transactions and rating history keep an audit trail', function () {
    $user = User::factory()->create();
    $opponent = User::factory()->create();
    $wallet = Wallet::create(['user_id' => $user->id, 'balance' => 500]);

    $transaction = WalletTransaction::create([
        'wallet_id' => $wallet->id,
        'user_id' => $user->id,
        'type' => 'deposit',
        'direction' => 'credit',
        'amount' => 500,
        'balance_after' => 500,
        'status' => 'completed',
    ]);

    $game = Game::create([
        'white_player_id' => $user->id,
        'black_player_id' => $opponent->id,
        'time_control' => 'rapid',
        'status' => 'finished',
        'result' => 'white',
    ]);

    $rating = RatingHistory::create([
        'user_id' => $user->id,
        'game_id' => $game->id,
        'rating_before' => 1300,
        'rating_after' => 1320,
        'rating_deviation_before' => 350,
        'rating_deviation_after' => 330,
        'volatility_before' => 0.06,
        'volatility_after' => 0.06,
    ]);

    expect($wallet->transactions)->toHaveCount(1)
        ->and($transaction->amount)->toBe(500)
        ->and($rating->rating_after)->toBe(1320)
        ->and($rating->volatility_after)->toEqualWithDelta(0.06, 0.000001);
});

test('platform settings expose the currency defaults', function () {
    $settings = PlatformSetting::current();

    expect($settings->currency_name)->toBe('Dama')
        ->and($settings->eur_to_coins_rate)->toBe(100)
        ->and($settings->payment_fee_percent)->toEqualWithDelta(10.0, 0.001);
});

test('the database seeder creates an administrator account', function () {
    $this->seed();

    $admin = User::where('email', 'test@example.com')->first();

    expect($admin)->not->toBeNull()
        ->and($admin->role)->toBe('admin')
        ->and(Hash::check('admin', $admin->password))->toBeTrue();
});
