<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\Auth;

class ShopItemResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $user = $request->user() ?? Auth::guard('sanctum')->user();
        $purchase = null;

        if ($user !== null && $this->relationLoaded('purchases')) {
            $purchase = $this->purchases->firstWhere('user_id', $user->id);
        }

        return [
            'id' => $this->id,
            'type' => $this->type,
            'key' => $this->key,
            'name' => $this->name,
            'description' => $this->description,
            'price' => (int) $this->price,
            'config' => $this->config,
            'sort' => (int) $this->sort,
            'owned' => (int) $this->price === 0 || $purchase !== null,
            'purchased_at' => $purchase?->created_at?->toIso8601String(),
        ];
    }
}
