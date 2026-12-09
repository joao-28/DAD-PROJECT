<?php

namespace App\Services;

use App\Models\Game;
use App\Models\RatingHistory;
use App\Models\User;

/**
 * Glicko-1 rating update (rating + rating deviation, constant volatility).
 *
 * Each format (blitz, rapid, classical) keeps its own rating. The legacy
 * users.rating column is still updated as an overall rating so existing
 * consumers keep working while the UI migrates to format-specific ladders.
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

        $format = User::normalizeRatingFormat((string) $game->time_control);

        $white = $game->whitePlayer()->firstOrFail();
        $black = $game->blackPlayer()->firstOrFail();

        $whiteFormatBefore = $this->snapshot($white, $format);
        $blackFormatBefore = $this->snapshot($black, $format);

        $whiteAfter = $this->update(
            $whiteFormatBefore['rating'],
            $whiteFormatBefore['deviation'],
            $blackFormatBefore['rating'],
            $whiteScore,
        );

        $blackAfter = $this->update(
            $blackFormatBefore['rating'],
            $blackFormatBefore['deviation'],
            $whiteFormatBefore['rating'],
            1 - $whiteScore,
        );

        // Keep the legacy overall rating in sync for older API consumers.
        $whiteOverall = $this->update(
            (int) $white->rating,
            (int) $white->rating_deviation,
            (int) $black->rating,
            $whiteScore,
        );

        $blackOverall = $this->update(
            (int) $black->rating,
            (int) $black->rating_deviation,
            (int) $white->rating,
            1 - $whiteScore,
        );

        RatingHistory::query()->create([
            'user_id' => $white->id,
            'game_id' => $game->id,
            'format' => $format,
            'rating_before' => $whiteFormatBefore['rating'],
            'rating_after' => $whiteAfter['rating'],
            'rating_deviation_before' => $whiteFormatBefore['deviation'],
            'rating_deviation_after' => $whiteAfter['deviation'],
            'volatility_before' => $white->rating_volatility,
            'volatility_after' => $white->rating_volatility,
        ]);

        RatingHistory::query()->create([
            'user_id' => $black->id,
            'game_id' => $game->id,
            'format' => $format,
            'rating_before' => $blackFormatBefore['rating'],
            'rating_after' => $blackAfter['rating'],
            'rating_deviation_before' => $blackFormatBefore['deviation'],
            'rating_deviation_after' => $blackAfter['deviation'],
            'volatility_before' => $black->rating_volatility,
            'volatility_after' => $black->rating_volatility,
        ]);

        $white->update([
            'rating_'.$format => $whiteAfter['rating'],
            'rating_'.$format.'_deviation' => $whiteAfter['deviation'],
            'rating' => $whiteOverall['rating'],
            'rating_deviation' => $whiteOverall['deviation'],
        ]);

        $black->update([
            'rating_'.$format => $blackAfter['rating'],
            'rating_'.$format.'_deviation' => $blackAfter['deviation'],
            'rating' => $blackOverall['rating'],
            'rating_deviation' => $blackOverall['deviation'],
        ]);
    }

    /**
     * @return array{rating: int, deviation: int}
     */
    private function snapshot(User $player, string $format): array
    {
        return [
            'rating' => $player->ratingForFormat($format),
            'deviation' => $player->ratingDeviationForFormat($format),
        ];
    }

    /**
     * @return array{rating: int, deviation: int}
     */
    private function update(int $rating, int $deviation, int $opponentRating, float $score): array
    {
        $g = $this->g((float) $deviation);
        $expected = $this->expected($rating, $opponentRating, $g);

        $dSquared = 1.0 / (self::Q ** 2 * $g ** 2 * $expected * (1 - $expected));
        $denominator = (1.0 / ($deviation ** 2)) + (1.0 / $dSquared);

        $newRating = $rating + (self::Q / $denominator) * $g * ($score - $expected);
        $newDeviation = sqrt(1.0 / $denominator);

        return [
            'rating' => max(self::MIN_RATING, (int) round($newRating)),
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
