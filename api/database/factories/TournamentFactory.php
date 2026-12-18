<?php

namespace Database\Factories;

use App\Models\Tournament;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Tournament>
 */
class TournamentFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => Str::title(fake()->unique()->words(3, true)),
            'description' => fake()->sentence(),
            'format' => 'single_elimination',
            'time_control' => 'blitz',
            'duration_minutes' => null,
            'min_rating' => null,
            'max_rating' => null,
            'entry_fee' => 100,
            'max_players' => 8,
            'status' => 'registration',
            'starts_at' => now()->addDays(3),
            'ends_at' => null,
            'prize_pool' => 0,
            'payout_scheme' => [60, 25, 15],
            'created_by' => User::factory()->admin(),
        ];
    }
}
