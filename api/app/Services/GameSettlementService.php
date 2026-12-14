<?php

namespace App\Services;

use App\Models\Game;
use Illuminate\Support\Facades\DB;

/**
 * Applies the financial and rating consequences of a finished game exactly
 * once. Both the player-facing action endpoint and the internal WebSocket
 * callback go through this service.
 */
class GameSettlementService
{
        public function __construct(
        private readonly RatingService $ratings,
        private readonly TournamentService $tournaments,
    ) {}

    public function finish(Game $game, string $result, ?string $reason = null): Game
    {
        return DB::transaction(function () use ($game, $result, $reason): Game {
            $game->refresh();

            if (in_array($game->status, ['finished', 'aborted'], true)) {
                return $game;
            }

            $winnerId = match ($result) {
                'white' => $game->white_player_id,
                'black' => $game->black_player_id,
                default => null,
            };

            $game->update([
                'status' => 'finished',
                'winner_id' => $winnerId,
                'result' => $result,
                'result_reason' => $reason,
                'started_at' => $game->started_at ?? now(),
                'finished_at' => now(),
            ]);

            if ($game->tournament_id !== null) {
                $this->tournaments->advance($game->tournament);
            }

            $this->settle($game);

            return $game;
        });
    }

    public function abort(Game $game): Game
    {
        return DB::transaction(function () use ($game): Game {
            $game->refresh();

            if (in_array($game->status, ['finished', 'aborted'], true)) {
                return $game;
            }

            $game->update([
                'status' => 'aborted',
                'result' => null,
                'result_reason' => 'abort',
                'finished_at' => now(),
            ]);

            return $game;
        });
    }

    private function settle(Game $game): void
    {
        if (! $game->is_rated) {
            return;
        }

        // Ranked games are free to play: the result only affects rating.
        $this->ratings->apply($game);
    }
}
