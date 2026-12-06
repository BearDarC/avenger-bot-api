<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('typo_listen_groups', 'is_ai_active')) {
            Schema::table('typo_listen_groups', function (Blueprint $table) {
                $table->boolean('is_ai_active')->default(false)->index()->comment('是否啟用 AI 群組互動');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('typo_listen_groups', 'is_ai_active')) {
            Schema::table('typo_listen_groups', function (Blueprint $table) {
                $table->dropColumn('is_ai_active');
            });
        }
    }
};
