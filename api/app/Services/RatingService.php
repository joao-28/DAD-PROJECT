<?php

namespace App\Services;

use App\Models\Game;
use App\Models\RatingHistory;
use App\Models\User;

/**
 * Classic Elo update, tracked independently for each time control.
 *
 * Each format uses the documented K-factor: 40 for provisional players (fewer
 * than ten rated games or rating below 1200), 32 between 1200 and 1799, and 16
 * from 1800 onwards. A match uses a single K = max(Ka, Kb) for both players so
 * the rating exchange stays zero-sum.
 *
 * The legacy users.rating column is updated as an overall Elo so older
 * consumers keep working while the UI moves to the per-format ladders.
 */
class RatingService
{
    private const MIN_RATING = 100;

    private const PROVISIONAL_GAMES = 10;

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

        $whiteFormatBefore = $white->ratingForFormat($format);
        $blackFormatBefore = $black->ratingForFormat($format);
        $whiteFormatGames = $this->ratedGames($white, $format);
        $blackFormatGames = $this->ratedGames($black, $format);

        $whiteFormatAfter = $this->update(
            $whiteFormatBefore,
            $whiteFormatGames,
            $blackFormatBefore,
            $blackFormatGames,
            $whiteScore,
        );

        $blackFormatAfter = $this->update(
            $blackFormatBefore,
            $blackFormatGames,
            $whiteFormatBefore,
            $whiteFormatGames,
            1 - $whiteScore,
        );

        $whiteOverallBefore = (int) $white->rating;
        $blackOverallBefore = (int) $black->rating;
        $whiteOverallGames = $this->ratedGames($white, null);
        $blackOverallGames = $this->ratedGames($black, null);

        $whiteOverallAfter = $this->update(
            $whiteOverallBefore,
            $whiteOverallGames,
            $blackOverallBefore,
            $blackOverallGames,
            $whiteScore,
        );

        $blackOverallAfter = $this->update(
            $blackOverallBefore,
            $blackOverallGames,
            $whiteOverallBefore,
            $whiteOverallGames,
            1 - $whiteScore,
        );

        RatingHistory::query()->create([
            'user_id' => $white->id,
            'game_id' => $game->id,
            'format' => $format,
            'rating_before' => $whiteFormatBefore,
            'rating_after' => $whiteFormatAfter,
            'rating_deviation_before' => $white->ratingDeviationForFormat($format),
            'rating_deviation_after' => $white->ratingDeviationForFormat($format),
            'volatility_before' => $white->rating_volatility,
            'volatility_after' => $white->rating_volatility,
        ]);

        RatingHistory::query()->create([
            'user_id' => $black->id,
            'game_id' => $game->id,
            'format' => $format,
            'rating_before' => $blackFormatBefore,
            'rating_after' => $blackFormatAfter,
            'rating_deviation_before' => $black->ratingDeviationForFormat($format),
            'rating_deviation_after' => $black->ratingDeviationForFormat($format),
            'volatility_before' => $black->rating_volatility,
            'volatility_after' => $black->rating_volatility,
        ]);

        $white->update([
            'rating_'.$format => $whiteFormatAfter,
            'rating' => $whiteOverallAfter,
        ]);

        $black->update([
            'rating_'.$format => $blackFormatAfter,
            'rating' => $blackOverallAfter,
        ]);
    }

    private function update(
        int $rating,
        int $ratedGames,
        int $opponentRating,
        int $opponentRatedGames,
        float $score,
    ): int {
        $kFactor = max(
            $this->kFactor($rating, $ratedGames),
            $this->kFactor($opponentRating, $opponentRatedGames),
        );

        $expected = 1.0 / (1.0 + 10 ** (($opponentRating - $rating) / 400));

        return max(self::MIN_RATING, (int) round($rating + $kFactor * ($score - $expected)));
    }

    private function kFactor(int $rating, int $ratedGames): int
    {
        if ($ratedGames < self::PROVISIONAL_GAMES || $rating < 1200) {
            return 40;
        }

        if ($rating < 1800) {
            return 32;
        }

        return 16;
    }

    private function ratedGames(User $player, ?string $format): int
    {
        return RatingHistory::query()
            ->where('user_id', $player->id)
            ->when($format !== null, fn ($query) => $query->where('format', $format))
            ->count();
    }
}
