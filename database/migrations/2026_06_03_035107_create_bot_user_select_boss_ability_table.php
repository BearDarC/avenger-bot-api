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
        Schema::create('bot_user_select_boss_ability', function (Blueprint $table) {
            $table->integer('id', true);
            $table->integer('user_id')->default(0)->unique('user_id');
            $table->integer('hero_id')->default(0);
            $table->integer('boss_id')->default(0);
            $table->integer('hero_level_id');
            $table->integer('hero_health');
            $table->integer('hero_exp')->default(0);
            $table->integer('hero_rage')->default(0);
            $table->integer('hero_death_count')->default(0);
            $table->integer('boss_level_id');
            $table->integer('boss_health');
            $table->integer('boss_exp');
            $table->integer('boss_rage')->default(0);
            $table->integer('boss_kill_count')->default(0);
            $table->string('hero_action', 10)->nullable();
            $table->string('boss_action', 10)->nullable();
        });
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        Schema::dropIfExists('bot_user_select_boss_ability');
    }
};
