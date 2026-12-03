<?php

namespace Database\Factories;

use App\Models\Tournament;
use App\Models\TournamentParticipant;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<TournamentParticipant>
 */
class TournamentParticipantFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'tournament_id' => Tournament::factory(),
            'user_id' => User::factory(),
            'seed' => null,
            'status' => 'registered',
            'placement' => null,
            'prize' => 0,
            'registered_at' => now(),
        ];
    }
}
