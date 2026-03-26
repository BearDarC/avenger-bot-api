<?php

namespace App\Models\Avenger;

use Illuminate\Database\Eloquent\Model;

class HeroImageModel extends Model
{
    protected $table = 'bot_hero_image';
    public $timestamps = false;
    protected $guarded = [];

    /**
     * 刪除使用者未完成上傳的圖片紀錄
     *
     * @param int $userId
     * @return int
     */
    public static function deleteAddingImagesForUser(int $userId): int
    {
        return self::where('user_id', $userId)
            ->where('status', 'ADDING')
            ->delete();
    }

    /**
     * 檢查圖片 Hash 是否已存在
     */
    public static function existsWithImageHash(string $hash): bool
    {
        return self::where('image', $hash)->exists();
    }

    /**
     * 完成圖片上傳並更新 Hash 與狀態
     */
    public static function finalizeAddingImage(int $userId, string $hash): int
    {
        return self::where('user_id', $userId)
            ->where('status', 'ADDING')
            ->update(['image' => $hash, 'status' => 'ADDED']);
    }

    /**
     * 透過圖片 Hash 取得對應的英雄 ID
     */
    public static function getHeroIdByImageHash(string $hash): ?int
    {
        return self::where('image', $hash)->value('hero_id');
    }

    /**
     * 更新準備上傳圖片的英雄 ID
     */
    public static function updateHeroForAddingImage(int $userId, int $heroId): int
    {
        return self::where('user_id', $userId)
            ->where('status', 'ADDING')
            ->update(['hero_id' => $heroId]);
    }
}