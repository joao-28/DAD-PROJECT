<?php

namespace App\Policies;

use App\Models\Tournament;
use App\Models\User;

class TournamentPolicy
{
    public function viewAny(?User $user): bool
    {
        return true;
    }

    public function view(?User $user, Tournament $tournament): bool
    {
        return true;
    }

    public function create(User $user): bool
    {
        return $user->role === 'admin';
    }

    public function update(User $user, Tournament $tournament): bool
    {
        return $user->role === 'admin';
    }

    public function delete(User $user, Tournament $tournament): bool
    {
        return $user->role === 'admin';
    }

    public function register(User $user, Tournament $tournament): bool
    {
        return $user->role === 'player' || $user->role === 'admin';
    }
}
