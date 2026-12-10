<?php

namespace App\Policies;

use App\Models\BoardTheme;
use App\Models\User;

class BoardThemePolicy
{
    public function viewAny(?User $user): bool
    {
        return true;
    }

    public function view(?User $user, BoardTheme $boardTheme): bool
    {
        return $boardTheme->isVisibleTo($user);
    }

    public function create(User $user): bool
    {
        return true;
    }

    public function update(User $user, BoardTheme $boardTheme): bool
    {
        return $user->role === 'admin' || $boardTheme->user_id === $user->id;
    }

    public function delete(User $user, BoardTheme $boardTheme): bool
    {
        return $this->update($user, $boardTheme);
    }

    public function restore(User $user, BoardTheme $boardTheme): bool
    {
        return $this->update($user, $boardTheme);
    }

    public function forceDelete(User $user, BoardTheme $boardTheme): bool
    {
        return $this->update($user, $boardTheme);
    }
}
