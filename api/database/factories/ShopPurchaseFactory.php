<?php

namespace Database\Factories;

use App\Models\ShopItem;
use App\Models\ShopPurchase;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ShopPurchase>
 */
class ShopPurchaseFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'shop_item_id' => ShopItem::factory(),
            'price_paid' => 100,
        ];
    }
}
