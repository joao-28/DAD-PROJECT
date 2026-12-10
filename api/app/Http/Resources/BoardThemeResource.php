<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class BoardThemeResource extends JsonResource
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
            'user_id' => $this->user_id,
            'is_global' => (bool) $this->is_global,
            'visibility' => $this->visibility,
            'owner' => $this->whenLoaded('user', fn () => UserResource::make($this->user)),
            'faces' => CardFaceResource::collection($this->whenLoaded('faces')),
            'faces_count' => $this->whenCounted('faces'),
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}
