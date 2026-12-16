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

    /**
     * Balance that is not already committed to a pending withdrawal.
     */
    public function availableBalance(User $user): int
    {
        $wallet = $this->walletFor($user);

        return max(0, $wallet->balance - $this->pendingWithdrawalsTotal($user));
    }

    /**
     * Records a withdrawal request without moving any coins. An administrator
     * must approve it before the wallet is debited.
     *
     * @param  array<string, mixed>  $metadata
     */
    public function requestWithdrawal(
        User $user,
        int $amount,
        ?string $description = null,
        array $metadata = [],
    ): WalletTransaction {
        if ($amount < 0) {
            throw ValidationException::withMessages(['amount' => ['The amount must be positive.']]);
        }

        return DB::transaction(function () use ($user, $amount, $description, $metadata): WalletTransaction {
            $wallet = $this->lockWallet($user);
            $available = $wallet->balance - $this->pendingWithdrawalsTotal($user);

            if ($available < $amount) {
                throw ValidationException::withMessages([
                    'value' => ['Insufficient wallet balance for this withdrawal.'],
                ]);
            }

            return $wallet->transactions()->create([
                'user_id' => $user->id,
                'type' => 'withdraw',
                'direction' => 'debit',
                'amount' => $amount,
                'balance_after' => $wallet->balance,
                'status' => 'pending',
                'description' => $description,
                'metadata' => $metadata === [] ? null : $metadata,
            ]);
        });
    }

    /**
     * Approves a pending withdrawal and only then debits the wallet.
     */
    public function approveWithdrawal(
        WalletTransaction $transaction,
        ?User $admin = null,
        ?string $externalId = null,
    ): WalletTransaction {
        return DB::transaction(function () use ($transaction, $admin, $externalId): WalletTransaction {
            $locked = WalletTransaction::query()->lockForUpdate()->findOrFail($transaction->id);

            $this->ensurePendingWithdrawal($locked);

            $wallet = Wallet::query()->lockForUpdate()->findOrFail($locked->wallet_id);

            if ($wallet->balance < $locked->amount) {
                throw ValidationException::withMessages([
                    'amount' => ['Insufficient wallet balance for this withdrawal.'],
                ]);
            }

            $wallet->balance -= $locked->amount;
            $wallet->save();

            $metadata = $locked->metadata ?? [];
            $metadata['approved_by'] = $admin?->id;
            $metadata['approved_at'] = now()->toIso8601String();

            $locked->update([
                'status' => 'completed',
                'balance_after' => $wallet->balance,
                'external_id' => $externalId ?? $locked->external_id,
                'metadata' => $metadata,
            ]);

            return $locked;
        });
    }

    /**
     * Rejects a pending withdrawal. The wallet is left untouched.
     */
    public function rejectWithdrawal(
        WalletTransaction $transaction,
        ?User $admin = null,
        ?string $reason = null,
    ): WalletTransaction {
        return DB::transaction(function () use ($transaction, $admin, $reason): WalletTransaction {
            $locked = WalletTransaction::query()->lockForUpdate()->findOrFail($transaction->id);

            $this->ensurePendingWithdrawal($locked);

            $metadata = $locked->metadata ?? [];
            $metadata['rejected_by'] = $admin?->id;
            $metadata['rejected_at'] = now()->toIso8601String();

            if ($reason !== null && $reason !== '') {
                $metadata['rejection_reason'] = $reason;
            }

            $locked->update([
                'status' => 'rejected',
                'metadata' => $metadata,
            ]);

            return $locked;
        });
    }

    private function pendingWithdrawalsTotal(User $user): int
    {
        return (int) WalletTransaction::query()
            ->where('user_id', $user->id)
            ->where('type', 'withdraw')
            ->where('status', 'pending')
            ->sum('amount');
    }

    private function ensurePendingWithdrawal(WalletTransaction $transaction): void
    {
        if ($transaction->type !== 'withdraw' || $transaction->status !== 'pending') {
            throw ValidationException::withMessages([
                'status' => ['This withdrawal is not pending.'],
            ]);
        }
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
