<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class UpdatePlatformSettingRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->role === 'admin';
    }

    /**
     * @return array<string, array<int, string>>
     */
    public function rules(): array
    {
        return [
            'currency_name' => ['required', 'string', 'max:32'],
            'eur_to_coins_rate' => ['required', 'integer', 'min:1', 'max:1000000'],
            'payment_fee_percent' => ['required', 'numeric', 'min:0', 'max:100'],
            'tournament_rake_percent' => ['required', 'numeric', 'min:0', 'max:100'],
            'ranked_entry_fee' => ['required', 'integer', 'min:0', 'max:1000000'],
            'min_withdraw_coins' => ['required', 'integer', 'min:0', 'max:1000000'],
        ];
    }
}
