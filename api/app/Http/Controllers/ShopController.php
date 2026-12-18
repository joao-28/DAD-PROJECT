<?php

namespace App\Http\Controllers;

use App\Http\Resources\ShopItemResource;
use App\Http\Resources\WalletResource;
use App\Models\ShopItem;
use App\Models\ShopPurchase;
use App\Services\WalletService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ShopController extends Controller
{
    public function __construct(
        private readonly WalletService $wallets,
    ) {}

    public function index(Request $request)
    {
        $user = $request->user() ?? Auth::guard('sanctum')->user();
        $query = ShopItem::query()
            ->where('active', true)
            ->orderBy('sort')
            ->orderBy('id');

        if ($user !== null) {
            $query->with(['purchases' => fn ($query) => $query->where('user_id', $user->id)]);
        }

        return ShopItemResource::collection($query->get());
    }

    public function purchase(Request $request, ShopItem $shopItem)
    {
        abort_unless($shopItem->active, 404);

        $user = $request->user();

        $result = DB::transaction(function () use ($user, $shopItem): array {
            $existing = ShopPurchase::query()
                ->where('user_id', $user->id)
                ->where('shop_item_id', $shopItem->id)
                ->lockForUpdate()
                ->first();

            if ($existing !== null || (int) $shopItem->price === 0) {
                return [
                    'item' => $shopItem->load([
                        'purchases' => fn ($query) => $query->where('user_id', $user->id),
                    ]),
                    'wallet' => $this->wallets->walletFor($user),
                    'created' => false,
                ];
            }

            $wallet = $this->wallets->walletFor($user);

            if ($wallet->balance < $shopItem->price) {
                throw ValidationException::withMessages([
                    'balance' => ['Saldo insuficiente para comprar este item.'],
                ]);
            }

            $this->wallets->debit(
                $user,
                (int) $shopItem->price,
                'purchase',
                "Compra na loja: {$shopItem->name}",
                ['shop_item_id' => $shopItem->id, 'key' => $shopItem->key],
            );

            ShopPurchase::query()->create([
                'user_id' => $user->id,
                'shop_item_id' => $shopItem->id,
                'price_paid' => (int) $shopItem->price,
            ]);

            return [
                'item' => $shopItem->load([
                    'purchases' => fn ($query) => $query->where('user_id', $user->id),
                ]),
                'wallet' => $this->wallets->walletFor($user),
                'created' => true,
            ];
        });

        return response()->json([
            'item' => ShopItemResource::make($result['item']),
            'wallet' => WalletResource::make($result['wallet']),
        ], $result['created'] ? 201 : 200);
    }
}
