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
        Schema::table('users', function (Blueprint $table) {
            $table->unsignedInteger('rating_blitz')->default(1000);
            $table->unsignedInteger('rating_rapid')->default(1000);
            $table->unsignedInteger('rating_classical')->default(1000);
            $table->unsignedInteger('rating_blitz_deviation')->default(350);
            $table->unsignedInteger('rating_rapid_deviation')->default(350);
            $table->unsignedInteger('rating_classical_deviation')->default(350);
        });

        DB::table('users')->update([
            'rating_blitz' => DB::raw('rating'),
            'rating_rapid' => DB::raw('rating'),
            'rating_classical' => DB::raw('rating'),
            'rating_blitz_deviation' => DB::raw('rating_deviation'),
            'rating_rapid_deviation' => DB::raw('rating_deviation'),
            'rating_classical_deviation' => DB::raw('rating_deviation'),
        ]);

        Schema::table('rating_histories', function (Blueprint $table) {
            $table->string('format', 20)->nullable()->index();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('rating_histories', function (Blueprint $table) {
            $table->dropColumn('format');
        });

        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn([
                'rating_blitz',
                'rating_rapid',
                'rating_classical',
                'rating_blitz_deviation',
                'rating_rapid_deviation',
                'rating_classical_deviation',
            ]);
        });
    }
};
