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
        Schema::create('typo_logs', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->unsignedBigInteger('user_id')->index()->comment('觸發錯字的使用者 ID (關聯 bot_user_list.id)');
            $table->unsignedBigInteger('typo_id')->index()->comment('錯字 ID (關聯 typo_list.id)');
            $table->string('wrong_text')->nullable()->comment('當下觸發的錯字內容');
            $table->string('channel_id', 100)->nullable()->index()->comment('發生錯字的頻道 ID');
            $table->string('platform', 50)->nullable()->default('line')->comment('觸發平台');
            $table->dateTime('created_at')->nullable()->index()->comment('建立時間 (用於每週統計)');
            $table->dateTime('updated_at')->nullable()->comment('更新時間');
        });
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        Schema::dropIfExists('typo_logs');
    }
};
