<?php

namespace App\Services;

use App\Models\Game;
use App\Models\User;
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
        private readonly WalletService $wallets,
    ) {}

    public function finish(Game $game, string $result, ?string $reason = null): Game
    {
        return DB::transaction(function () use ($game, $result, $reason): Game {
            $game = Game::query()->lockForUpdate()->findOrFail($game->id);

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

    public function abort(Game $game, ?string $reason = null): Game
    {
        return DB::transaction(function () use ($game, $reason): Game {
            $game = Game::query()->lockForUpdate()->findOrFail($game->id);

            if (in_array($game->status, ['finished', 'aborted'], true)) {
                return $game;
            }

            $game->update([
                'status' => 'aborted',
                'result' => null,
                'result_reason' => $reason ?: 'abort',
                'finished_at' => now(),
            ]);

            $this->settleRankedMoney($game);

            if ($game->tournament_id !== null) {
                $this->tournaments->advance($game->tournament);
            }

            return $game;
        });
    }

    private function settle(Game $game): void
    {
        if ($game->tournament_id === null) {
            $this->settleRankedMoney($game);
        }

        if ($game->is_rated) {
            $this->ratings->apply($game);
        }
    }

    /**
     * A ranked winner receives the advertised prize; a draw or abort gives
     * both players their entry fee back.
     */
    private function settleRankedMoney(Game $game): void
    {
        $entryFee = (int) $game->entry_fee;
        $prize = (int) $game->prize;

        if ($entryFee <= 0 && $prize <= 0) {
            return;
        }

        if ($game->status === 'aborted' || $game->winner_id === null) {
            if ($entryFee > 0) {
                $reason = $game->status === 'aborted'
                    ? ($game->result_reason ?: 'abort')
                    : ($game->result_reason ?? 'draw');

                foreach ([$game->white_player_id, $game->black_player_id] as $playerId) {
                    $this->creditPlayer(
                        $playerId,
                        $entryFee,
                        'refund',
                        'Ranked entry fee refund',
                        [
                            'game_id' => $game->id,
                            'reason' => $reason,
                        ],
                    );
                }
            }

            return;
        }

        if ($prize > 0) {
            $this->creditPlayer(
                $game->winner_id,
                $prize,
                'prize',
                'Ranked prize',
                [
                    'game_id' => $game->id,
                    'entry_fee' => $entryFee,
                ],
            );
        }
    }

    /**
     * @param  array<string, mixed>  $metadata
     */
    private function creditPlayer(
        ?int $playerId,
        int $amount,
        string $type,
        string $description,
        array $metadata,
    ): void {
        if ($playerId === null) {
            return;
        }

        $player = User::query()->find($playerId);

        if ($player !== null) {
            $this->wallets->credit($player, $amount, $type, $description, $metadata);
        }
    }
}
