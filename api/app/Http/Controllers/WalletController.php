<?php

namespace App\Http\Controllers;

use App\Http\Requests\StorePaymentRequest;
use App\Http\Requests\StoreWithdrawRequest;
use App\Http\Resources\WalletResource;
use App\Http\Resources\WalletTransactionResource;
use App\Models\PlatformSetting;
use App\Models\WalletTransaction;
use App\Services\PaymentGateway;
use App\Services\WalletService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class WalletController extends Controller
{
    public function __construct(
        private readonly WalletService $wallets,
        private readonly PaymentGateway $gateway,
    ) {}

    public function show(Request $request)
    {
        $wallet = $this->wallets->walletFor($request->user());

        Gate::authorize('view', $wallet);

        return new WalletResource($wallet);
    }

    public function transactions(Request $request)
    {
        $wallet = $this->wallets->walletFor($request->user());

        Gate::authorize('view', $wallet);

        $query = WalletTransaction::query()
            ->where('user_id', $request->user()->id)
            ->latest('id');

        foreach (['type', 'status'] as $filter) {
            if ($request->filled($filter)) {
                $query->where($filter, (string) $request->string($filter));
            }
        }

        return WalletTransactionResource::collection($query->paginate(20));
    }

    public function deposit(StorePaymentRequest $request)
    {
        $data = $request->validated();
        $settings = PlatformSetting::current();
        $user = $request->user();

        $result = $this->gateway->process('deposit', $data['type'], $data['reference'], (int) $data['value']);

        if (! $result['success']) {
            throw ValidationException::withMessages([
                'reference' => [$result['message'] ?? 'The payment gateway rejected the deposit.'],
            ]);
        }

        $rate = (int) $settings->eur_to_coins_rate;
        $feePercent = (float) $settings->payment_fee_percent;
        $coins = (int) floor((int) $data['value'] * $rate * (1 - $feePercent / 100));

        $transaction = DB::transaction(function () use ($user, $coins, $data, $result, $feePercent): WalletTransaction {
            $transaction = $this->wallets->credit(
                $user,
                $coins,
                'deposit',
                'Deposit via '.$data['type'],
                [
                    'eur' => (int) $data['value'],
                    'fee_percent' => $feePercent,
                ],
            );

            $transaction->update([
                'gateway' => $data['type'],
                'external_id' => $result['external_id'],
                'reference' => $data['reference'],
            ]);

            return $transaction;
        });

        return response()->json([
            'wallet' => WalletResource::make($this->wallets->walletFor($user)),
            'transaction' => WalletTransactionResource::make($transaction),
        ], 201);
    }

    public function withdraw(StoreWithdrawRequest $request)
    {
        $data = $request->validated();
        $settings = PlatformSetting::current();
        $user = $request->user();

        $rate = (int) $settings->eur_to_coins_rate;
        $feePercent = (float) $settings->payment_fee_percent;
        $coins = (int) $data['value'] * $rate;

        if ($coins < (int) $settings->min_withdraw_coins) {
            throw ValidationException::withMessages([
                'value' => ['The withdrawal is below the minimum amount.'],
            ]);
        }

        $wallet = $this->wallets->walletFor($user);

        if ($wallet->balance < $coins) {
            throw ValidationException::withMessages([
                'value' => ['Insufficient wallet balance for this withdrawal.'],
            ]);
        }

        $result = $this->gateway->process('withdraw', $data['type'], $data['reference'], (int) $data['value']);

        if (! $result['success']) {
            throw ValidationException::withMessages([
                'reference' => [$result['message'] ?? 'The payment gateway rejected the withdrawal.'],
            ]);
        }

        $payout = (int) floor((int) $data['value'] * (1 - $feePercent / 100));

        $transaction = DB::transaction(function () use ($user, $coins, $payout, $data, $result, $feePercent): WalletTransaction {
            $transaction = $this->wallets->debit(
                $user,
                $coins,
                'withdraw',
                'Withdrawal via '.$data['type'],
                [
                    'eur' => (int) $data['value'],
                    'payout_eur' => $payout,
                    'fee_percent' => $feePercent,
                ],
            );

            $transaction->update([
                'gateway' => $data['type'],
                'external_id' => $result['external_id'],
                'reference' => $data['reference'],
            ]);

            return $transaction;
        });

        return response()->json([
            'wallet' => WalletResource::make($this->wallets->walletFor($user)),
            'transaction' => WalletTransactionResource::make($transaction),
            'payout_eur' => $payout,
        ], 201);
    }
}
