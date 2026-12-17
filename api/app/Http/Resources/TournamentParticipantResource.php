<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class TournamentParticipantResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'tournament' => $this->whenLoaded('tournament', fn () => TournamentResource::make($this->tournament)),
            'user' => $this->whenLoaded('user', fn () => $this->user !== null ? UserResource::make($this->user) : null),
            'seed' => $this->seed !== null ? (int) $this->seed : null,
            'score' => (int) $this->score,
            'wins' => (int) $this->wins,
            'status' => $this->status,
            'placement' => $this->placement !== null ? (int) $this->placement : null,
            'prize' => (int) $this->prize,
            'registered_at' => $this->registered_at?->toIso8601String(),
        ];
    }
}
