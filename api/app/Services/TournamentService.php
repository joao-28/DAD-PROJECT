<?php

namespace App\Services;

use App\Models\Game;
use App\Models\Tournament;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class TournamentService
{
    public function __construct(
        private readonly WalletService $wallets,
    ) {}

    public function start(Tournament $tournament): Tournament
    {
        return DB::transaction(function () use ($tournament): Tournament {
            $locked = Tournament::query()->lockForUpdate()->findOrFail($tournament->id);

            if ($locked->status !== 'registration') {
                $this->fail('Only a tournament with open registration can be started.');
            }

            $participants = $locked->participants()->with('user')->get();

            if ($locked->format === 'arena') {
                if ($participants->count() < 2) {
                    $this->fail('An arena needs at least 2 players to start.');
                }

                $startsAt = now();
                $duration = (int) ($locked->duration_minutes ?? 60);

                $locked->update([
                    'status' => 'running',
                    'starts_at' => $startsAt,
                    'ends_at' => $startsAt->copy()->addMinutes($duration),
                ]);

                return $locked->fresh();
            }

            if ($locked->format !== 'single_elimination') {
                $this->fail('Only single elimination is supported for now.');
            }

            if (! in_array($participants->count(), [4, 8, 16], true)) {
                $this->fail('A tournament needs 4, 8 or 16 players to start.');
            }

            // Strongest player first; user id breaks ties deterministically.
            $players = $participants
                ->sort(function ($left, $right) use ($locked): int {
                    $ratingCompare = $right->user->ratingForFormat($locked->time_control)
                        <=> $left->user->ratingForFormat($locked->time_control);

                    return $ratingCompare !== 0
                        ? $ratingCompare
                        : ($left->user_id <=> $right->user_id);
                })
                ->values();

            foreach ($players as $index => $participant) {
                $participant->update(['seed' => $index + 1]);
            }

            foreach (array_chunk($this->bracketOrder($players->count()), 2) as [$a, $b]) {
                $this->createGame($locked, $players[$a - 1]->user_id, $players[$b - 1]->user_id, 1);
            }

            $locked->update(['status' => 'running']);

            return $locked->fresh();
        });
    }

    /**
     * Starts arenas whose scheduled time arrived with enough players and
     * finalizes arenas whose time window is over.
     */
    public function syncArenas(): void
    {
        $this->startDueArenas();
        $this->finalizeExpiredArenas();
    }

    private function startDueArenas(): void
    {
        $ids = Tournament::query()
            ->where('format', 'arena')
            ->where('status', 'registration')
            ->whereNotNull('starts_at')
            ->where('starts_at', '<=', now())
            ->has('participants', '>=', 2)
            ->pluck('id');

        foreach ($ids as $id) {
            DB::transaction(function () use ($id): void {
                $locked = Tournament::query()->lockForUpdate()->find($id);

                if (
                    $locked === null
                    || $locked->format !== 'arena'
                    || $locked->status !== 'registration'
                    || $locked->starts_at === null
                    || $locked->starts_at->isFuture()
                    || $locked->participants()->count() < 2
                ) {
                    return;
                }

                $startsAt = now();
                $duration = (int) ($locked->duration_minutes ?? 60);

                $locked->update([
                    'status' => 'running',
                    'starts_at' => $startsAt,
                    'ends_at' => $startsAt->copy()->addMinutes($duration),
                ]);
            });
        }
    }

    /**
     * Pairs an arena player with the closest-scoring available opponent.
     * Returns null while the player waits for someone else to join.
     */
    public function pairArena(Tournament $tournament, User $user): ?Game
    {
        $this->syncArenas();

        $result = DB::transaction(function () use ($tournament, $user): Game|string|null {
            $locked = Tournament::query()->lockForUpdate()->findOrFail($tournament->id);

            if ($locked->format !== 'arena') {
                $this->fail('Only arena tournaments support automatic pairing.');
            }

            if ($locked->ends_at !== null && $locked->ends_at->lessThanOrEqualTo(now())) {
                $this->finalizeArenaLocked($locked);

                return 'expired';
            }

            if ($locked->status !== 'running') {
                $this->fail('This tournament is not running.');
            }

            $participant = $locked->participants()->where('user_id', $user->id)->first();

            if ($participant === null || $participant->status === 'cancelled') {
                $this->fail('You must join the arena first.');
            }

            $pending = $locked->games()
                ->where('status', 'pending')
                ->where(fn ($query) => $query
                    ->where('white_player_id', $user->id)
                    ->orWhere('black_player_id', $user->id))
                ->first();

            if ($pending !== null) {
                return $pending;
            }

            $busyIds = $locked->games()
                ->where('status', 'pending')
                ->get()
                ->flatMap(fn (Game $game): array => [$game->white_player_id, $game->black_player_id])
                ->all();

            $playedOpponentIds = $locked->games()
                ->whereIn('status', ['finished', 'aborted'])
                ->where(fn ($query) => $query
                    ->where('white_player_id', $user->id)
                    ->orWhere('black_player_id', $user->id))
                ->get()
                ->map(fn (Game $game): int => $game->white_player_id === $user->id
                    ? $game->black_player_id
                    : $game->white_player_id)
                ->all();

            $myScore = (int) $participant->score;

            $opponent = $locked->participants()
                ->where('user_id', '!=', $user->id)
                ->where('status', '!=', 'cancelled')
                ->get()
                ->reject(fn ($candidate): bool => in_array($candidate->user_id, $busyIds, true))
                ->sort(function ($left, $right) use ($myScore, $playedOpponentIds): int {
                    $scoreCompare = abs((int) $left->score - $myScore) <=> abs((int) $right->score - $myScore);

                    if ($scoreCompare !== 0) {
                        return $scoreCompare;
                    }

                    $leftPlayed = in_array($left->user_id, $playedOpponentIds, true) ? 1 : 0;
                    $rightPlayed = in_array($right->user_id, $playedOpponentIds, true) ? 1 : 0;

                    if ($leftPlayed !== $rightPlayed) {
                        return $leftPlayed <=> $rightPlayed;
                    }

                    return $left->id <=> $right->id;
                })
                ->first();

            if ($opponent === null) {
                return null;
            }

            $gamesPlayed = $locked->games()
                ->whereIn('status', ['finished', 'aborted'])
                ->where(fn ($query) => $query
                    ->where('white_player_id', $user->id)
                    ->orWhere('black_player_id', $user->id))
                ->count();

            $userIsWhite = $gamesPlayed % 2 === 0;
            $nextNumber = (int) $locked->games()->max('round_number') + 1;

            return $locked->games()->create([
                'white_player_id' => $userIsWhite ? $user->id : $opponent->user_id,
                'black_player_id' => $userIsWhite ? $opponent->user_id : $user->id,
                'stage' => 'arena',
                'round_number' => $nextNumber,
                'time_control' => $locked->time_control,
                'status' => 'pending',
                'is_rated' => true,
                'is_public' => true,
                'entry_fee' => 0,
                'prize' => 0,
            ]);
        });

        if ($result === 'expired') {
            $this->fail('This arena has already ended.');
        }

        return $result;
    }

    public function finalizeExpiredArenas(): void
    {
        $ids = Tournament::query()
            ->where('format', 'arena')
            ->where('status', 'running')
            ->whereNotNull('ends_at')
            ->where('ends_at', '<=', now())
            ->pluck('id');

        foreach ($ids as $id) {
            $tournament = Tournament::query()->find($id);

            if ($tournament !== null) {
                $this->finalizeArena($tournament);
            }
        }
    }

    public function finalizeArena(Tournament $tournament): void
    {
        DB::transaction(function () use ($tournament): void {
            $locked = Tournament::query()->lockForUpdate()->find($tournament->id);

            if ($locked === null) {
                return;
            }

            $this->finalizeArenaLocked($locked);
        });
    }

    private function finalizeArenaLocked(Tournament $locked): bool
    {
        if ($locked->format !== 'arena' || $locked->status !== 'running') {
            return false;
        }

        if ($locked->ends_at === null || $locked->ends_at->isFuture()) {
            return false;
        }

        $now = now();

        $locked->games()->where('status', 'pending')->update([
            'status' => 'aborted',
            'result' => null,
            'result_reason' => 'tournament_ended',
            'finished_at' => $now,
        ]);

        $this->syncArenaScores($locked);

        $participants = $locked->participants()->with('user')->get()
            ->sort(function ($left, $right): int {
                return ((int) $right->score <=> (int) $left->score)
                    ?: ((int) $right->wins <=> (int) $left->wins)
                    ?: (($left->seed ?? PHP_INT_MAX) <=> ($right->seed ?? PHP_INT_MAX))
                    ?: ($left->id <=> $right->id);
            })
            ->values();

        $prizePool = (int) $locked->prize_pool;
        $scheme = $locked->payout_scheme ?? [];

        foreach ($participants as $index => $participant) {
            $share = (int) ($scheme[$index] ?? 0);
            $prize = (int) floor($prizePool * $share / 100);

            $participant->update([
                'placement' => $index + 1,
                'prize' => $prize,
                'status' => 'finished',
            ]);

            if ($prize > 0 && $participant->user !== null) {
                $this->wallets->credit(
                    $participant->user,
                    $prize,
                    'prize',
                    'Tournament prize: '.$locked->name,
                    ['tournament_id' => $locked->id],
                );
            }
        }

        $locked->update(['status' => 'finished']);

        return true;
    }

    public function cancel(Tournament $tournament): void
    {
        DB::transaction(function () use ($tournament): void {
            $locked = Tournament::query()->lockForUpdate()->findOrFail($tournament->id);

            if (! in_array($locked->status, ['draft', 'registration', 'running'], true)) {
                $this->fail('This tournament can no longer be cancelled.');
            }

            foreach ($locked->participants()->with('user')->get() as $participant) {
                $refund = (int) $participant->entry_fee_paid;

                if ($refund > 0 && $participant->user !== null) {
                    $this->wallets->credit(
                        $participant->user,
                        $refund,
                        'refund',
                        'Tournament cancelled: '.$locked->name,
                        ['tournament_id' => $locked->id],
                    );
                }
            }

            $locked->games()->where('status', 'pending')->update([
                'status' => 'aborted',
                'result' => null,
                'result_reason' => 'tournament_cancelled',
                'finished_at' => now(),
            ]);

            $locked->participants()->update(['status' => 'cancelled']);
            $locked->update(['status' => 'cancelled', 'prize_pool' => 0]);
        });
    }

    /**
     * Called every time a tournament game finishes or is aborted.
     */
    public function advance(Tournament $tournament): void
    {
        DB::transaction(function () use ($tournament): void {
            $locked = Tournament::query()->lockForUpdate()->find($tournament->id);

            if ($locked === null) {
                return;
            }

            if ($locked->format === 'arena') {
                $this->syncArenaScores($locked);

                if ($locked->status === 'running') {
                    $this->finalizeArenaLocked($locked);
                }

                return;
            }

            if ($locked->status !== 'running' || $locked->format !== 'single_elimination') {
                return;
            }

            $round = (int) $locked->games()->max('round_number');

            if ($round < 1) {
                return;
            }

            $roundGames = $locked->games()
                ->where('round_number', $round)
                ->orderBy('id')
                ->get();

            foreach ($this->pairingsFor($roundGames) as $games) {
                $last = $games->last();

                if ($last->status === 'finished' && $last->winner_id === null) {
                    $this->createGame(
                        $locked,
                        $last->black_player_id, // colours swapped
                        $last->white_player_id,
                        $round,
                        $games->count() >= 2 ? 'blitz' : null,
                    );
                }
            }

            $results = $locked->games()
                ->where('round_number', $round)
                ->orderBy('id')
                ->get();

            if ($results->contains(fn (Game $game): bool => ! in_array($game->status, ['finished', 'aborted'], true))) {
                return; // still waiting for some match
            }

            $pairings = $this->pairingsFor($results);
            $winners = [];

            foreach ($pairings as $games) {
                $winnerId = $this->resolveWinnerId($games->last(), $locked);

                if ($winnerId === null) {
                    return;
                }

                $winners[] = $winnerId;
            }

            if ($winners === []) {
                return;
            }

            if (count($winners) === 1) {
                $this->finishTournament($locked, $pairings->first()->last(), $winners[0]);

                return;
            }

            if ($locked->games()->where('round_number', $round + 1)->exists()) {
                return;
            }

            foreach (array_chunk($winners, 2) as $pair) {
                if (count($pair) === 2) {
                    $this->createGame($locked, $pair[0], $pair[1], $round + 1);
                }
            }
        });
    }

    /**
     * @param  Collection<int, Game>  $games
     * @return Collection<int, Collection<int, Game>>
     */
    private function pairingsFor(Collection $games): Collection
    {
        return $games
            ->groupBy(fn (Game $game): string => min($game->white_player_id, $game->black_player_id).'-'.max($game->white_player_id, $game->black_player_id))
            ->values()
            ->map(fn (Collection $group): Collection => $group->values());
    }

    private function resolveWinnerId(Game $game, ?Tournament $tournament = null): ?int
    {
        if ($game->status === 'finished') {
            return $game->winner_id;
        }

        if ($game->status !== 'aborted') {
            return null;
        }

        if ($game->result_reason === 'first_move_timeout') {
            return $game->black_player_id;
        }

        $tournament ??= $game->tournament;

        $players = [$game->white_player_id, $game->black_player_id];

        $seeds = $tournament !== null
            ? $tournament->participants()
                ->whereIn('user_id', $players)
                ->pluck('seed', 'user_id')
                ->all()
            : [];

        usort($players, function (int $left, int $right) use ($seeds): int {
            $leftSeed = $seeds[$left] ?? null;
            $rightSeed = $seeds[$right] ?? null;

            return [($leftSeed ?? PHP_INT_MAX), $left] <=> [($rightSeed ?? PHP_INT_MAX), $right];
        });

        return $players[0];
    }

    /**
     * Recomputes every arena participant's score from the finished games:
     * a win is worth 2 points, a draw 1 point and a loss 0.
     */
    private function syncArenaScores(Tournament $tournament): void
    {
        $scores = [];
        $wins = [];

        $games = $tournament->games()->where('status', 'finished')->get();

        foreach ($games as $game) {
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
    }

    private function finishTournament(Tournament $tournament, Game $final, int $winnerId): void
    {
        if ($tournament->status !== 'running') {
            return;
        }

        $loserId = $winnerId === $final->white_player_id
            ? $final->black_player_id
            : $final->white_player_id;

        $thirdIds = [];

        if ($final->round_number > 1) {
            $semiGames = $tournament->games()
                ->where('round_number', $final->round_number - 1)
                ->orderBy('id')
                ->get();

            foreach ($this->pairingsFor($semiGames) as $games) {
                $last = $games->last();
                $semiWinner = $this->resolveWinnerId($last, $tournament);

                if ($semiWinner === null) {
                    continue;
                }

                $thirdIds[] = $semiWinner === $last->white_player_id
                    ? $last->black_player_id
                    : $last->white_player_id;
            }
        }

        $thirdIds = array_values(array_unique($thirdIds));
        $places = [[$winnerId], [$loserId], $thirdIds];

        foreach ($places as $index => $userIds) {
            if ($userIds === []) {
                continue;
            }

            $share = (int) ($tournament->payout_scheme[$index] ?? 0);
            $prize = (int) floor((int) $tournament->prize_pool * $share / 100 / count($userIds));

            $participants = $tournament->participants()
                ->whereIn('user_id', $userIds)
                ->with('user')
                ->get();

            foreach ($participants as $participant) {
                $participant->update(['placement' => $index + 1, 'prize' => $prize]);

                if ($prize > 0 && $participant->user !== null) {
                    $this->wallets->credit(
                        $participant->user,
                        $prize,
                        'prize',
                        'Tournament prize: '.$tournament->name,
                        ['tournament_id' => $tournament->id],
                    );
                }
            }
        }

        $tournament->participants()->update(['status' => 'finished']);
        $tournament->update(['status' => 'finished']);
    }

    private function createGame(Tournament $tournament, int $white, int $black, int $round, ?string $timeControl = null): void
    {
        $tournament->games()->create([
            'white_player_id' => $white,
            'black_player_id' => $black,
            'round_number' => $round,
            'time_control' => $timeControl ?? $tournament->time_control,
            'status' => 'pending',
            'is_rated' => true,
            'is_public' => true,
            'entry_fee' => 0,
            'prize' => 0,
        ]);
    }

    /**
     * Seeds in bracket order, so 1 and 2 can only meet in the final.
     * For 4 players: 1, 4, 2, 3.
     */
    private function bracketOrder(int $size): array
    {
        $order = [1];

        while (count($order) < $size) {
            $total = count($order) * 2 + 1;
            $next = [];

            foreach ($order as $seed) {
                $next[] = $seed;
                $next[] = $total - $seed;
            }

            $order = $next;
        }

        return $order;
    }

    private function fail(string $message): never
    {
        throw ValidationException::withMessages(['tournament' => [$message]]);
    }
}
