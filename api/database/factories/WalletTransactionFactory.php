<?php

namespace Database\Factories;

use App\Models\User;
use App\Models\Wallet;
use App\Models\WalletTransaction;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<WalletTransaction>
 */
class WalletTransactionFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'wallet_id' => Wallet::factory(),
            'user_id' => User::factory(),
            'type' => 'deposit',
            'direction' => 'credit',
            'amount' => 500,
            'balance_after' => 500,
            'status' => 'completed',
            'gateway' => 'VISA',
            'external_id' => null,
            'reference' => null,
            'description' => null,
            'metadata' => null,
        ];
    }
}
