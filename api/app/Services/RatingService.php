<?php

namespace App\Services;

use App\Models\Game;
use App\Models\RatingHistory;
use App\Models\User;

/**
 * Glicko-1 rating update (rating + rating deviation, constant volatility).
 *
 * This is the algorithm assumed by the current schema. The team still has to
 * confirm Glicko vs classic Elo and the initial values; until then this service
 * is the single place where the formula lives.
 */
class RatingService
{
    private const Q = 0.0057564629;

    private const MIN_RATING = 100;

    private const MIN_DEVIATION = 30;

    private const MAX_DEVIATION = 350;

    public function apply(Game $game): void
    {
        if (! $game->is_rated) {
            return;
        }

        $whiteScore = match ($game->result) {
            'white' => 1.0,
            'black' => 0.0,
            'draw' => 0.5,
            default => null,
        };

        if ($whiteScore === null) {
            return;
        }

        if (RatingHistory::query()->where('game_id', $game->id)->exists()) {
            return;
        }

        $white = $game->whitePlayer()->firstOrFail();
        $black = $game->blackPlayer()->firstOrFail();

        $whiteAfter = $this->update($white, $black, $whiteScore);
        $blackAfter = $this->update($black, $white, 1 - $whiteScore);

        RatingHistory::query()->create([
            'user_id' => $white->id,
            'game_id' => $game->id,
            'rating_before' => $white->rating,
            'rating_after' => $whiteAfter['rating'],
            'rating_deviation_before' => $white->rating_deviation,
            'rating_deviation_after' => $whiteAfter['deviation'],
            'volatility_before' => $white->rating_volatility,
            'volatility_after' => $white->rating_volatility,
        ]);

        RatingHistory::query()->create([
            'user_id' => $black->id,
            'game_id' => $game->id,
            'rating_before' => $black->rating,
            'rating_after' => $blackAfter['rating'],
            'rating_deviation_before' => $black->rating_deviation,
            'rating_deviation_after' => $blackAfter['deviation'],
            'volatility_before' => $black->rating_volatility,
            'volatility_after' => $black->rating_volatility,
        ]);

        $white->update([
            'rating' => $whiteAfter['rating'],
            'rating_deviation' => $whiteAfter['deviation'],
        ]);

        $black->update([
            'rating' => $blackAfter['rating'],
            'rating_deviation' => $blackAfter['deviation'],
        ]);
    }

    /**
     * @return array{rating: int, deviation: int}
     */
    private function update(User $player, User $opponent, float $score): array
    {
        $deviation = (float) $player->rating_deviation;
        $g = $this->g($deviation);
        $expected = $this->expected((int) $player->rating, (int) $opponent->rating, $g);

        $dSquared = 1.0 / (self::Q ** 2 * $g ** 2 * $expected * (1 - $expected));
        $denominator = (1.0 / ($deviation ** 2)) + (1.0 / $dSquared);

        $rating = $player->rating + (self::Q / $denominator) * $g * ($score - $expected);
        $newDeviation = sqrt(1.0 / $denominator);

        return [
            'rating' => max(self::MIN_RATING, (int) round($rating)),
            'deviation' => (int) round(min(self::MAX_DEVIATION, max(self::MIN_DEVIATION, $newDeviation))),
        ];
    }

    private function g(float $deviation): float
    {
        return 1.0 / sqrt(1.0 + (3.0 * self::Q ** 2 * $deviation ** 2) / (M_PI ** 2));
    }

    private function expected(int $rating, int $opponentRating, float $g): float
    {
        return 1.0 / (1.0 + 10 ** (-$g * ($rating - $opponentRating) / 400));
    }
}
