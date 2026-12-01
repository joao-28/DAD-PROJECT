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
        Schema::create('platform_settings', function (Blueprint $table) {
            $table->id();
            $table->string('currency_name')->default('Dama');
            $table->unsignedInteger('eur_to_coins_rate')->default(100);
            $table->decimal('payment_fee_percent', 5, 2)->default(10);
            $table->decimal('tournament_rake_percent', 5, 2)->default(10);
            $table->unsignedInteger('ranked_entry_fee')->default(100);
            $table->unsignedInteger('min_withdraw_coins')->default(100);
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('platform_settings');
    }
};
