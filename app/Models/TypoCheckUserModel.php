<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;

class TypoCheckUserModel extends Model
{
    use HasFactory;

    protected $table = 'typo_check_user';
    public $timestamps = false;
    protected $guarded = [];

    /**
     * 取得所有排除檢查的 LINE ID 清單 (24 小時快取)
     */
    public static function getExcludedUserIds(): array
    {
        return Cache::remember('typo_exclude_users_cache', 86400, function () {
            return self::pluck('user_id')->toArray();
        });
    }

    /**
     * 綁定 Model 生命週期事件，在排除名單變動時自動清除快取
     */
    protected static function booted(): void
    {
        static::saved(function () {
            Cache::forget('typo_exclude_users_cache');
        });

        static::deleted(function () {
            Cache::forget('typo_exclude_users_cache');
        });
    }
}
