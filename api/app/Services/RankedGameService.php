<?php

namespace App\Services;

use App\Models\Game;
use App\Models\PlatformSetting;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Creates games and applies the ranked entry fee to both players in the same
 * transaction. Only ranked games carry a game-level fee and prize; tournament
 * games leave both at zero because tournaments manage their own entry fee and
 * prize pool.
 */
class RankedGameService
{
    public function __construct(
        private readonly WalletService $wallets,
    ) {}

    /**
     * @return array{entry_fee: int, prize: int}
     */
    public function quote(): array
    {
        $settings = PlatformSetting::current();
        $entryFee = max(0, (int) $settings->ranked_entry_fee);
        $rake = max(0.0, min(100.0, (float) $settings->tournament_rake_percent));

        return [
            'entry_fee' => $entryFee,
            'prize' => (int) floor(2 * $entryFee * (100 - $rake) / 100),
        ];
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    public function create(array $attributes): Game
    {
        return DB::transaction(function () use ($attributes): Game {
            $isRanked = (bool) ($attributes['is_rated'] ?? false)
                && ($attributes['tournament_id'] ?? null) === null;

            if (! $isRanked) {
                return Game::query()->create([
                    ...$attributes,
                    'is_rated' => (bool) ($attributes['is_rated'] ?? false),
                    'entry_fee' => 0,
                    'prize' => 0,
                ]);
            }

            $quote = $this->quote();

            $game = Game::query()->create([
                ...$attributes,
                'is_rated' => true,
                'is_public' => true,
                'entry_fee' => $quote['entry_fee'],
                'prize' => $quote['prize'],
            ]);

            if ($quote['entry_fee'] > 0) {
                foreach ([$game->white_player_id, $game->black_player_id] as $playerId) {
                    $this->chargeEntryFee(
                        User::query()->findOrFail($playerId),
                        $game,
                        $quote['entry_fee'],
                    );
                }
            }

            return $game;
        });
    }

    private function chargeEntryFee(User $player, Game $game, int $entryFee): void
    {
        try {
            $this->wallets->debit(
                $player,
                $entryFee,
                'entry_fee',
                'Ranked entry fee',
                [
                    'game_id' => $game->id,
                    'entry_fee' => $entryFee,
                    'prize' => (int) $game->prize,
                ],
            );
        } catch (ValidationException $exception) {
            if (array_key_exists('amount', $exception->errors())) {
                throw ValidationException::withMessages([
                    'balance' => ['Insufficient wallet balance to pay the ranked entry fee.'],
                ]);
            }

            throw $exception;
        }
    }
}
