<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Move existing installations from the old free ranked default to a paid
     * entry fee. Administrators can still adjust it later in the settings.
     */
    public function up(): void
    {
        DB::table('platform_settings')
            ->where('ranked_entry_fee', 0)
            ->update(['ranked_entry_fee' => 50]);
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        // Keep the configured fee: reverting the data would make ranked free.
    }
};
