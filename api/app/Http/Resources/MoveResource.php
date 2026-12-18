<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class MoveResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'number' => (int) $this->number,
            'color' => ((int) $this->number) % 2 === 1 ? 'white' : 'black',
            'player' => $this->whenLoaded('player', fn () => $this->player !== null ? UserResource::make($this->player) : null),
            'from' => $this->from_square,
            'to' => $this->to_square,
            'path' => $this->path,
            'captured' => $this->captured_squares,
            'is_promotion' => (bool) $this->is_promotion,
            'promoted' => (bool) $this->is_promotion,
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
