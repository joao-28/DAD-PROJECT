<?php

namespace App\Models;

use Database\Factories\RatingHistoryFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'user_id',
    'game_id',
    'format',
    'rating_before',
    'rating_after',
    'rating_deviation_before',
    'rating_deviation_after',
    'volatility_before',
    'volatility_after',
])]
class RatingHistory extends Model
{
    /** @use HasFactory<RatingHistoryFactory> */
    use HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'rating_before' => 'integer',
            'rating_after' => 'integer',
            'rating_deviation_before' => 'integer',
            'rating_deviation_after' => 'integer',
            'volatility_before' => 'float',
            'volatility_after' => 'float',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function game(): BelongsTo
    {
        return $this->belongsTo(Game::class);
    }
}
