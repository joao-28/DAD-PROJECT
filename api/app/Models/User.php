<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;

#[Fillable([
    'name',
    'email',
    'password',
    'photo_url',
    'role',
    'rating',
    'rating_deviation',
    'rating_volatility',
    'rating_blitz',
    'rating_rapid',
    'rating_classical',
    'rating_blitz_deviation',
    'rating_rapid_deviation',
    'rating_classical_deviation',
    'banned_at',
    'ban_reason',
])]
#[Hidden(['password', 'remember_token'])]
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasApiTokens, HasFactory, Notifiable;

    /**
     * Rating formats supported by the platform.
     *
     * @var array<int, string>
     */
    public const RATING_FORMATS = ['blitz', 'rapid', 'classical'];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'rating' => 'integer',
            'rating_deviation' => 'integer',
            'rating_volatility' => 'float',
            'rating_blitz' => 'integer',
            'rating_rapid' => 'integer',
            'rating_classical' => 'integer',
            'rating_blitz_deviation' => 'integer',
            'rating_rapid_deviation' => 'integer',
            'rating_classical_deviation' => 'integer',
            'banned_at' => 'datetime',
        ];
    }

    public function isBanned(): bool
    {
        return $this->banned_at !== null;
    }

    public static function normalizeRatingFormat(string $format): string
    {
        return in_array($format, self::RATING_FORMATS, true) ? $format : 'rapid';
    }

    public function ratingForFormat(string $format): int
    {
        $format = self::normalizeRatingFormat($format);

        return (int) ($this->{'rating_'.$format} ?? $this->rating);
    }

    public function ratingDeviationForFormat(string $format): int
    {
        $format = self::normalizeRatingFormat($format);

        return (int) ($this->{'rating_'.$format.'_deviation'} ?? $this->rating_deviation);
    }

    public function wallet(): HasOne
    {
        return $this->hasOne(Wallet::class);
    }

    public function boardThemes(): HasMany
    {
        return $this->hasMany(BoardTheme::class);
    }

    public function shopPurchases(): HasMany
    {
        return $this->hasMany(ShopPurchase::class);
    }

    public function bugReports(): HasMany
    {
        return $this->hasMany(BugReport::class);
    }

    public function gamesAsWhite(): HasMany
    {
        return $this->hasMany(Game::class, 'white_player_id');
    }

    public function gamesAsBlack(): HasMany
    {
        return $this->hasMany(Game::class, 'black_player_id');
    }

    public function wonGames(): HasMany
    {
        return $this->hasMany(Game::class, 'winner_id');
    }

    public function ratingHistories(): HasMany
    {
        return $this->hasMany(RatingHistory::class);
    }

    public function tournamentParticipations(): HasMany
    {
        return $this->hasMany(TournamentParticipant::class);
    }

    public function createdTournaments(): HasMany
    {
        return $this->hasMany(Tournament::class, 'created_by');
    }
}
