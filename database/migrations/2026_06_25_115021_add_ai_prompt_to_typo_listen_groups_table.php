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
        Schema::table('typo_listen_groups', function (Blueprint $table) {
            $table->text('ai_prompt')->nullable()->comment('AI 群組專屬的系統指令/角色設定');
        });
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        Schema::table('typo_listen_groups', function (Blueprint $table) {
            $table->dropColumn('ai_prompt');
        });
    }
};
