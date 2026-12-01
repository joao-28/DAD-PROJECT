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
        Schema::create('games', function (Blueprint $table) {
            $table->id();
            $table->foreignId('white_player_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('black_player_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('winner_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('tournament_id')->nullable()->constrained()->nullOnDelete();
            $table->string('stage')->nullable();
            $table->unsignedInteger('round_number')->nullable();
            $table->string('time_control');
            $table->string('status')->default('pending');
            $table->string('result')->nullable();
            $table->string('result_reason')->nullable();
            $table->boolean('is_rated')->default(false);
            $table->boolean('is_public')->default(true);
            $table->unsignedInteger('entry_fee')->default(0);
            $table->unsignedInteger('prize')->default(0);
            $table->timestamp('started_at')->nullable();
            $table->timestamp('finished_at')->nullable();
            $table->timestamps();

            $table->index(['white_player_id', 'created_at']);
            $table->index(['black_player_id', 'created_at']);
            $table->index(['tournament_id', 'round_number']);
            $table->index(['status', 'is_public']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('games');
    }
};
