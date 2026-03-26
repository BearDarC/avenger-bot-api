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

    /**
     * @param int $userId
     * @return self|null
     */
    public static function findByUserId(int $userId): self|null
    {
        // 預設就載入關聯，因為戰鬥邏輯幾乎每次都需要
        return self::with(['heroLevel', 'bossLevel'])->where('user_id', $userId)->first();
    }

    /**
     * @param int $userId
     * @param int $heroId
     * @return int
     */
    public static function updateHeroForUser(int $userId, int $heroId): int
    {
        return self::where('user_id', $userId)->update(['hero_id' => $heroId]);
    }
}