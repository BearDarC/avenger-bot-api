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
        Schema::create('typo_listen_groups', function (Blueprint $table) {
            $table->comment('錯字檢查啟用的群組/頻道清單');
            $table->bigIncrements('id');
            $table->string('channel_id', 100)->unique()->comment('LINE Group ID, Room ID 或 User ID');
            $table->string('name', 100)->nullable()->comment('群組/頻道名稱 (選填，方便後台管理辨識)');
            $table->boolean('is_active')->default(true)->index()->comment('是否啟用錯字檢查 (1: 啟用, 0: 停用)');
            $table->dateTime('created_at')->nullable();
            $table->dateTime('updated_at')->nullable();
        });
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        Schema::dropIfExists('typo_listen_groups');
    }
};
