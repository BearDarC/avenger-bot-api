<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        Schema::create('bot_boss_level', function (Blueprint $table) {
            $table->integer('id', true);
            $table->integer('health')->default(0);
            $table->integer('exp');
            $table->integer('attack');
            $table->integer('defense');
        });
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        Schema::dropIfExists('bot_boss_level');
    }
};
