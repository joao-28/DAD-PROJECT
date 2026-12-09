<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A single row of the global ladder. The resource wraps an array with the
 * computed position and the player data, so the ranking query can decide how
 * to paginate and order the entries.
 */
class LadderEntryResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'position' => (int) $this->position,
            'user' => UserResource::make($this->user),
            'format' => $this->format,
            'rating' => (int) $this->rating,
            'rating_deviation' => (int) $this->rating_deviation,
            'is_provisional' => $this->rating_deviation === null || (int) $this->rating_deviation > 110,
            'games_played' => (int) $this->games_played,
        ];
    }
}
