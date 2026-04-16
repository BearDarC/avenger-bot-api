<?php

namespace App\Models\Avenger;

use Illuminate\Database\Eloquent\Model;
use App\Models\Front\HeroModel;

class UserSelectHeroModel extends Model
{
    protected $table = 'bot_user_select_hero';
    public $timestamps = false;
    protected $guarded = [];

    /**
     * 關聯至英雄主表
     */
    public function hero()
    {
        return $this->belongsTo(HeroModel::class, 'hero_id', 'id');
    }

    /**
     * @param int $userId
     * @return self|null
     */
    public static function findByUserId(int $userId): ?self
    {
        return self::where('user_id', $userId)->first();
    }

    /**
     * @param int $userId
     * @return int|null
     */
    public static function getHeroIdByUserId(int $userId): ?int
    {
        return self::where('user_id', $userId)->value('hero_id');
    }

    /**
     * @param int $userId
     * @return int|null
     */
    public static function getImageIdByUserId(int $userId): ?int
    {
        return self::where('user_id', $userId)->value('image_id');
    }

    /**
     * @param int $userId
     * @return int
     */
    public static function deleteByUserId(int $userId): int
    {
        return self::where('user_id', $userId)->delete();
    }
}