<?php

namespace App\Http\Resources;

use App\Models\User;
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
            'photo_url' => $this->photo_url,
            'role' => $this->role,
            'banned_at' => $this->banned_at?->toIso8601String(),
            'ban_reason' => $this->ban_reason,
            'is_banned' => $this->banned_at !== null,
            'rating' => $this->rating !== null ? (int) $this->rating : null,
            'rating_deviation' => $this->rating_deviation !== null ? (int) $this->rating_deviation : null,
            'is_provisional' => $this->rating !== null && (int) $this->rating < 1200,
            'ratings' => collect(User::RATING_FORMATS)
                ->mapWithKeys(fn (string $format): array => [
                    $format => [
                        'rating' => $this->ratingForFormat($format),
                        'rating_deviation' => $this->ratingDeviationForFormat($format),
                        'is_provisional' => $this->ratingForFormat($format) < 1200,
                    ],
                ])
                ->all(),
            'wallet' => $this->whenLoaded('wallet', fn () => $this->wallet !== null ? WalletResource::make($this->wallet) : null),
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
