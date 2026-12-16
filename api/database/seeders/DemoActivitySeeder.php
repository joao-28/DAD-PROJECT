<?php

namespace Database\Seeders;

use App\Models\Game;
use App\Models\Move;
use App\Models\RatingHistory;
use App\Models\User;
use App\Models\Wallet;
use App\Services\WalletService;
use Illuminate\Database\Seeder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Adds a wider, older player base so the public ladder and statistics look like
 * a platform that has been running for a few years. The data is generated
 * deterministically and is idempotent: demo accounts receive their history and
 * games only once.
 */
class DemoActivitySeeder extends Seeder
{
    /**
     * @var array<int, array{
     *     name: string,
     *     email: string,
     *     ratings: array{blitz: int, rapid: int, classical: int},
     *     deviations: array{blitz: int, rapid: int, classical: int},
     *     histories: array{blitz: int, rapid: int, classical: int},
     *     games: int,
     *     active_days: int
     * }>
     */
    private const PLAYERS = [
        [
            'name' => 'Miguel Torres',
            'email' => 'miguel.torres@example.com',
            'ratings' => ['blitz' => 1942, 'rapid' => 1765, 'classical' => 1510],
            'deviations' => ['blitz' => 58, 'rapid' => 74, 'classical' => 96],
            'histories' => ['blitz' => 28, 'rapid' => 16, 'classical' => 6],
            'games' => 64,
            'active_days' => 980,
        ],
        [
            'name' => 'Sofia Mendes',
            'email' => 'sofia.mendes@example.com',
            'ratings' => ['blitz' => 1320, 'rapid' => 1688, 'classical' => 1805],
            'deviations' => ['blitz' => 120, 'rapid' => 66, 'classical' => 52],
            'histories' => ['blitz' => 12, 'rapid' => 30, 'classical' => 24],
            'games' => 78,
            'active_days' => 1240,
        ],
        [
            'name' => 'Rui Campos',
            'email' => 'rui.campos@example.com',
            'ratings' => ['blitz' => 1015, 'rapid' => 1180, 'classical' => 1295],
            'deviations' => ['blitz' => 210, 'rapid' => 150, 'classical' => 128],
            'histories' => ['blitz' => 8, 'rapid' => 12, 'classical' => 9],
            'games' => 34,
            'active_days' => 520,
        ],
        [
            'name' => 'Beatriz Lopes',
            'email' => 'beatriz.lopes@example.com',
            'ratings' => ['blitz' => 1702, 'rapid' => 1588, 'classical' => 1390],
            'deviations' => ['blitz' => 70, 'rapid' => 84, 'classical' => 105],
            'histories' => ['blitz' => 22, 'rapid' => 18, 'classical' => 8],
            'games' => 60,
            'active_days' => 760,
        ],
        [
            'name' => 'Tiago Nunes',
            'email' => 'tiago.nunes@example.com',
            'ratings' => ['blitz' => 840, 'rapid' => 915, 'classical' => 1020],
            'deviations' => ['blitz' => 240, 'rapid' => 220, 'classical' => 190],
            'histories' => ['blitz' => 6, 'rapid' => 10, 'classical' => 4],
            'games' => 23,
            'active_days' => 260,
        ],
        [
            'name' => 'Marta Ribeiro',
            'email' => 'marta.ribeiro@example.com',
            'ratings' => ['blitz' => 1460, 'rapid' => 1505, 'classical' => 1620],
            'deviations' => ['blitz' => 95, 'rapid' => 88, 'classical' => 77],
            'histories' => ['blitz' => 18, 'rapid' => 22, 'classical' => 14],
            'games' => 61,
            'active_days' => 890,
        ],
        [
            'name' => 'Andre Moreira',
            'email' => 'andre.moreira@example.com',
            'ratings' => ['blitz' => 2115, 'rapid' => 1980, 'classical' => 1720],
            'deviations' => ['blitz' => 42, 'rapid' => 50, 'classical' => 65],
            'histories' => ['blitz' => 36, 'rapid' => 24, 'classical' => 12],
            'games' => 90,
            'active_days' => 1420,
        ],
        [
            'name' => 'Catarina Sousa',
            'email' => 'catarina.sousa@example.com',
            'ratings' => ['blitz' => 1180, 'rapid' => 1265, 'classical' => 1110],
            'deviations' => ['blitz' => 160, 'rapid' => 140, 'classical' => 175],
            'histories' => ['blitz' => 10, 'rapid' => 14, 'classical' => 8],
            'games' => 40,
            'active_days' => 430,
        ],
        [
            'name' => 'Nuno Teixeira',
            'email' => 'nuno.teixeira@example.com',
            'ratings' => ['blitz' => 1625, 'rapid' => 1440, 'classical' => 1355],
            'deviations' => ['blitz' => 82, 'rapid' => 102, 'classical' => 112],
            'histories' => ['blitz' => 14, 'rapid' => 10, 'classical' => 6],
            'games' => 39,
            'active_days' => 650,
        ],
        [
            'name' => 'Lara Correia',
            'email' => 'lara.correia@example.com',
            'ratings' => ['blitz' => 995, 'rapid' => 1075, 'classical' => 1210],
            'deviations' => ['blitz' => 195, 'rapid' => 172, 'classical' => 145],
            'histories' => ['blitz' => 5, 'rapid' => 8, 'classical' => 11],
            'games' => 27,
            'active_days' => 340,
        ],
        [
            'name' => 'Goncalo Rocha',
            'email' => 'goncalo.rocha@example.com',
            'ratings' => ['blitz' => 1790, 'rapid' => 1860, 'classical' => 1915],
            'deviations' => ['blitz' => 61, 'rapid' => 48, 'classical' => 40],
            'histories' => ['blitz' => 25, 'rapid' => 32, 'classical' => 28],
            'games' => 100,
            'active_days' => 1350,
        ],
        [
            'name' => 'Ines Faria',
            'email' => 'ines.faria@example.com',
            'ratings' => ['blitz' => 1255, 'rapid' => 1315, 'classical' => 1480],
            'deviations' => ['blitz' => 138, 'rapid' => 125, 'classical' => 100],
            'histories' => ['blitz' => 9, 'rapid' => 12, 'classical' => 15],
            'games' => 44,
            'active_days' => 580,
        ],
        [
            'name' => 'Pedro Antunes',
            'email' => 'pedro.antunes@example.com',
            'ratings' => ['blitz' => 1540, 'rapid' => 1420, 'classical' => 1280],
            'deviations' => ['blitz' => 90, 'rapid' => 108, 'classical' => 132],
            'histories' => ['blitz' => 16, 'rapid' => 12, 'classical' => 5],
            'games' => 45,
            'active_days' => 720,
        ],
        [
            'name' => 'Helena Castro',
            'email' => 'helena.castro@example.com',
            'ratings' => ['blitz' => 875, 'rapid' => 940, 'classical' => 855],
            'deviations' => ['blitz' => 230, 'rapid' => 205, 'classical' => 245],
            'histories' => ['blitz' => 3, 'rapid' => 5, 'classical' => 7],
            'games' => 18,
            'active_days' => 150,
        ],
        [
            'name' => 'Vasco Matos',
            'email' => 'vasco.matos@example.com',
            'ratings' => ['blitz' => 1360, 'rapid' => 1498, 'classical' => 1575],
            'deviations' => ['blitz' => 115, 'rapid' => 91, 'classical' => 79],
            'histories' => ['blitz' => 11, 'rapid' => 14, 'classical' => 10],
            'games' => 46,
            'active_days' => 810,
        ],
    ];

    /**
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

    public function run(): void
    {
        $wallets = app(WalletService::class);
        $players = collect();

        foreach (self::PLAYERS as $index => $profile) {
            $user = User::query()->firstOrCreate(
                ['email' => $profile['email']],
                ['name' => $profile['name'], 'password' => 'password', 'role' => 'player'],
            );

            if ($user->wasRecentlyCreated) {
                $joinedAt = now()->subDays($profile['active_days'] + 30 + $index * 11);

                User::query()->whereKey($user->id)->update([
                    'created_at' => $joinedAt,
                    'updated_at' => $joinedAt,
                ]);
            }

            $wallet = Wallet::query()->firstOrCreate(
                ['user_id' => $user->id],
                ['balance' => 0],
            );

            if ($wallet->wasRecentlyCreated) {
                $amount = 900 + ($index * 173) % 1600;

                $wallets->credit($user, $amount, 'deposit', 'Demo account starting balance', [
                    'eur' => round($amount / 100, 2),
                    'fee_percent' => 10,
                ]);
            }

            $players->push(['user' => $user, 'profile' => $profile]);
        }

        $pending = $players
            ->filter(fn (array $entry): bool => ! RatingHistory::query()
                ->where('user_id', $entry['user']->id)
                ->exists())
            ->values();

        if ($pending->isEmpty()) {
            return;
        }

        DB::transaction(function () use ($pending): void {
            foreach ($pending as $entry) {
                $this->seedRatingHistory($entry['user'], $entry['profile']);
            }

            $this->seedGames($pending);
        });
    }

    /**
     * @param  array{ratings: array{blitz: int, rapid: int, classical: int}, deviations: array{blitz: int, rapid: int, classical: int}, histories: array{blitz: int, rapid: int, classical: int}, active_days: int}  $profile
     */
    private function seedRatingHistory(User $user, array $profile): void
    {
        $rows = [];
        $state = crc32($user->email);
        $now = now();

        foreach (User::RATING_FORMATS as $formatIndex => $format) {
            $count = (int) $profile['histories'][$format];

            if ($count < 1) {
                continue;
            }

            $target = (int) $profile['ratings'][$format];
            $finalDeviation = (int) $profile['deviations'][$format];
            $start = max(100, (int) round(1000 + ($target - 1000) * 0.4));
            $current = $start;
            $initialDeviation = min(350, $finalDeviation + 150);
            $deviation = $initialDeviation;
            $oldestDaysAgo = max(45, $profile['active_days'] - $formatIndex * 35);
            $newestDaysAgo = 3 + (($user->id + $formatIndex * 9) % 25);

            if ($oldestDaysAgo <= $newestDaysAgo) {
                $oldestDaysAgo = $newestDaysAgo + $count * 2;
            }

            $span = $oldestDaysAgo - $newestDaysAgo;

            for ($entry = 1; $entry <= $count; $entry++) {
                $progress = $entry / $count;
                $targetAtStep = (int) round($start + ($target - $start) * $progress);

                if ($entry === $count) {
                    $after = $target;
                } else {
                    $delta = (int) round(($targetAtStep - $current) * 0.5)
                        + $this->randomBetween($state, -16, 16);
                    $after = max(100, $current + max(-26, min(26, $delta)));
                }

                $deviationAfter = max(
                    $finalDeviation,
                    (int) round($initialDeviation - ($initialDeviation - $finalDeviation) * $progress),
                );
                $daysAgo = $newestDaysAgo + (int) round($span * (1 - $progress));
                $timestamp = $now->copy()
                    ->subDays($daysAgo)
                    ->setTime(16 + (($entry + $user->id) % 6), ($entry * 7 + $user->id) % 60);
                $volatility = round(0.055 + (($user->id + $formatIndex) % 9) / 1000, 6);

                $rows[] = [
                    'user_id' => $user->id,
                    'game_id' => null,
                    'format' => $format,
                    'rating_before' => $current,
                    'rating_after' => $after,
                    'rating_deviation_before' => $deviation,
                    'rating_deviation_after' => $deviationAfter,
                    'volatility_before' => $volatility,
                    'volatility_after' => $volatility,
                    'created_at' => $timestamp->toDateTimeString(),
                    'updated_at' => $timestamp->toDateTimeString(),
                ];

                $current = $after;
                $deviation = $deviationAfter;
            }
        }

        foreach (array_chunk($rows, 250) as $chunk) {
            RatingHistory::query()->insert($chunk);
        }

        $user->update([
            'rating' => (int) round(array_sum($profile['ratings']) / 3),
            'rating_deviation' => (int) round(array_sum($profile['deviations']) / 3),
            'rating_volatility' => 0.06,
            'rating_blitz' => $profile['ratings']['blitz'],
            'rating_rapid' => $profile['ratings']['rapid'],
            'rating_classical' => $profile['ratings']['classical'],
            'rating_blitz_deviation' => $profile['deviations']['blitz'],
            'rating_rapid_deviation' => $profile['deviations']['rapid'],
            'rating_classical_deviation' => $profile['deviations']['classical'],
        ]);
    }

    /**
     * @param  Collection<int, array{user: User, profile: array{games: int, active_days: int, ratings: array{blitz: int, rapid: int, classical: int}}}>  $entries
     */
    private function seedGames(Collection $entries): void
    {
        $count = $entries->count();

        if ($count < 2) {
            return;
        }

        $targets = $entries->map(fn (array $entry): int => (int) $entry['profile']['games'])->all();
        $played = array_fill(0, $count, 0);
        $pairs = [];

        while (true) {
            $open = [];

            foreach ($played as $index => $gamesPlayed) {
                if ($gamesPlayed < $targets[$index]) {
                    $open[] = $index;
                }
            }

            if (count($open) < 2) {
                break;
            }

            usort($open, fn (int $left, int $right): int => $played[$left] <=> $played[$right] ?: $left <=> $right);

            $pairs[] = [$open[0], $open[1]];
            $played[$open[0]]++;
            $played[$open[1]]++;
        }

        $state = crc32('demo-games');
        $now = now();
        $scheduled = [];

        foreach ($pairs as [$whiteIndex, $blackIndex]) {
            $whiteProfile = $entries[$whiteIndex]['profile'];
            $blackProfile = $entries[$blackIndex]['profile'];
            $oldestDaysAgo = max(14, min($whiteProfile['active_days'], $blackProfile['active_days']) - 10);
            $finishedAt = $now->copy()
                ->subDays($this->randomBetween($state, 2, $oldestDaysAgo))
                ->setTime(
                    $this->randomBetween($state, 10, 22),
                    $this->randomBetween($state, 0, 59),
                    $this->randomBetween($state, 0, 59),
                );

            $scheduled[] = [
                'white' => $whiteIndex,
                'black' => $blackIndex,
                'started_at' => $finishedAt->copy()->subMinutes($this->randomBetween($state, 8, 45)),
                'finished_at' => $finishedAt,
            ];
        }

        usort($scheduled, fn (array $left, array $right): int => $left['finished_at'] <=> $right['finished_at']);

        $moves = [];

        foreach ($scheduled as $gameData) {
            $white = $entries[$gameData['white']]['user'];
            $black = $entries[$gameData['black']]['user'];
            $whiteProfile = $entries[$gameData['white']]['profile'];
            $blackProfile = $entries[$gameData['black']]['profile'];
            $format = User::RATING_FORMATS[$this->randomBetween($state, 0, 2)];
            $whiteRating = (int) $whiteProfile['ratings'][$format];
            $blackRating = (int) $blackProfile['ratings'][$format];
            $expected = 1 / (1 + 10 ** (($blackRating - $whiteRating) / 400));
            $roll = $this->randomBetween($state, 1, 1000) / 1000;

            if ($roll <= 0.09) {
                $result = 'draw';
                $winnerId = null;
                $reason = 'agreement';
            } else {
                $result = $roll <= 0.09 + 0.91 * $expected ? 'white' : 'black';
                $winnerId = $result === 'white' ? $white->id : $black->id;
                $reason = 'capture_all';
            }

            $game = Game::query()->create([
                'white_player_id' => $white->id,
                'black_player_id' => $black->id,
                'winner_id' => $winnerId,
                'time_control' => $format,
                'status' => 'finished',
                'result' => $result,
                'result_reason' => $reason,
                'is_rated' => $this->randomBetween($state, 1, 10) <= 7,
                'is_public' => true,
                'entry_fee' => 0,
                'prize' => 0,
                'started_at' => $gameData['started_at'],
                'finished_at' => $gameData['finished_at'],
            ]);

            foreach (self::OPENING as $moveIndex => [$from, $to]) {
                $moves[] = [
                    'game_id' => $game->id,
                    'player_id' => $moveIndex % 2 === 0 ? $white->id : $black->id,
                    'number' => $moveIndex + 1,
                    'from_square' => $from,
                    'to_square' => $to,
                    'path' => null,
                    'captured_squares' => null,
                    'is_promotion' => false,
                    'created_at' => $gameData['started_at']->copy()->addMinutes($moveIndex * 2)->toDateTimeString(),
                    'updated_at' => $gameData['started_at']->copy()->addMinutes($moveIndex * 2)->toDateTimeString(),
                ];
            }
        }

        foreach (array_chunk($moves, 500) as $chunk) {
            Move::query()->insert($chunk);
        }
    }

    private function randomBetween(int &$state, int $min, int $max): int
    {
        $state = ($state * 1103515245 + 12345) & 0x7FFFFFFF;

        return $min + $state % ($max - $min + 1);
    }
}
