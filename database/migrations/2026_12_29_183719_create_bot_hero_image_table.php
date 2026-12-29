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
        Schema::create('bot_hero_image', function (Blueprint $table) {
            $table->integer('id', true);
            $table->integer('hero_id');
            $table->integer('user_id');
            $table->string('image', 50)->nullable();
            $table->string('status', 11);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('bot_hero_image');
    }
};
