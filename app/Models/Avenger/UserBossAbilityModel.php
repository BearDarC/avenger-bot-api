<?php

namespace App\Models\Avenger;

use Illuminate\Database\Eloquent\Model;

class UserBossAbilityModel extends Model
{
    protected $table = 'bot_user_select_boss_ability';
    public $timestamps = false;
    protected $guarded = [];

    // 定義關聯：這筆戰鬥狀態「屬於」哪個英雄等級
    public function heroLevel()
    {
        return $this->belongsTo(HeroLevelModel::class, 'hero_level_id');
    }

    // 定義關聯：這筆戰鬥狀態「屬於」哪個 Boss 等級
    public function bossLevel()
    {
        return $this->belongsTo(BossLevelModel::class, 'boss_level_id');
    }
}