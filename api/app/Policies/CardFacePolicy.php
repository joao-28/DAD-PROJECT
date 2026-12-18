<?php

namespace App\Policies;

use App\Models\CardFace;
use App\Models\User;

class CardFacePolicy
{
    public function view(?User $user, CardFace $cardFace): bool
    {
        return $cardFace->boardTheme?->isVisibleTo($user) ?? false;
    }

    public function create(User $user, ?CardFace $cardFace = null): bool
    {
        return true;
    }

    public function update(User $user, CardFace $cardFace): bool
    {
        $theme = $cardFace->boardTheme;

        if ($theme === null) {
            return $user->role === 'admin';
        }

        return $user->role === 'admin' || $theme->user_id === $user->id;
    }

    public function delete(User $user, CardFace $cardFace): bool
    {
        return $this->update($user, $cardFace);
    }
}
