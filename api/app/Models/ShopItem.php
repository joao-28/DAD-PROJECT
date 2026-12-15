<?php

namespace App\Models;

use Database\Factories\ShopItemFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A pre-generated cosmetic item sold in the shop with DamaCoins. The config
 * stores the colours or SVG markup used by the board renderer.
 */
#[Fillable([
    'type',
    'key',
    'name',
    'description',
    'price',
    'config',
    'active',
    'sort',
])]
class ShopItem extends Model
{
    /** @use HasFactory<ShopItemFactory> */
    use HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'price' => 'integer',
            'config' => 'array',
            'active' => 'boolean',
            'sort' => 'integer',
        ];
    }

    public function purchases(): HasMany
    {
        return $this->hasMany(ShopPurchase::class);
    }

    public function isOwnedBy(?User $user): bool
    {
        if ($this->price === 0) {
            return true;
        }

        if ($user === null) {
            return false;
        }

        if ($this->relationLoaded('purchases')) {
            return $this->purchases->contains('user_id', $user->id);
        }

        return $this->purchases()->where('user_id', $user->id)->exists();
    }
}
