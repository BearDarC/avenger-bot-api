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
            ->where('is_active', true)
            ->exists();
    }

    public static function isAiEnabled(string $channelId): bool
    {
        return self::where('channel_id', $channelId)
            ->where('is_ai_active', true)
            ->exists();
    }

    /**
     * Get all active typo-listening groups.
     */
    public static function getActiveGroups()
    {
        return self::where('is_active', true)->get();
    }

    /**
     * Get AI prompt for a specific group.
     */
    public static function getAiPrompt(string $channelId): ?string
    {
        $group = self::where('channel_id', $channelId)
            ->where('is_ai_active', true)
            ->first();

        return $group ? $group->ai_prompt : null;
    }
}