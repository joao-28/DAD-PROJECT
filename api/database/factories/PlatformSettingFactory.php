<?php

namespace Database\Factories;

use App\Models\PlatformSetting;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<PlatformSetting>
 */
class PlatformSettingFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'currency_name' => 'Dama',
            'eur_to_coins_rate' => 100,
            'payment_fee_percent' => 10,
            'tournament_rake_percent' => 10,
            'ranked_entry_fee' => 100,
            'min_withdraw_coins' => 100,
        ];
    }
}
