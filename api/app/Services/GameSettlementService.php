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
        private readonly WalletService $wallets,
        private readonly RatingService $ratings,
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

            if ($game->is_rated && $game->entry_fee > 0) {
                $this->refundEntryFees($game);
            }

            return $game;
        });
    }

    private function settle(Game $game): void
    {
        if (! $game->is_rated) {
            return;
        }

        if ($game->result === 'draw') {
            if ($game->entry_fee > 0) {
                $this->refundEntryFees($game);
            }

            $this->ratings->apply($game);

            return;
        }

        if ($game->winner_id !== null && $game->prize > 0) {
            $this->wallets->credit(
                $game->winner,
                (int) $game->prize,
                'prize',
                'Ranked prize',
                ['game_id' => $game->id],
            );
        }

        $this->ratings->apply($game);
    }

    private function refundEntryFees(Game $game): void
    {
        $this->wallets->credit(
            $game->whitePlayer,
            (int) $game->entry_fee,
            'refund',
            'Entry fee refund',
            ['game_id' => $game->id],
        );

        $this->wallets->credit(
            $game->blackPlayer,
            (int) $game->entry_fee,
            'refund',
            'Entry fee refund',
            ['game_id' => $game->id],
        );
    }
}
