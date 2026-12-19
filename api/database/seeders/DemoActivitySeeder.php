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
use Illuminate\Support\Carbon;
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

    /**
     * Historical tournaments spread across the last few years so every status
     * tab has believable activity. Positive `starts_in_days` values are in the
     * future; negative values are in the past.
     *
     * @var array<int, array{
     *     name: string,
     *     description: string,
     *     format: string,
     *     time_control: string,
     *     min_rating: int|null,
     *     max_rating: int|null,
     *     entry_fee: int,
     *     max_players: int,
     *     status: string,
     *     starts_in_days: int,
     *     duration_minutes?: int,
     *     payout_scheme: array<int, int>,
     *     participants: int
     * }>
     */
    private const TOURNAMENTS = [
        [
            'name' => 'Taça de Outono',
            'description' => 'Torneio de eliminação direta em blitz disputado no início do outono.',
            'format' => 'single_elimination',
            'time_control' => 'blitz',
            'min_rating' => null,
            'max_rating' => null,
            'entry_fee' => 100,
            'max_players' => 8,
            'status' => 'finished',
            'starts_in_days' => -75,
            'payout_scheme' => [60, 25, 15],
            'participants' => 8,
        ],
        [
            'name' => 'Open de Rapid #2',
            'description' => 'Torneio aberto de rapid com todos contra todos.',
            'format' => 'round_robin',
            'time_control' => 'rapid',
            'min_rating' => null,
            'max_rating' => null,
            'entry_fee' => 50,
            'max_players' => 16,
            'status' => 'finished',
            'starts_in_days' => -190,
            'payout_scheme' => [50, 30, 20],
            'participants' => 10,
        ],
        [
            'name' => 'Circuito Blitz #3',
            'description' => 'Terceira etapa do circuito de blitz, com prémios para os quatro primeiros.',
            'format' => 'single_elimination',
            'time_control' => 'blitz',
            'min_rating' => null,
            'max_rating' => null,
            'entry_fee' => 150,
            'max_players' => 8,
            'status' => 'finished',
            'starts_in_days' => -320,
            'payout_scheme' => [50, 25, 15, 10],
            'participants' => 8,
        ],
        [
            'name' => 'Torneio Classical de Primavera',
            'description' => 'Fase de grupos seguida de playoff em partidas clássicas.',
            'format' => 'groups_playoff',
            'time_control' => 'classical',
            'min_rating' => 1000,
            'max_rating' => 2000,
            'entry_fee' => 200,
            'max_players' => 16,
            'status' => 'finished',
            'starts_in_days' => -480,
            'payout_scheme' => [40, 25, 15, 10, 10],
            'participants' => 12,
        ],
        [
            'name' => 'Liga Rapid de Verão',
            'description' => 'Liga de verão em rapid, disputada ao longo de uma semana.',
            'format' => 'round_robin',
            'time_control' => 'rapid',
            'min_rating' => null,
            'max_rating' => null,
            'entry_fee' => 100,
            'max_players' => 8,
            'status' => 'finished',
            'starts_in_days' => -700,
            'payout_scheme' => [55, 30, 15],
            'participants' => 8,
        ],
        [
            'name' => 'Blitz Masters 2024',
            'description' => 'Torneio de blitz com os jogadores mais bem classificados da plataforma.',
            'format' => 'single_elimination',
            'time_control' => 'blitz',
            'min_rating' => 1100,
            'max_rating' => null,
            'entry_fee' => 250,
            'max_players' => 16,
            'status' => 'finished',
            'starts_in_days' => -900,
            'payout_scheme' => [50, 25, 15, 10],
            'participants' => 8,
        ],
        [
            'name' => 'Taça de Inverno 2023',
            'description' => 'Torneio gratuito de rapid realizado na época de inverno.',
            'format' => 'single_elimination',
            'time_control' => 'rapid',
            'min_rating' => null,
            'max_rating' => null,
            'entry_fee' => 0,
            'max_players' => 8,
            'status' => 'finished',
            'starts_in_days' => -1150,
            'payout_scheme' => [60, 25, 15],
            'participants' => 8,
        ],
        [
            'name' => 'Open de Lisboa',
            'description' => 'Encontro aberto de damas clássicas com jogadores de todo o país.',
            'format' => 'round_robin',
            'time_control' => 'classical',
            'min_rating' => null,
            'max_rating' => null,
            'entry_fee' => 100,
            'max_players' => 16,
            'status' => 'finished',
            'starts_in_days' => -410,
            'payout_scheme' => [50, 30, 20],
            'participants' => 10,
        ],
        [
            'name' => 'Liga Blitz de Dezembro',
            'description' => 'Bracket de blitz em curso, com as primeiras rondas já disputadas.',
            'format' => 'single_elimination',
            'time_control' => 'blitz',
            'min_rating' => null,
            'max_rating' => null,
            'entry_fee' => 100,
            'max_players' => 8,
            'status' => 'running',
            'starts_in_days' => -2,
            'payout_scheme' => [60, 25, 15],
            'participants' => 8,
        ],
        [
            'name' => 'Weekend Rapid',
            'description' => 'Torneio de rapid de fim de semana atualmente em progresso.',
            'format' => 'single_elimination',
            'time_control' => 'rapid',
            'min_rating' => null,
            'max_rating' => null,
            'entry_fee' => 50,
            'max_players' => 8,
            'status' => 'running',
            'starts_in_days' => -5,
            'payout_scheme' => [60, 25, 15],
            'participants' => 8,
        ],
        [
            'name' => 'Circuito Classical de Inverno',
            'description' => 'Prova de classical com fase de grupos a decorrer.',
            'format' => 'groups_playoff',
            'time_control' => 'classical',
            'min_rating' => null,
            'max_rating' => null,
            'entry_fee' => 150,
            'max_players' => 16,
            'status' => 'running',
            'starts_in_days' => -12,
            'payout_scheme' => [40, 25, 15, 10, 10],
            'participants' => 12,
        ],
        [
            'name' => 'Torneio Relâmpago de Verão',
            'description' => 'Torneio cancelado por falta de jogadores suficientes.',
            'format' => 'single_elimination',
            'time_control' => 'blitz',
            'min_rating' => null,
            'max_rating' => null,
            'entry_fee' => 100,
            'max_players' => 8,
            'status' => 'cancelled',
            'starts_in_days' => -120,
            'payout_scheme' => [60, 25, 15],
            'participants' => 5,
        ],
        [
            'name' => 'Taça Classical de 2024',
            'description' => 'Prova de classical cancelada antes do início.',
            'format' => 'single_elimination',
            'time_control' => 'classical',
            'min_rating' => null,
            'max_rating' => null,
            'entry_fee' => 150,
            'max_players' => 16,
            'status' => 'cancelled',
            'starts_in_days' => -600,
            'payout_scheme' => [50, 30, 20],
            'participants' => 4,
        ],
        [
            'name' => 'Blitz de Ano Novo',
            'description' => 'Torneio de blitz cancelado devido a problemas técnicos.',
            'format' => 'single_elimination',
            'time_control' => 'blitz',
            'min_rating' => null,
            'max_rating' => null,
            'entry_fee' => 50,
            'max_players' => 8,
            'status' => 'cancelled',
            'starts_in_days' => -350,
            'payout_scheme' => [60, 25, 15],
            'participants' => 6,
        ],
        [
            'name' => 'Classical Open de Inverno',
            'description' => 'Torneio aberto de classical com inscrições a decorrer.',
            'format' => 'round_robin',
            'time_control' => 'classical',
            'min_rating' => null,
            'max_rating' => null,
            'entry_fee' => 150,
            'max_players' => 16,
            'status' => 'registration',
            'starts_in_days' => 12,
            'payout_scheme' => [50, 30, 20],
            'participants' => 6,
        ],
        [
            'name' => 'Blitz Noturno',
            'description' => 'Torneio rápido de blitz para jogar ao fim do dia.',
            'format' => 'single_elimination',
            'time_control' => 'blitz',
            'min_rating' => null,
            'max_rating' => null,
            'entry_fee' => 50,
            'max_players' => 8,
            'status' => 'registration',
            'starts_in_days' => 3,
            'payout_scheme' => [60, 25, 15],
            'participants' => 4,
        ],
        [
            'name' => 'Arena Blitz de Sábado',
            'description' => 'Arena de blitz de uma hora com partidas contínuas e classificação por pontos.',
            'format' => 'arena',
            'time_control' => 'blitz',
            'min_rating' => null,
            'max_rating' => null,
            'entry_fee' => 100,
            'max_players' => 16,
            'status' => 'finished',
            'starts_in_days' => -45,
            'duration_minutes' => 60,
            'payout_scheme' => [50, 30, 20],
            'participants' => 8,
        ],
        [
            'name' => 'Arena Blitz 1h',
            'description' => 'Arena de blitz aberta durante uma hora: entra e joga quantas partidas conseguires.',
            'format' => 'arena',
            'time_control' => 'blitz',
            'min_rating' => null,
            'max_rating' => null,
            'entry_fee' => 50,
            'max_players' => 16,
            'status' => 'running',
            'starts_in_days' => 0,
            'duration_minutes' => 60,
            'payout_scheme' => [50, 30, 20],
            'participants' => 8,
        ],
        [
            'name' => 'Arena Rapid de Domingo',
            'description' => 'Arena de rapid de 90 minutos com inscrições abertas.',
            'format' => 'arena',
            'time_control' => 'rapid',
            'min_rating' => null,
            'max_rating' => null,
            'entry_fee' => 100,
            'max_players' => 16,
            'status' => 'registration',
            'starts_in_days' => 4,
            'duration_minutes' => 90,
            'payout_scheme' => [50, 30, 20],
            'participants' => 5,
        ],
    ];

    private WalletService $wallets;

    public function run(): void
    {
        $this->wallets = app(WalletService::class);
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

                $this->wallets->credit($user, $amount, 'deposit', 'Demo account starting balance', [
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

        if ($pending->isNotEmpty()) {
            DB::transaction(function () use ($pending): void {
                foreach ($pending as $entry) {
                    $this->seedRatingHistory($entry['user'], $entry['profile']);
                }

                $this->seedGames($pending);
            });
        }

        $this->seedTournaments($players->pluck('user'));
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

    /**
     * @param  Collection<int, User>  $players
     */
    private function seedTournaments(Collection $players): void
    {
        if ($players->count() < 4) {
            return;
        }

        $admin = User::query()->where('role', 'admin')->orderBy('id')->first()
            ?? User::query()->orderBy('id')->first();

        if ($admin === null) {
            return;
        }

        $rake = (float) PlatformSetting::current()->tournament_rake_percent;

        foreach (self::TOURNAMENTS as $definition) {
            if (Tournament::query()->where('name', $definition['name'])->exists()) {
                continue;
            }

            DB::transaction(function () use ($definition, $players, $admin, $rake): void {
                $isArena = $definition['format'] === 'arena';
                $duration = $isArena ? (int) ($definition['duration_minutes'] ?? 60) : null;
                $startsAt = $isArena && $definition['status'] === 'running'
                    ? now()->subMinutes(35)
                    : now()->addDays($definition['starts_in_days']);
                $endsAt = $isArena ? $startsAt->copy()->addMinutes($duration) : null;

                $tournament = Tournament::query()->create([
                    'name' => $definition['name'],
                    'description' => $definition['description'],
                    'format' => $definition['format'],
                    'time_control' => $definition['time_control'],
                    'duration_minutes' => $duration,
                    'min_rating' => $definition['min_rating'],
                    'max_rating' => $definition['max_rating'],
                    'entry_fee' => $definition['entry_fee'],
                    'max_players' => $definition['max_players'],
                    'status' => $definition['status'],
                    'starts_at' => $startsAt,
                    'ends_at' => $endsAt,
                    'prize_pool' => 0,
                    'payout_scheme' => $definition['payout_scheme'],
                    'created_by' => $admin->id,
                ]);

                $selected = $this->selectTournamentPlayers($players, $definition);

                if ($definition['status'] === 'cancelled') {
                    foreach ($selected as $index => $player) {
                        TournamentParticipant::query()->create([
                            'tournament_id' => $tournament->id,
                            'user_id' => $player->id,
                            'seed' => $index + 1,
                            'status' => 'cancelled',
                            'prize' => 0,
                            'entry_fee_paid' => 0,
                            'prize_pool_contribution' => 0,
                            'registered_at' => $startsAt->copy()->subDays(4),
                        ]);
                    }

                    return;
                }

                $ordered = $selected
                    ->sortByDesc(fn (User $user): int => $user->ratingForFormat($definition['time_control']))
                    ->values();

                $netContribution = (int) floor($definition['entry_fee'] * (100 - $rake) / 100);

                foreach ($ordered as $index => $player) {
                    $feePaid = false;

                    if ($definition['entry_fee'] > 0) {
                        $balance = (int) (Wallet::query()
                            ->where('user_id', $player->id)
                            ->value('balance') ?? 0);

                        if ($balance >= $definition['entry_fee']) {
                            $this->wallets->debit(
                                $player,
                                (int) $definition['entry_fee'],
                                'entry_fee',
                                'Tournament entry fee: '.$tournament->name,
                                ['tournament_id' => $tournament->id],
                            );
                            $feePaid = true;
                        }
                    }

                    TournamentParticipant::query()->create([
                        'tournament_id' => $tournament->id,
                        'user_id' => $player->id,
                        'seed' => $index + 1,
                        'status' => 'registered',
                        'prize' => 0,
                        'entry_fee_paid' => $feePaid ? (int) $definition['entry_fee'] : 0,
                        'prize_pool_contribution' => $feePaid ? $netContribution : 0,
                        'registered_at' => $startsAt->copy()->subDays(3),
                    ]);

                    if ($feePaid) {
                        $tournament->increment('prize_pool', $netContribution);
                    }
                }

                $tournament->refresh();

                if ($definition['status'] === 'finished') {
                    if ($isArena) {
                        $standings = $this->seedArenaGamesAndScores($tournament, $ordered, true);
                        $this->awardTournamentPrizes($tournament, $standings);
                    } else {
                        $this->awardTournamentPrizes($tournament, $ordered);
                        $this->seedTournamentGames($tournament, $ordered);
                    }

                    $tournament->participants()->update(['status' => 'finished']);

                    return;
                }

                if ($definition['status'] === 'running') {
                    if ($isArena) {
                        $this->seedArenaGamesAndScores($tournament, $ordered, false);
                    } else {
                        $this->seedTournamentGames($tournament, $ordered);
                    }
                }
            });
        }
    }

    /**
     * @param  Collection<int, User>  $players
     * @param  array{name: string, time_control: string, min_rating: int|null, max_rating: int|null, participants: int}  $definition
     * @return Collection<int, User>
     */
    private function selectTournamentPlayers(Collection $players, array $definition): Collection
    {
        $eligible = $players
            ->filter(function (User $user) use ($definition): bool {
                $rating = $user->ratingForFormat($definition['time_control']);

                if ($definition['min_rating'] !== null && $rating < $definition['min_rating']) {
                    return false;
                }

                if ($definition['max_rating'] !== null && $rating > $definition['max_rating']) {
                    return false;
                }

                return true;
            })
            ->values();

        if ($eligible->count() < $definition['participants']) {
            $eligible = $players->values();
        }

        $count = min($definition['participants'], $eligible->count());
        $offset = crc32($definition['name']) % $eligible->count();
        $selected = collect();

        for ($index = 0; $index < $count; $index++) {
            $selected->push($eligible[($offset + $index) % $eligible->count()]);
        }

        return $selected;
    }

    /**
     * @param  Collection<int, User>  $ordered
     */
    private function awardTournamentPrizes(Tournament $tournament, Collection $ordered): void
    {
        $prizePool = (int) $tournament->prize_pool;
        $scheme = $tournament->payout_scheme ?? [];

        foreach ($ordered as $index => $player) {
            $share = (int) ($scheme[$index] ?? 0);
            $prize = (int) floor($prizePool * $share / 100);

            $tournament->participants()
                ->where('user_id', $player->id)
                ->update([
                    'placement' => $index + 1,
                    'prize' => $prize,
                ]);

            if ($prize > 0) {
                $this->wallets->credit(
                    $player,
                    $prize,
                    'prize',
                    'Tournament prize: '.$tournament->name,
                    ['tournament_id' => $tournament->id],
                );
            }
        }
    }

    /**
     * @param  Collection<int, User>  $ordered
     */
    private function seedTournamentGames(Tournament $tournament, Collection $ordered): void
    {
        if ($ordered->count() < 2) {
            return;
        }

        if ($tournament->status === 'running') {
            $this->seedRunningTournamentGames($tournament, $ordered);

            return;
        }

        if ($tournament->status !== 'finished') {
            return;
        }

        if ($tournament->format === 'single_elimination' && $ordered->count() >= 8) {
            $this->seedSingleEliminationGames($tournament, $ordered);

            return;
        }

        $stage = $tournament->format === 'groups_playoff' ? 'group' : 'round_robin';
        $pairs = [[0, 1], [2, 3], [4, 5], [0, 2], [1, 3], [0, 4]];

        foreach ($pairs as $index => [$first, $second]) {
            if ($second >= $ordered->count()) {
                continue;
            }

            $round = $stage === 'group' ? 1 : intdiv($index, 2) + 1;
            $startedAt = $this->tournamentGameStart($tournament, $round, $index);

            $this->createTournamentGame(
                $tournament,
                $ordered[$first],
                $ordered[$second],
                $stage,
                $round,
                $startedAt,
            );
        }
    }

    /**
     * @param  Collection<int, User>  $ordered
     */
    private function seedSingleEliminationGames(Tournament $tournament, Collection $ordered): void
    {
        $quarterPairs = [[0, 7], [3, 4], [1, 6], [2, 5]];
        $quarterWinners = [];

        foreach ($quarterPairs as $index => [$winner, $loser]) {
            $this->createTournamentGame(
                $tournament,
                $ordered[$winner],
                $ordered[$loser],
                'quarter_final',
                1,
                $this->tournamentGameStart($tournament, 1, $index),
            );

            $quarterWinners[] = $winner;
        }

        $semiWinners = [];

        foreach (array_chunk($quarterWinners, 2) as $index => [$winner, $loser]) {
            $this->createTournamentGame(
                $tournament,
                $ordered[$winner],
                $ordered[$loser],
                'semi_final',
                2,
                $this->tournamentGameStart($tournament, 2, $index),
            );

            $semiWinners[] = $winner;
        }

        $this->createTournamentGame(
            $tournament,
            $ordered[$semiWinners[0]],
            $ordered[$semiWinners[1]],
            'final',
            3,
            $this->tournamentGameStart($tournament, 3, 0),
        );
    }

    /**
     * @param  Collection<int, User>  $ordered
     */
    private function seedRunningTournamentGames(Tournament $tournament, Collection $ordered): void
    {
        if ($tournament->format === 'single_elimination' && $ordered->count() >= 8) {
            $quarterPairs = [[0, 7], [3, 4], [1, 6], [2, 5]];
            $quarterWinners = [];

            foreach ($quarterPairs as $index => [$winner, $loser]) {
                $this->createTournamentGame(
                    $tournament,
                    $ordered[$winner],
                    $ordered[$loser],
                    'quarter_final',
                    1,
                    $this->tournamentGameStart($tournament, 1, $index),
                );

                $quarterWinners[] = $winner;
            }

            foreach (array_chunk($quarterWinners, 2) as $index => [$first, $second]) {
                $this->createPendingTournamentGame(
                    $tournament,
                    $ordered[$first],
                    $ordered[$second],
                    'semi_final',
                    2,
                );
            }

            return;
        }

        $stage = $tournament->format === 'groups_playoff' ? 'group' : 'round_robin';
        $pairs = [[0, 1], [2, 3]];

        foreach ($pairs as $index => [$first, $second]) {
            if ($second >= $ordered->count()) {
                continue;
            }

            $this->createTournamentGame(
                $tournament,
                $ordered[$first],
                $ordered[$second],
                $stage,
                1,
                $this->tournamentGameStart($tournament, 1, $index),
            );
        }
    }

    /**
     * Creates a few finished arena games, recalculates the scores and returns
     * the users ordered by the arena standings.
     *
     * @param  Collection<int, User>  $ordered
     * @return Collection<int, User>
     */
    private function seedArenaGamesAndScores(Tournament $tournament, Collection $ordered, bool $finished): Collection
    {
        $pairs = [[0, 1], [2, 3], [4, 5], [6, 7], [0, 2], [1, 3], [4, 6], [5, 7]];
        $results = $finished
            ? ['white', 'black', 'white', 'draw', 'black', 'white', 'draw', 'black']
            : ['white', 'draw', 'black'];
        $limit = $finished ? count($pairs) : 3;

        for ($index = 0; $index < $limit; $index++) {
            [$first, $second] = $pairs[$index];

            if ($second >= $ordered->count()) {
                continue;
            }

            $this->createTournamentGame(
                $tournament,
                $ordered[$first],
                $ordered[$second],
                'arena',
                $index + 1,
                $this->tournamentGameStart($tournament, 1, $index),
                $results[$index % count($results)],
            );
        }

        $scores = [];
        $wins = [];

        foreach ($tournament->games()->where('status', 'finished')->get() as $game) {
            $scores[$game->white_player_id] ??= 0;
            $scores[$game->black_player_id] ??= 0;
            $wins[$game->white_player_id] ??= 0;
            $wins[$game->black_player_id] ??= 0;

            if ($game->result === 'draw') {
                $scores[$game->white_player_id] += 1;
                $scores[$game->black_player_id] += 1;
            } elseif ($game->winner_id !== null) {
                $scores[$game->winner_id] += 2;
                $wins[$game->winner_id] += 1;
            }
        }

        foreach ($tournament->participants()->get() as $participant) {
            $participant->update([
                'score' => $scores[$participant->user_id] ?? 0,
                'wins' => $wins[$participant->user_id] ?? 0,
            ]);
        }

        return $tournament->participants()->with('user')->get()
            ->sort(function ($left, $right): int {
                return ((int) $right->score <=> (int) $left->score)
                    ?: ((int) $right->wins <=> (int) $left->wins)
                    ?: (($left->seed ?? PHP_INT_MAX) <=> ($right->seed ?? PHP_INT_MAX))
                    ?: ($left->id <=> $right->id);
            })
            ->pluck('user')
            ->filter()
            ->values();
    }

    private function tournamentGameStart(Tournament $tournament, int $round, int $slot): Carbon
    {
        $base = $tournament->starts_at ?? now()->subDays(5);

        if ($tournament->format === 'arena') {
            return $base->copy()->addMinutes($slot * 5);
        }

        return $base->copy()
            ->addDays($round - 1)
            ->setTime(18 + ($slot % 3), ($slot * 13) % 60);
    }

    private function createTournamentGame(
        Tournament $tournament,
        User $white,
        User $black,
        string $stage,
        int $round,
        Carbon $startedAt,
        string $result = 'white',
    ): Game {
        $duration = match ($tournament->time_control) {
            'blitz' => 11,
            'rapid' => 24,
            default => 58,
        };
        $winnerId = match ($result) {
            'white' => $white->id,
            'black' => $black->id,
            default => null,
        };

        $game = Game::query()->create([
            'white_player_id' => $white->id,
            'black_player_id' => $black->id,
            'winner_id' => $winnerId,
            'tournament_id' => $tournament->id,
            'stage' => $stage,
            'round_number' => $round,
            'time_control' => $tournament->time_control,
            'status' => 'finished',
            'result' => $result,
            'result_reason' => $result === 'draw' ? 'agreement' : 'capture_all',
            'is_rated' => true,
            'is_public' => true,
            'entry_fee' => 0,
            'prize' => 0,
            'started_at' => $startedAt,
            'finished_at' => $startedAt->copy()->addMinutes($duration),
        ]);

        $moves = [];

        foreach (self::OPENING as $moveIndex => [$from, $to]) {
            $timestamp = $startedAt->copy()->addMinutes($moveIndex * 2)->toDateTimeString();

            $moves[] = [
                'game_id' => $game->id,
                'player_id' => $moveIndex % 2 === 0 ? $white->id : $black->id,
                'number' => $moveIndex + 1,
                'from_square' => $from,
                'to_square' => $to,
                'path' => null,
                'captured_squares' => null,
                'is_promotion' => false,
                'created_at' => $timestamp,
                'updated_at' => $timestamp,
            ];
        }

        Move::query()->insert($moves);

        return $game;
    }

    private function createPendingTournamentGame(
        Tournament $tournament,
        User $white,
        User $black,
        string $stage,
        int $round,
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

    private function randomBetween(int &$state, int $min, int $max): int
    {
        $state = ($state * 1103515245 + 12345) & 0x7FFFFFFF;

        return $min + $state % ($max - $min + 1);
    }
}
