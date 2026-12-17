<?php

namespace App\Services;

use App\Models\Game;
use App\Models\Tournament;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class TournamentService
{
    public function __construct(
        private readonly WalletService $wallets,
    ) {}

    public function start(Tournament $tournament): Tournament
    {
        if ($tournament->status !== 'registration') {
            $this->fail('Only a tournament with open registration can be started.');
        }

        if ($tournament->format === 'arena') {
            if ($tournament->participants()->count() < 2) {
                $this->fail('An arena needs at least 2 players to start.');
            }

            return DB::transaction(function () use ($tournament): Tournament {
                $locked = Tournament::query()->lockForUpdate()->findOrFail($tournament->id);
                $startsAt = now();
                $duration = (int) ($locked->duration_minutes ?? 60);

                $locked->update([
                    'status' => 'running',
                    'starts_at' => $startsAt,
                    'ends_at' => $startsAt->copy()->addMinutes($duration),
                ]);

                return $locked->fresh();
            });
        }

        if ($tournament->format !== 'single_elimination') {
            $this->fail('Only single elimination is supported for now.');
        }

        // Strongest player first
        $players = $tournament->participants()->with('user')->get()
            ->sortByDesc(fn ($p) => $p->user->ratingForFormat($tournament->time_control))
            ->values();

        if (! in_array($players->count(), [4, 8, 16], true)) {
            $this->fail('A tournament needs 4, 8 or 16 players to start.');
        }

        return DB::transaction(function () use ($tournament, $players): Tournament {
            foreach ($players as $index => $participant) {
                $participant->update(['seed' => $index + 1]);
            }

            foreach (array_chunk($this->bracketOrder($players->count()), 2) as [$a, $b]) {
                $this->createGame($tournament, $players[$a - 1]->user_id, $players[$b - 1]->user_id, 1);
            }

            $tournament->update(['status' => 'running']);

            return $tournament;
        });
    }

    /**
     * Pairs an arena player with the closest-scoring available opponent.
     * Returns null while the player waits for someone else to join.
     */
    public function pairArena(Tournament $tournament, User $user): ?Game
    {
        $tournament = Tournament::query()->findOrFail($tournament->id);
        $this->finalizeArena($tournament);
        $tournament->refresh();

        if ($tournament->format !== 'arena') {
            $this->fail('Only arena tournaments support automatic pairing.');
        }

        if ($tournament->status !== 'running') {
            $this->fail('This tournament is not running.');
        }

        if ($tournament->ends_at !== null && $tournament->ends_at->isPast()) {
            $this->finalizeArena($tournament);
            $this->fail('This arena has already ended.');
        }

        return DB::transaction(function () use ($tournament, $user): ?Game {
            $locked = Tournament::query()->lockForUpdate()->findOrFail($tournament->id);
            $participant = $locked->participants()->where('user_id', $user->id)->first();

            if ($participant === null) {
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
                ->where('status', 'finished')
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
                ->where('status', 'finished')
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

            if ($locked === null || $locked->format !== 'arena' || $locked->status !== 'running') {
                return;
            }

            if ($locked->ends_at === null || $locked->ends_at->isFuture()) {
                return;
            }

            $locked->games()->where('status', 'pending')->update([
                'status' => 'aborted',
                'result_reason' => 'tournament_ended',
                'finished_at' => now(),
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
        });
    }

    public function cancel(Tournament $tournament): void
    {
        if (! in_array($tournament->status, ['draft', 'registration', 'running'], true)) {
            $this->fail('This tournament can no longer be cancelled.');
        }

        DB::transaction(function () use ($tournament): void {
            if ($tournament->entry_fee > 0) {
                foreach ($tournament->participants()->with('user')->get() as $participant) {
                    $this->wallets->credit(
                        $participant->user,
                        $tournament->entry_fee,
                        'refund',
                        'Tournament cancelled: '.$tournament->name,
                        ['tournament_id' => $tournament->id],
                    );
                }
            }

            $tournament->games()->where('status', 'pending')
                ->update(['status' => 'aborted', 'result_reason' => 'tournament_cancelled']);

            $tournament->participants()->update(['status' => 'cancelled']);
            $tournament->update(['status' => 'cancelled', 'prize_pool' => 0]);
        });
    }

    /**
     * Called every time a tournament game finishes.
     */
    public function advance(Tournament $tournament): void
    {
        if ($tournament->format === 'arena') {
            $fresh = Tournament::query()->find($tournament->id);

            if ($fresh === null) {
                return;
            }

            $this->syncArenaScores($fresh);

            if ($fresh->status === 'running') {
                $this->finalizeArena($fresh);
            }

            return;
        }

        if ($tournament->status !== 'running') {
            return;
        }

        $round = (int) $tournament->games()->max('round_number');

        // The latest game of each pair of players (a draw adds a replay)
        $pairings = $tournament->games()->where('round_number', $round)->orderBy('id')->get()
            ->groupBy(fn (Game $g) => min($g->white_player_id, $g->black_player_id).'-'.max($g->white_player_id, $g->black_player_id))
            ->values();

        foreach ($pairings as $games) {
            $last = $games->last();

            if ($last->status === 'finished' && $last->winner_id === null) {
                $this->createGame(
                    $tournament,
                    $last->black_player_id, // colours swapped
                    $last->white_player_id,
                    $round,
                    $games->count() >= 2 ? 'blitz' : null,
                );
            }
        }

        $results = $tournament->games()->where('round_number', $round)->get();

        if ($results->contains(fn (Game $g) => $g->status !== 'finished')) {
            return; // still waiting for some match
        }

        $winners = $pairings->map(fn ($games) => $games->last()->winner_id)->all();

        if (count($winners) === 1) {
            $this->finishTournament($tournament, $pairings->first()->last());

            return;
        }

        foreach (array_chunk($winners, 2) as [$white, $black]) {
            $this->createGame($tournament, $white, $black, $round + 1);
        }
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

    private function finishTournament(Tournament $tournament, Game $final): void
    {
        $loser = fn (Game $g) => $g->winner_id === $g->white_player_id
            ? $g->black_player_id
            : $g->white_player_id;

        // Players who lost a semi-final share third place
        $thirds = $tournament->games()
            ->where('round_number', $final->round_number - 1)
            ->whereNotNull('winner_id')
            ->get()
            ->map($loser)
            ->all();

        $places = [[$final->winner_id], [$loser($final)], $thirds];

        foreach ($places as $index => $userIds) {
            if ($userIds === []) {
                continue;
            }

            $share = $tournament->payout_scheme[$index] ?? 0;
            $prize = (int) floor($tournament->prize_pool * $share / 100 / count($userIds));

            $participants = $tournament->participants()->whereIn('user_id', $userIds)->with('user')->get();

            foreach ($participants as $participant) {
                $participant->update(['placement' => $index + 1, 'prize' => $prize]);

                if ($prize > 0) {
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
