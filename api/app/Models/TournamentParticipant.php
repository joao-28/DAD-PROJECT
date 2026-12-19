<?php

namespace App\Models;

use Database\Factories\TournamentParticipantFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'tournament_id',
    'user_id',
    'seed',
    'score',
    'wins',
    'status',
    'placement',
    'prize',
    'entry_fee_paid',
    'prize_pool_contribution',
    'registered_at',
])]
class TournamentParticipant extends Model
{
    /** @use HasFactory<TournamentParticipantFactory> */
    use HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'seed' => 'integer',
            'score' => 'integer',
            'wins' => 'integer',
            'placement' => 'integer',
            'prize' => 'integer',
            'entry_fee_paid' => 'integer',
            'prize_pool_contribution' => 'integer',
            'registered_at' => 'datetime',
        ];
    }

    public function tournament(): BelongsTo
    {
        return $this->belongsTo(Tournament::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
