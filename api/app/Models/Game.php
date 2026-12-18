<?php

namespace App\Models;

use Database\Factories\GameFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable([
    'white_player_id',
    'black_player_id',
    'winner_id',
    'board_theme_id',
    'tournament_id',
    'stage',
    'round_number',
    'time_control',
    'status',
    'result',
    'result_reason',
    'is_rated',
    'is_public',
    'entry_fee',
    'prize',
    'started_at',
    'finished_at',
    'external_id',
    'history_saved_at',
])]
class Game extends Model
{
    /** @use HasFactory<GameFactory> */
    use HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'round_number' => 'integer',
            'is_rated' => 'boolean',
            'is_public' => 'boolean',
            'entry_fee' => 'integer',
            'prize' => 'integer',
            'started_at' => 'datetime',
            'finished_at' => 'datetime',
            'history_saved_at' => 'datetime',
        ];
    }

    public function whitePlayer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'white_player_id');
    }

    public function blackPlayer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'black_player_id');
    }

    public function winner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'winner_id');
    }

    public function boardTheme(): BelongsTo
    {
        return $this->belongsTo(BoardTheme::class);
    }

    public function tournament(): BelongsTo
    {
        return $this->belongsTo(Tournament::class);
    }

    public function moves(): HasMany
    {
        return $this->hasMany(Move::class)->orderBy('number');
    }

    public function ratingHistories(): HasMany
    {
        return $this->hasMany(RatingHistory::class);
    }
}
