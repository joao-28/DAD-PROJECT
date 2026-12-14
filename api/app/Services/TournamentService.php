<?php

namespace App\Services;

use App\Models\Tournament;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class TournamentService
{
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
                $tournament->games()->create([
                    'white_player_id' => $players[$a - 1]->user_id,
                    'black_player_id' => $players[$b - 1]->user_id,
                    'round_number' => 1,
                    'time_control' => $tournament->time_control,
                    'status' => 'pending',
                    'is_rated' => true,
                    'is_public' => true,
                    'entry_fee' => 0,
                    'prize' => 0,
                ]);
            }

            $tournament->update(['status' => 'running']);

            return $tournament;
        });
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