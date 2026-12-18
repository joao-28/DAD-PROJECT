<?php

namespace App\Policies;

use App\Models\User;
use App\Models\WalletTransaction;

/**
 * Withdrawals are reviewed manually, so only administrators may list and
 * settle pending transactions.
 */
class WalletTransactionPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->role === 'admin';
    }

    public function manage(User $user, WalletTransaction $transaction): bool
    {
        return $user->role === 'admin' && $transaction->type === 'withdraw';
    }
}
