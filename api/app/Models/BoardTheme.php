<?php

namespace App\Models;

use Database\Factories\BoardThemeFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A visual skin for the checkers board. The owner uploads the square and piece
 * images; the cashier only stores references, never the binary contents.
 */
#[Fillable([
    'name',
    'description',
    'user_id',
    'is_global',
    'visibility',
])]
class BoardTheme extends Model
{
    /** @use HasFactory<BoardThemeFactory> */
    use HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'is_global' => 'boolean',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function faces(): HasMany
    {
        return $this->hasMany(CardFace::class)->orderBy('position');
    }

    public function games(): HasMany
    {
        return $this->hasMany(Game::class);
    }

    public function isVisibleTo(?User $user): bool
    {
        if ($this->is_global || $this->visibility === 'public') {
            return true;
        }

        if ($user === null) {
            return false;
        }

        return $this->user_id === $user->id || $user->role === 'admin';
    }
}
