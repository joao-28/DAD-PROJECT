<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('tournament_participants', function (Blueprint $table) {
            $table->unsignedInteger('entry_fee_paid')->default(0)->after('prize');
            $table->unsignedInteger('prize_pool_contribution')->default(0)->after('entry_fee_paid');
        });

        $rake = (float) (DB::table('platform_settings')->value('tournament_rake_percent') ?? 10);

        $rows = DB::table('tournament_participants')
            ->join('tournaments', 'tournaments.id', '=', 'tournament_participants.tournament_id')
            ->select([
                'tournament_participants.id',
                'tournament_participants.status',
                'tournaments.entry_fee',
                'tournaments.status as tournament_status',
            ])
            ->get();

        foreach ($rows as $row) {
            $cancelled = $row->status === 'cancelled' || $row->tournament_status === 'cancelled';
            $entryFeePaid = $cancelled ? 0 : (int) $row->entry_fee;
            $contribution = (int) floor($entryFeePaid * (100 - $rake) / 100);

            DB::table('tournament_participants')
                ->where('id', $row->id)
                ->update([
                    'entry_fee_paid' => $entryFeePaid,
                    'prize_pool_contribution' => max(0, $contribution),
                ]);
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('tournament_participants', function (Blueprint $table) {
            $table->dropColumn(['entry_fee_paid', 'prize_pool_contribution']);
        });
    }
};
