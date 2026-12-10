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
        Schema::create('card_faces', function (Blueprint $table) {
            $table->id();
            $table->foreignId('board_theme_id')->nullable()->constrained()->cascadeOnDelete();
            $table->string('face_image_url');
            // In checkers a theme image has a role (square/piece), unlike a
            // Memory Game card face that only needs a picture.
            $table->enum('role', [
                'light_square',
                'dark_square',
                'white_piece',
                'black_piece',
                'white_king',
                'black_king',
            ])->nullable();
            $table->unsignedSmallInteger('position')->default(0);
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('card_faces');
    }
};
