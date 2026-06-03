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
        Schema::create('bot_user_list', function (Blueprint $table) {
            $table->integer('id', true);
            $table->string('userId', 50)->unique('userId');
            $table->string('name', 100)->nullable()->comment('使用者/群組名稱');
            $table->dateTime('name_updated_at')->nullable()->comment('最後一次更新名稱的時間');
            $table->string('status', 11)->nullable();
            $table->string('platform', 30)->default('line')->comment('使用者來源平台: line, discord');
        });
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        Schema::dropIfExists('bot_user_list');
    }
};
