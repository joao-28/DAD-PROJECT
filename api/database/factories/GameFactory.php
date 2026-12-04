<?php

namespace Database\Factories;

use App\Models\Game;
use App\Models\Tournament;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Game>
 */
class GameFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'white_player_id' => User::factory(),
            'black_player_id' => User::factory(),
            'winner_id' => null,
            'tournament_id' => null,
            'stage' => null,
            'round_number' => null,
            'time_control' => fake()->randomElement(['blitz', 'rapid', 'classical']),
            'status' => 'pending',
            'result' => null,
            'result_reason' => null,
            'is_rated' => false,
            'is_public' => true,
            'entry_fee' => 0,
            'prize' => 0,
            'started_at' => null,
            'finished_at' => null,
        ];
    }

    public function rated(): static
    {
        return $this->state(fn (array $attributes) => [
            'is_rated' => true,
            'entry_fee' => 100,
            'prize' => 200,
        ]);
    }

    public function inProgress(): static
    {
        return $this->state(fn (array $attributes) => [
            'status' => 'in_progress',
            'started_at' => now(),
        ]);
    }

    public function finished(string $result = 'white'): static
    {
        return $this->state(fn (array $attributes) => [
            'status' => 'finished',
            'result' => $result,
            'result_reason' => 'capture_all',
            'started_at' => now()->subHour(),
            'finished_at' => now(),
        ]);
    }

    public function forTournament(Tournament $tournament): static
    {
        return $this->state(fn (array $attributes) => [
            'tournament_id' => $tournament->id,
            'is_public' => true,
        ]);
    }

    public function private(): static
    {
        return $this->state(fn (array $attributes) => [
            'is_public' => false,
        ]);
    }
}
