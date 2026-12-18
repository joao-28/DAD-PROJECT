<?php

namespace App\Models;

use Database\Factories\TournamentFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable([
    'name',
    'description',
    'format',
    'time_control',
    'duration_minutes',
    'min_rating',
    'max_rating',
    'entry_fee',
    'max_players',
    'status',
    'starts_at',
    'ends_at',
    'prize_pool',
    'payout_scheme',
    'created_by',
])]
class Tournament extends Model
{
    /** @use HasFactory<TournamentFactory> */
    use HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'min_rating' => 'integer',
            'max_rating' => 'integer',
            'entry_fee' => 'integer',
            'max_players' => 'integer',
            'duration_minutes' => 'integer',
            'prize_pool' => 'integer',
            'starts_at' => 'datetime',
            'ends_at' => 'datetime',
            'payout_scheme' => 'array',
        ];
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function participants(): HasMany
    {
        return $this->hasMany(TournamentParticipant::class);
    }

    public function games(): HasMany
    {
        return $this->hasMany(Game::class);
    }
}
