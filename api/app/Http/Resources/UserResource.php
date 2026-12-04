<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class UserResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'email' => $this->email,
            'role' => $this->role,
            'rating' => $this->rating !== null ? (int) $this->rating : null,
            'rating_deviation' => $this->rating_deviation !== null ? (int) $this->rating_deviation : null,
            'is_provisional' => $this->rating_deviation === null || (int) $this->rating_deviation > 110,
            'wallet' => $this->whenLoaded('wallet', fn () => $this->wallet !== null ? WalletResource::make($this->wallet) : null),
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
