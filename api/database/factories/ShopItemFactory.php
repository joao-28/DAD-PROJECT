<?php

namespace Database\Factories;

use App\Models\ShopItem;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ShopItem>
 */
class ShopItemFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'type' => 'theme',
            'key' => 'item-'.fake()->unique()->slug(2),
            'name' => fake()->words(2, true),
            'description' => fake()->sentence(),
            'price' => 100,
            'config' => [
                'light_square' => '#E8F2D8',
                'dark_square' => '#5F8F45',
                'frame' => '#2F4A22',
            ],
            'active' => true,
            'sort' => 0,
        ];
    }

    public function free(): static
    {
        return $this->state(fn (array $attributes): array => [
            'price' => 0,
        ]);
    }

    public function inactive(): static
    {
        return $this->state(fn (array $attributes): array => [
            'active' => false,
        ]);
    }
}
