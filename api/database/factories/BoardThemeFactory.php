<?php

namespace Database\Factories;

use App\Models\BoardTheme;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<BoardTheme>
 */
class BoardThemeFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => 'Tema '.fake()->unique()->words(2, true),
            'description' => fake()->optional()->sentence(),
            'user_id' => User::factory(),
            'is_global' => false,
            'visibility' => 'private',
        ];
    }

    public function public(): static
    {
        return $this->state(fn (array $attributes): array => [
            'visibility' => 'public',
        ]);
    }

    public function global(): static
    {
        return $this->state(fn (array $attributes): array => [
            'visibility' => 'public',
            'is_global' => true,
        ]);
    }
}
