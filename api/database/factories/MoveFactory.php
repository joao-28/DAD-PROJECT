<?php

namespace Database\Factories;

use App\Models\Game;
use App\Models\Move;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Move>
 */
class MoveFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'game_id' => Game::factory(),
            'player_id' => User::factory(),
            'number' => 1,
            'from_square' => 'c3',
            'to_square' => 'd4',
            'path' => null,
            'captured_squares' => null,
            'is_promotion' => false,
        ];
    }
}
