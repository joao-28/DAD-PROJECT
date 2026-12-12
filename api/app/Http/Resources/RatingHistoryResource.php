<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class RatingHistoryResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'game_id' => $this->game_id,
            'format' => $this->format,
            'rating_before' => (int) $this->rating_before,
            'rating_after' => (int) $this->rating_after,
            'rating_delta' => (int) $this->rating_after - (int) $this->rating_before,
            'rating_deviation_before' => (int) $this->rating_deviation_before,
            'rating_deviation_after' => (int) $this->rating_deviation_after,
            'volatility_before' => (float) $this->volatility_before,
            'volatility_after' => (float) $this->volatility_after,
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
