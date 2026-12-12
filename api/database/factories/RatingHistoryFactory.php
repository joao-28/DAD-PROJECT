<?php

namespace Database\Factories;

use App\Models\Game;
use App\Models\RatingHistory;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<RatingHistory>
 */
class RatingHistoryFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'game_id' => Game::factory(),
            'format' => 'rapid',
            'rating_before' => 1000,
            'rating_after' => 1320,
            'rating_deviation_before' => 350,
            'rating_deviation_after' => 330,
            'volatility_before' => 0.06,
            'volatility_after' => 0.06,
        ];
    }
}
