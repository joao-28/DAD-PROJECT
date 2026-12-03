<?php

namespace App\Models;

use Database\Factories\PlatformSettingFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

#[Fillable([
    'currency_name',
    'eur_to_coins_rate',
    'payment_fee_percent',
    'tournament_rake_percent',
    'ranked_entry_fee',
    'min_withdraw_coins',
])]
class PlatformSetting extends Model
{
    /** @use HasFactory<PlatformSettingFactory> */
    use HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'eur_to_coins_rate' => 'integer',
            'payment_fee_percent' => 'float',
            'tournament_rake_percent' => 'float',
            'ranked_entry_fee' => 'integer',
            'min_withdraw_coins' => 'integer',
        ];
    }

    public static function current(): self
    {
        return static::query()->firstOrCreate([], [
            'currency_name' => 'Dama',
            'eur_to_coins_rate' => 100,
            'payment_fee_percent' => 10,
            'tournament_rake_percent' => 10,
            'ranked_entry_fee' => 100,
            'min_withdraw_coins' => 100,
        ]);
    }
}
