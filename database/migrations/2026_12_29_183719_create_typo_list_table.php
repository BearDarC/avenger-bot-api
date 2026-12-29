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
        Schema::create('typo_list', function (Blueprint $table) {
            $table->bigInteger('id', true);
            $table->string('wrong', 50)->nullable();
            $table->string('correct', 50)->nullable();
            $table->boolean('is_ai')->default(false);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('typo_list');
    }
};
