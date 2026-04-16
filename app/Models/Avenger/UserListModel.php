<?php

namespace App\Models\Avenger;

use App\Models\Front\HeroModel;
use Illuminate\Database\Eloquent\Model;

class UserListModel extends Model
{
    protected $table = 'bot_user_list';
    public $timestamps = false;
    protected $guarded = [];

    public function selection()
    {
        return $this->hasOne(UserSelectHeroModel::class, 'user_id');
    }

    /**
     * @param string $lineId
     * @return self|null
     */
    public static function findByLineId(string $lineId): ?self
    {
        return self::where('userId', $lineId)->first();
    }

    /**
     * @param string $lineId
     * @return int|null
     */
    public static function getIdByLineId(string $lineId): ?int
    {
        return self::where('userId', $lineId)->value('id');
    }

    /**
     * @param int $userId
     * @param string $status
     * @return int
     */
    public static function updateUserStatus(int $userId, string $status): int
    {
        return self::where('id', $userId)->update(['status' => $status]);
    }
}