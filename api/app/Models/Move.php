<?php

namespace App\Models;

use Database\Factories\MoveFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'game_id',
    'player_id',
    'number',
    'from_square',
    'to_square',
    'path',
    'captured_squares',
    'is_promotion',
])]
class Move extends Model
{
    /** @use HasFactory<MoveFactory> */
    use HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'number' => 'integer',
            'path' => 'array',
            'captured_squares' => 'array',
            'is_promotion' => 'boolean',
        ];
    }

    public function game(): BelongsTo
    {
        return $this->belongsTo(Game::class);
    }

    public function player(): BelongsTo
    {
        return $this->belongsTo(User::class, 'player_id');
    }
}
