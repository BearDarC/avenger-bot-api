<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class TypoListenGroupModel extends Model
{
    protected $table = 'typo_listen_groups';
    protected $guarded = [];

    public static function isTypoCheckEnabled(string $channelId): bool
    {
        return self::where('channel_id', $channelId)
            ->where('is_active', 1)
            ->exists();
    }
}