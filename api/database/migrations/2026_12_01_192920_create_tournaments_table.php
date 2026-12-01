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
        Schema::create('tournaments', function (Blueprint $table) {
            $table->id();
            $table->string('name')->unique();
            $table->text('description')->nullable();
            $table->string('format');
            $table->string('time_control');
            $table->unsignedInteger('min_rating')->nullable();
            $table->unsignedInteger('max_rating')->nullable();
            $table->unsignedInteger('entry_fee')->default(0);
            $table->unsignedInteger('max_players')->default(8);
            $table->string('status')->default('draft');
            $table->timestamp('starts_at')->nullable();
            $table->unsignedInteger('prize_pool')->default(0);
            $table->json('payout_scheme');
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['status', 'starts_at']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('tournaments');
    }
};
