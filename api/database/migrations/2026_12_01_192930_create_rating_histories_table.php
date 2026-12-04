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
        Schema::create('rating_histories', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('game_id')->nullable()->constrained()->nullOnDelete();
            $table->integer('rating_before');
            $table->integer('rating_after');
            $table->unsignedInteger('rating_deviation_before');
            $table->unsignedInteger('rating_deviation_after');
            $table->decimal('volatility_before', 8, 6);
            $table->decimal('volatility_after', 8, 6);
            $table->timestamps();

            $table->index(['user_id', 'created_at']);
            $table->index('game_id');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('rating_histories');
    }
};
