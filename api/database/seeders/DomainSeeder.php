<?php

namespace Database\Seeders;

use App\Models\Game;
use App\Models\Move;
use App\Models\PlatformSetting;
use App\Models\RatingHistory;
use App\Models\Tournament;
use App\Models\TournamentParticipant;
use App\Models\User;
use App\Models\Wallet;
use App\Services\WalletService;
use Illuminate\Database\Seeder;
use Illuminate\Support\Collection;

/**
 * Realistic demo data for the final delivery: wallets, tournaments, games with
 * moves, rating history and a consistent financial ledger.
 *
 * The seeder is explicit (no factories/Faker) because the production image is
 * built with --no-dev. It is also idempotent: it does nothing once games exist.
 */
class DomainSeeder extends Seeder
{
    /**
     * A short, legal-looking opening reused by the demo games. Moves alternate
     * between white and black in the same order as the platform plays them.
     *
     * @var array<int, array{0: string, 1: string}>
     */
    private const OPENING = [
        ['d3', 'c4'],
        ['e6', 'f5'],
        ['f3', 'e4'],
        ['g6', 'h5'],
        ['b3', 'a4'],
        ['c6', 'd5'],
        ['h3', 'g4'],
        ['a6', 'b5'],
    ];

    private WalletService $wallets;

    public function run(): void
    {
        $this->wallets = app(WalletService::class);

        PlatformSetting::current();

        if (Game::query()->exists()) {
            return;
        }

        $users = User::query()->orderBy('id')->get();

        if ($users->count() < 4) {
            return;
        }

        $this->seedWallets($users);

        $players = $users->where('role', 'player')->values();

        if ($players->count() < 8) {
            return;
        }

        $admin = $users->firstWhere('role', 'admin') ?? $users->first();

        $this->seedTournaments($players, $admin);
        $this->seedCasualGames($players);
    }

    /**
     * @param  Collection<int, User>  $users
     */
    private function seedWallets($users): void
    {
        foreach ($users as $user) {
            $wallet = Wallet::query()->firstOrCreate(
                ['user_id' => $user->id],
                ['balance' => 0],
            );

            if (! $wallet->wasRecentlyCreated) {
                continue;
            }

            $this->wallets->credit(
                $user,
                1000,
                'deposit',
                'Initial demo deposit',
                ['eur' => 10, 'fee_percent' => 10],
            );
        }
    }

    /**
     * @param  Collection<int, User>  $players
     */
    private function seedTournaments($players, User $admin): void
    {
        $finished = Tournament::query()->create([
            'name' => 'Blitz Cup #1',
            'description' => 'First official blitz cup of the season.',
            'format' => 'single_elimination',
            'time_control' => 'blitz',
            'min_rating' => null,
            'max_rating' => null,
            'entry_fee' => 100,
            'max_players' => 8,
            'status' => 'finished',
            'starts_at' => now()->subWeek(),
            'prize_pool' => 0,
            'payout_scheme' => [60, 25, 15],
            'created_by' => $admin->id,
        ]);

        $this->seedFinishedTournament($finished, $players);

        $open = Tournament::query()->create([
            'name' => 'Rapid Open',
            'description' => 'Open rapid tournament for every rating.',
            'format' => 'single_elimination',
            'time_control' => 'rapid',
            'min_rating' => null,
            'max_rating' => null,
            'entry_fee' => 100,
            'max_players' => 16,
            'status' => 'registration',
            'starts_at' => now()->addDays(5),
            'prize_pool' => 0,
            'payout_scheme' => [50, 30, 20],
            'created_by' => $admin->id,
        ]);

        foreach ($players->take(4) as $index => $player) {
            $this->registerPlayer($open, $player, $index + 1);
        }

        $running = Tournament::query()->create([
            'name' => 'Weekend Blitz',
            'description' => 'Weekly blitz bracket, already running.',
            'format' => 'single_elimination',
            'time_control' => 'blitz',
            'min_rating' => null,
            'max_rating' => null,
            'entry_fee' => 100,
            'max_players' => 8,
            'status' => 'running',
            'starts_at' => now()->subDay(),
            'prize_pool' => 0,
            'payout_scheme' => [60, 25, 15],
            'created_by' => $admin->id,
        ]);

        foreach ($players->take(8) as $index => $player) {
            $this->registerPlayer($running, $player, $index + 1);
        }

        $quarterPairs = [[0, 7], [3, 4], [1, 6], [2, 5]];
        $quarterWinners = [];

        foreach ($quarterPairs as [$winnerIndex, $loserIndex]) {
            $this->createGame(
                $players[$winnerIndex],
                $players[$loserIndex],
                'white',
                'blitz',
                true,
                $running,
                1,
                'quarter_final',
            );

            $quarterWinners[] = $winnerIndex;
        }

        foreach (array_chunk($quarterWinners, 2) as [$firstIndex, $secondIndex]) {
            $this->createPendingGame(
                $running,
                $players[$firstIndex],
                $players[$secondIndex],
                2,
                'semi_final',
            );
        }

        Tournament::query()->create([
            'name' => 'Classical Masters',
            'description' => 'Draft of the classical tournament. Registration opens soon.',
            'format' => 'groups_playoff',
            'time_control' => 'classical',
            'min_rating' => 1200,
            'max_rating' => 1600,
            'entry_fee' => 200,
            'max_players' => 16,
            'status' => 'draft',
            'starts_at' => now()->addMonth(),
            'prize_pool' => 0,
            'payout_scheme' => [40, 25, 15, 10, 10],
            'created_by' => $admin->id,
        ]);
    }

    /**
     * @param  Collection<int, User>  $players
     */
    private function seedFinishedTournament(Tournament $tournament, $players): void
    {
        $participants = $players->take(8)->values();

        foreach ($participants as $index => $player) {
            $this->registerPlayer($tournament, $player, $index + 1);
        }

        $bracket = [
            0 => [0, 7],
            1 => [3, 4],
            2 => [1, 6],
            3 => [2, 5],
        ];

        $quarterWinners = [];

        foreach ($bracket as $pair) {
            [$winnerIndex, $loserIndex] = $pair;
            $this->createGame(
                $participants[$winnerIndex],
                $participants[$loserIndex],
                'white',
                'blitz',
                true,
                $tournament,
                1,
                'quarter_final',
            );

            $quarterWinners[] = $winnerIndex;
        }

        $semiWinners = [];

        foreach (array_chunk($quarterWinners, 2) as $pair) {
            [$winnerIndex, $loserIndex] = $pair;
            $this->createGame(
                $participants[$winnerIndex],
                $participants[$loserIndex],
                'white',
                'blitz',
                true,
                $tournament,
                2,
                'semi_final',
            );

            $semiWinners[] = $winnerIndex;
        }

        $this->createGame(
            $participants[$semiWinners[0]],
            $participants[$semiWinners[1]],
            'white',
            'blitz',
            true,
            $tournament,
            3,
            'final',
        );

        $placements = [1, 2, 3, 4, 5, 6, 7, 8];
        $prizes = [432, 180, 108, 0, 0, 0, 0, 0];

        foreach ($participants as $index => $player) {
            $tournament->participants()
                ->where('user_id', $player->id)
                ->update([
                    'status' => 'finished',
                    'placement' => $placements[$index],
                    'prize' => $prizes[$index],
                ]);

            if ($prizes[$index] > 0) {
                $this->wallets->credit(
                    $player,
                    $prizes[$index],
                    'prize',
                    'Tournament prize: '.$tournament->name,
                    ['tournament_id' => $tournament->id],
                );
            }
        }

        $tournament->update(['status' => 'finished']);
    }

    private function registerPlayer(Tournament $tournament, User $player, int $seed): void
    {
        $entryFee = (int) $tournament->entry_fee;

        if ($entryFee > 0) {
            $this->wallets->debit(
                $player,
                $entryFee,
                'entry_fee',
                'Tournament entry fee: '.$tournament->name,
                ['tournament_id' => $tournament->id],
            );
        }

        $rake = (float) PlatformSetting::current()->tournament_rake_percent;
        $netContribution = (int) floor($entryFee * (100 - $rake) / 100);

        TournamentParticipant::query()->create([
            'tournament_id' => $tournament->id,
            'user_id' => $player->id,
            'seed' => $seed,
            'status' => $tournament->status === 'finished' ? 'finished' : 'registered',
            'prize' => 0,
            'entry_fee_paid' => $entryFee,
            'prize_pool_contribution' => $netContribution,
            'registered_at' => now()->subDays(3),
        ]);

        $tournament->increment('prize_pool', $netContribution);
    }

    private function createPendingGame(
        Tournament $tournament,
        User $white,
        User $black,
        int $round,
        string $stage,
    ): Game {
        return Game::query()->create([
            'white_player_id' => $white->id,
            'black_player_id' => $black->id,
            'winner_id' => null,
            'tournament_id' => $tournament->id,
            'stage' => $stage,
            'round_number' => $round,
            'time_control' => $tournament->time_control,
            'status' => 'pending',
            'result' => null,
            'is_rated' => true,
            'is_public' => true,
            'entry_fee' => 0,
            'prize' => 0,
        ]);
    }

    /**
     * @param  Collection<int, User>  $players
     */
    private function seedCasualGames($players): void
    {
        $results = ['white', 'black', 'draw', 'white', 'white', 'black', 'draw', 'white', 'black', 'white', 'draw', 'white'];
        $times = ['blitz', 'rapid', 'classical'];

        foreach ($results as $index => $result) {
            $white = $players[$index % $players->count()];
            $black = $players[($index + 3) % $players->count()];

            $this->createGame(
                $white,
                $black,
                $result,
                $times[$index % 3],
                $index < 8,
            );
        }
    }

    private function createGame(
        User $white,
        User $black,
        string $result,
        string $timeControl,
        bool $rated,
        ?Tournament $tournament = null,
        ?int $round = null,
        ?string $stage = null,
    ): Game {
        $winnerId = match ($result) {
            'white' => $white->id,
            'black' => $black->id,
            default => null,
        };

        $game = Game::query()->create([
            'white_player_id' => $white->id,
            'black_player_id' => $black->id,
            'winner_id' => $winnerId,
            'tournament_id' => $tournament?->id,
            'stage' => $stage,
            'round_number' => $round,
            'time_control' => $timeControl,
            'status' => 'finished',
            'result' => $result,
            'result_reason' => $result === 'draw' ? 'agreement' : 'capture_all',
            'is_rated' => $rated,
            'is_public' => true,
            'entry_fee' => 0,
            'prize' => 0,
            'started_at' => now()->subMinutes(20),
            'finished_at' => now()->subMinutes(5),
        ]);

        foreach (self::OPENING as $index => [$from, $to]) {
            $isWhiteMove = $index % 2 === 0;

            Move::query()->create([
                'game_id' => $game->id,
                'player_id' => $isWhiteMove ? $white->id : $black->id,
                'number' => $index + 1,
                'from_square' => $from,
                'to_square' => $to,
                'path' => null,
                'captured_squares' => null,
                'is_promotion' => false,
            ]);
        }

        if ($rated) {
            $this->applyRating($game, $white, $black, $result);
        }

        return $game;
    }

    private function applyRating(Game $game, User $white, User $black, string $result): void
    {
        $whiteDelta = match ($result) {
            'white' => 12,
            'black' => -8,
            default => 0,
        };
        $blackDelta = match ($result) {
            'black' => 12,
            'white' => -8,
            default => 0,
        };

        $format = User::normalizeRatingFormat((string) $game->time_control);
        $whiteBefore = (int) $white->rating;
        $blackBefore = (int) $black->rating;
        $whiteDeviation = (int) $white->rating_deviation;
        $blackDeviation = (int) $black->rating_deviation;
        $whiteFormatBefore = $white->ratingForFormat($format);
        $blackFormatBefore = $black->ratingForFormat($format);
        $whiteFormatAfter = max(100, $whiteFormatBefore + $whiteDelta);
        $blackFormatAfter = max(100, $blackFormatBefore + $blackDelta);
        $whiteDeviationAfter = max(30, $whiteDeviation - 4);
        $blackDeviationAfter = max(30, $blackDeviation - 4);

        RatingHistory::query()->create([
            'user_id' => $white->id,
            'game_id' => $game->id,
            'format' => $format,
            'rating_before' => $whiteFormatBefore,
            'rating_after' => $whiteFormatAfter,
            'rating_deviation_before' => $whiteDeviation,
            'rating_deviation_after' => $whiteDeviationAfter,
            'volatility_before' => $white->rating_volatility,
            'volatility_after' => $white->rating_volatility,
        ]);

        RatingHistory::query()->create([
            'user_id' => $black->id,
            'game_id' => $game->id,
            'format' => $format,
            'rating_before' => $blackFormatBefore,
            'rating_after' => $blackFormatAfter,
            'rating_deviation_before' => $blackDeviation,
            'rating_deviation_after' => $blackDeviationAfter,
            'volatility_before' => $black->rating_volatility,
            'volatility_after' => $black->rating_volatility,
        ]);

        $white->update([
            'rating' => max(100, $whiteBefore + $whiteDelta),
            'rating_deviation' => $whiteDeviationAfter,
            'rating_'.$format => $whiteFormatAfter,
            'rating_'.$format.'_deviation' => $whiteDeviationAfter,
        ]);

        $black->update([
            'rating' => max(100, $blackBefore + $blackDelta),
            'rating_deviation' => $blackDeviationAfter,
            'rating_'.$format => $blackFormatAfter,
            'rating_'.$format.'_deviation' => $blackDeviationAfter,
        ]);
    }
}
