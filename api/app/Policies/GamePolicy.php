<?php

namespace App\Policies;

use App\Models\Game;
use App\Models\User;

class GamePolicy
{
    public function viewAny(?User $user): bool
    {
        return true;
    }

    public function view(?User $user, Game $game): bool
    {
        if ($game->is_public) {
            return true;
        }

        if ($user === null) {
            return false;
        }

        return $user->role === 'admin' || $this->isParticipant($user, $game);
    }

    public function create(User $user): bool
    {
        return true;
    }

    public function update(User $user, Game $game): bool
    {
        return $user->role === 'admin' || $this->isParticipant($user, $game);
    }

    public function delete(User $user, Game $game): bool
    {
        return $user->role === 'admin';
    }

    private function isParticipant(User $user, Game $game): bool
    {
        return (int) $game->white_player_id === (int) $user->id
            || (int) $game->black_player_id === (int) $user->id;
    }
}
