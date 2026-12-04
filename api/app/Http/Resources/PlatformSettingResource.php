<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class PlatformSettingResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'currency_name' => $this->currency_name,
            'eur_to_coins_rate' => (int) $this->eur_to_coins_rate,
            'payment_fee_percent' => (float) $this->payment_fee_percent,
            'tournament_rake_percent' => (float) $this->tournament_rake_percent,
            'ranked_entry_fee' => (int) $this->ranked_entry_fee,
            'min_withdraw_coins' => (int) $this->min_withdraw_coins,
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}
