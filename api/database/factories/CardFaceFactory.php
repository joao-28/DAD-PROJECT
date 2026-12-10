<?php

namespace Database\Factories;

use App\Models\BoardTheme;
use App\Models\CardFace;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<CardFace>
 */
class CardFaceFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'board_theme_id' => BoardTheme::factory(),
            'face_image_url' => '/storage/themes/'.fake()->uuid().'.png',
            'role' => fake()->randomElement([
                'light_square',
                'dark_square',
                'white_piece',
                'black_piece',
                'white_king',
                'black_king',
            ]),
            'position' => fake()->numberBetween(0, 5),
        ];
    }
}
