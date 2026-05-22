<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class BossLevelModel extends Model
{
    protected $table = 'bot_boss_level';
    public $timestamps = false;
    protected $guarded = [];

    public static function getAll(): array
    {
        return self::all()->toArray();
    }
}