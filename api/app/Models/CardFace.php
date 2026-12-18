<?php

namespace App\Models;

use Database\Factories\CardFaceFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One image of a board theme. The `role` attribute is the checkers adaptation
 * of the Memory Game card face: it tells the UI which square or piece uses it.
 */
#[Fillable([
    'board_theme_id',
    'face_image_url',
    'role',
    'position',
])]
class CardFace extends Model
{
    /** @use HasFactory<CardFaceFactory> */
    use HasFactory;

    public function boardTheme(): BelongsTo
    {
        return $this->belongsTo(BoardTheme::class);
    }
}
