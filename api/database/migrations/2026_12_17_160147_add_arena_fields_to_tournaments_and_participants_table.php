<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('tournaments', function (Blueprint $table) {
            $table->unsignedInteger('duration_minutes')->nullable()->after('time_control');
            $table->timestamp('ends_at')->nullable()->after('starts_at');
        });

        Schema::table('tournament_participants', function (Blueprint $table) {
            $table->unsignedInteger('score')->default(0)->after('seed');
            $table->unsignedInteger('wins')->default(0)->after('score');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('tournament_participants', function (Blueprint $table) {
            $table->dropColumn(['score', 'wins']);
        });

        Schema::table('tournaments', function (Blueprint $table) {
            $table->dropColumn(['duration_minutes', 'ends_at']);
        });
    }
};
