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
        Schema::create('bot_hero_level', function (Blueprint $table) {
            $table->integer('id', true);
            $table->integer('health')->default(0);
            $table->integer('exp')->default(0);
            $table->integer('attack')->default(0);
            $table->integer('defense')->default(0);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('bot_hero_level');
    }
};
