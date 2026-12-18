<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class CardFaceResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'board_theme_id' => $this->board_theme_id,
            'face_image_url' => $this->face_image_url,
            'role' => $this->role,
            'position' => (int) $this->position,
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
