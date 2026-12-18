<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class TournamentResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'description' => $this->description,
            'format' => $this->format,
            'time_control' => $this->time_control,
            'duration_minutes' => $this->duration_minutes !== null ? (int) $this->duration_minutes : null,
            'min_rating' => $this->min_rating !== null ? (int) $this->min_rating : null,
            'max_rating' => $this->max_rating !== null ? (int) $this->max_rating : null,
            'entry_fee' => (int) $this->entry_fee,
            'max_players' => (int) $this->max_players,
            'status' => $this->status,
            'starts_at' => $this->starts_at?->toIso8601String(),
            'ends_at' => $this->ends_at?->toIso8601String(),
            'prize_pool' => (int) $this->prize_pool,
            'payout_scheme' => $this->payout_scheme,
            'participants_count' => $this->whenCounted('participants'),
            'is_registered' => $this->when(array_key_exists('is_registered',
                $this->resource->getAttributes()),
                fn () => (bool) $this->is_registered, ),
            'participants' => TournamentParticipantResource::collection($this->whenLoaded('participants')),
            'games' => GameResource::collection($this->whenLoaded('games')),
            'created_by' => $this->whenLoaded('creator', fn () => $this->creator !== null ? UserResource::make($this->creator) : null),
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
