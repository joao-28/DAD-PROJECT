<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class GameResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'status' => $this->status,
            'round_number' => $this->round_number,
            'tournament_id' => $this->tournament_id,
            'time_control' => $this->time_control,
            'is_rated' => (bool) $this->is_rated,
            'is_public' => (bool) $this->is_public,
            'result' => $this->result,
            'result_reason' => $this->result_reason,
            'entry_fee' => (int) $this->entry_fee,
            'prize' => (int) $this->prize,
            'white_player' => $this->whenLoaded('whitePlayer', fn () => UserResource::make($this->whitePlayer)),
            'black_player' => $this->whenLoaded('blackPlayer', fn () => UserResource::make($this->blackPlayer)),
            'winner' => $this->whenLoaded('winner', fn () => $this->winner !== null ? UserResource::make($this->winner) : null),
            'tournament' => $this->whenLoaded('tournament', fn () => $this->tournament !== null ? TournamentResource::make($this->tournament) : null),
            'moves' => MoveResource::collection($this->whenLoaded('moves')),
            'moves_count' => $this->whenCounted('moves'),
            'history_available' => $this->history_saved_at !== null,
            'rating_delta' => $this->whenLoaded('ratingHistories', function () {
                $history = $this->ratingHistories->first();

                return $history !== null
                    ? (int) $history->rating_after - (int) $history->rating_before
                    : null;
            }),
            'started_at' => $this->started_at?->toIso8601String(),
            'finished_at' => $this->finished_at?->toIso8601String(),
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
