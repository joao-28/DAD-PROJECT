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
            'score' => 0,
            'wins' => 0,
            'status' => 'registered',
            'placement' => null,
            'prize' => 0,
            'entry_fee_paid' => 0,
            'prize_pool_contribution' => 0,
            'registered_at' => now(),
        ];
    }
}
