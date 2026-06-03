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
        Schema::create('typo_whitelist', function (Blueprint $table) {
            $table->comment('錯字檢查白名單過濾庫');
            $table->bigIncrements('id');
            $table->string('word')->unique()->comment('白名單詞彙 (會被系統忽略的合法字詞)');
        });
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        Schema::dropIfExists('typo_whitelist');
    }
};
