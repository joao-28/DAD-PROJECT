<?php

namespace App\Services;

use App\Models\Game;
use App\Models\Tournament;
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