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
        Schema::table('users', function (Blueprint $table) {
            $table->string('role')->default('player')->after('password');
            $table->unsignedInteger('rating')->default(1000)->after('role');
            $table->unsignedInteger('rating_deviation')->default(350)->after('rating');
            $table->decimal('rating_volatility', 8, 6)->default(0.06)->after('rating_deviation');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn(['role', 'rating', 'rating_deviation', 'rating_volatility']);
        });
    }
};
