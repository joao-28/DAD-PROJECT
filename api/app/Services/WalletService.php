<?php

namespace App\Services;

use App\Models\User;
use App\Models\Wallet;
use App\Models\WalletTransaction;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Single entry point for every wallet balance change. All operations are
 * recorded in wallet_transactions so the ledger stays a complete audit trail.
 */
class WalletService
{
    public function walletFor(User $user): Wallet
    {
        return Wallet::query()->firstOrCreate(
            ['user_id' => $user->id],
            ['balance' => 0],
        );
    }

    /**
     * @param  array<string, mixed>  $metadata
     */
    public function credit(
        User $user,
        int $amount,
        string $type,
        ?string $description = null,
        array $metadata = [],
    ): WalletTransaction {
        if ($amount < 0) {
            throw ValidationException::withMessages(['amount' => ['The amount must be positive.']]);
        }

        return DB::transaction(function () use ($user, $amount, $type, $description, $metadata): WalletTransaction {
            $wallet = $this->lockWallet($user);

            $wallet->balance += $amount;
            $wallet->save();

            return $wallet->transactions()->create([
                'user_id' => $user->id,
                'type' => $type,
                'direction' => 'credit',
                'amount' => $amount,
                'balance_after' => $wallet->balance,
                'status' => 'completed',
                'description' => $description,
                'metadata' => $metadata === [] ? null : $metadata,
            ]);
        });
    }

    /**
     * @param  array<string, mixed>  $metadata
     */
    public function debit(
        User $user,
        int $amount,
        string $type,
        ?string $description = null,
        array $metadata = [],
    ): WalletTransaction {
        if ($amount < 0) {
            throw ValidationException::withMessages(['amount' => ['The amount must be positive.']]);
        }

        return DB::transaction(function () use ($user, $amount, $type, $description, $metadata): WalletTransaction {
            $wallet = $this->lockWallet($user);

            if ($wallet->balance < $amount) {
                throw ValidationException::withMessages([
                    'amount' => ['Insufficient wallet balance.'],
                ]);
            }

            $wallet->balance -= $amount;
            $wallet->save();

            return $wallet->transactions()->create([
                'user_id' => $user->id,
                'type' => $type,
                'direction' => 'debit',
                'amount' => $amount,
                'balance_after' => $wallet->balance,
                'status' => 'completed',
                'description' => $description,
                'metadata' => $metadata === [] ? null : $metadata,
            ]);
        });
    }

    private function lockWallet(User $user): Wallet
    {
        $wallet = Wallet::query()
            ->where('user_id', $user->id)
            ->lockForUpdate()
            ->first();

        if ($wallet === null) {
            $wallet = Wallet::query()->create([
                'user_id' => $user->id,
                'balance' => 0,
            ]);
        }

        return $wallet;
    }
}
