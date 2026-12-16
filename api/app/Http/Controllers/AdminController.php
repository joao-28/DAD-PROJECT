<?php

namespace App\Http\Controllers;

use App\Http\Resources\WalletTransactionResource;
use App\Models\BugReport;
use App\Models\Game;
use App\Models\Tournament;
use App\Models\User;
use App\Models\Wallet;
use App\Models\WalletTransaction;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class AdminController extends Controller
{
    public function statistics()
    {
        Gate::authorize('viewAny', User::class);

        $since = now()->subDays(7);

        $completedByType = WalletTransaction::query()
            ->where('status', 'completed')
            ->selectRaw('type, SUM(amount) as total')
            ->groupBy('type')
            ->pluck('total', 'type');

        $sumFor = fn (string $type): int => (int) ($completedByType[$type] ?? 0);

        $pendingWithdrawals = WalletTransaction::query()
            ->where('type', 'withdraw')
            ->where('status', 'pending');

        $depositsEur = (int) WalletTransaction::query()
            ->where('type', 'deposit')
            ->where('status', 'completed')
            ->get(['metadata'])
            ->sum(fn (WalletTransaction $transaction): int => (int) ($transaction->metadata['eur'] ?? 0));

        $withdrawalsEur = (int) WalletTransaction::query()
            ->where('type', 'withdraw')
            ->where('status', 'completed')
            ->get(['metadata'])
            ->sum(fn (WalletTransaction $transaction): int => (int) ($transaction->metadata['payout_eur'] ?? 0));

        $entryFees = $sumFor('entry_fee');
        $prizes = $sumFor('prize');
        $refunds = $sumFor('refund');

        return response()->json([
            'data' => [
                'users' => [
                    'total' => User::query()->count(),
                    'admins' => User::query()->where('role', 'admin')->count(),
                    'banned' => User::query()->whereNotNull('banned_at')->count(),
                    'new_last_7_days' => User::query()->where('created_at', '>=', $since)->count(),
                ],
                'games' => [
                    'total' => Game::query()->count(),
                    'finished' => Game::query()->where('status', 'finished')->count(),
                    'in_progress' => Game::query()->where('status', 'in_progress')->count(),
                    'pending' => Game::query()->where('status', 'pending')->count(),
                    'aborted' => Game::query()->where('status', 'aborted')->count(),
                    'ranked' => Game::query()->where('is_rated', true)->whereNull('tournament_id')->count(),
                    'casual' => Game::query()->where('is_rated', false)->whereNull('tournament_id')->count(),
                    'tournament' => Game::query()->whereNotNull('tournament_id')->count(),
                    'last_7_days' => Game::query()->where('created_at', '>=', $since)->count(),
                    'by_time_control' => Game::query()
                        ->selectRaw('time_control, COUNT(*) as total')
                        ->groupBy('time_control')
                        ->pluck('total', 'time_control')
                        ->map(fn ($total): int => (int) $total),
                ],
                'tournaments' => [
                    'total' => Tournament::query()->count(),
                    'open_registration' => Tournament::query()->where('status', 'registration')->count(),
                    'running' => Tournament::query()->where('status', 'running')->count(),
                    'finished' => Tournament::query()->where('status', 'finished')->count(),
                ],
                'finance' => [
                    'total_wallets_balance' => (int) Wallet::query()->sum('balance'),
                    'total_transactions' => WalletTransaction::query()->count(),
                    'deposits_coins' => $sumFor('deposit'),
                    'deposits_eur' => $depositsEur,
                    'withdrawals_coins' => $sumFor('withdraw'),
                    'withdrawals_eur' => $withdrawalsEur,
                    'pending_withdrawals' => (clone $pendingWithdrawals)->count(),
                    'pending_withdrawals_coins' => (int) (clone $pendingWithdrawals)->sum('amount'),
                    'entry_fees_coins' => $entryFees,
                    'prizes_coins' => $prizes,
                    'refunds_coins' => $refunds,
                    'game_net_coins' => $entryFees - $prizes - $refunds,
                ],
                'support' => [
                    'open_bug_reports' => BugReport::query()->where('status', 'open')->count(),
                    'triaged_bug_reports' => BugReport::query()->where('status', 'triaged')->count(),
                    'total_bug_reports' => BugReport::query()->count(),
                ],
                'recent_transactions' => WalletTransactionResource::collection(
                    WalletTransaction::query()->with('user')->latest('id')->limit(5)->get(),
                )->resolve(),
                'recent_users' => User::query()
                    ->latest('id')
                    ->limit(5)
                    ->get()
                    ->map(fn (User $user): array => [
                        'id' => $user->id,
                        'name' => $user->name,
                        'email' => $user->email,
                        'role' => $user->role,
                        'is_banned' => $user->isBanned(),
                        'created_at' => $user->created_at?->toIso8601String(),
                    ])
                    ->values()
                    ->all(),
            ],
        ]);
    }

    public function transactions(Request $request)
    {
        Gate::authorize('viewAny', WalletTransaction::class);

        $filters = $request->validate([
            'type' => ['nullable', 'string', 'max:64'],
            'status' => ['nullable', 'string', 'max:64'],
            'direction' => ['nullable', 'string', 'max:16'],
            'search' => ['nullable', 'string', 'max:255'],
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date'],
        ]);

        $query = WalletTransaction::query()
            ->with('user')
            ->latest('id');

        foreach (['type', 'status', 'direction'] as $filter) {
            if (! empty($filters[$filter])) {
                $query->where($filter, $filters[$filter]);
            }
        }

        if (! empty($filters['search'])) {
            $term = $filters['search'];

            $query->whereHas('user', function ($query) use ($term): void {
                $query->where('name', 'like', "%{$term}%")
                    ->orWhere('email', 'like', "%{$term}%");
            });
        }

        if (! empty($filters['from'])) {
            $query->whereDate('created_at', '>=', $filters['from']);
        }

        if (! empty($filters['to'])) {
            $query->whereDate('created_at', '<=', $filters['to']);
        }

        return WalletTransactionResource::collection($query->paginate(30));
    }
}
