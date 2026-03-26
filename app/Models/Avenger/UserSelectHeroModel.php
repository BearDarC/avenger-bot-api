<?php

namespace App\Models\Avenger;

use Illuminate\Database\Eloquent\Model;

class UserSelectHeroModel extends Model
{
    protected $table = 'bot_user_select_hero';
    public $timestamps = false;
    protected $guarded = [];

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