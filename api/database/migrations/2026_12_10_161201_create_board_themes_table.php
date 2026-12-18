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
        Schema::create('board_themes', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->text('description')->nullable();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            // A sub-set of the platform themes can be shared with everyone.
            $table->boolean('is_global')->default(false);
            // Visibility control: public themes are listed, private ones are not.
            $table->enum('visibility', ['public', 'private'])->default('private');
            $table->timestamps();

            $table->index(['visibility', 'user_id']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('board_themes');
    }
};
