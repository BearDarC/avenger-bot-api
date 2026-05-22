<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class HeroLevelModel extends Model
{
    protected $table = 'bot_hero_level';
    public $timestamps = false;
    protected $guarded = [];

    public static function getAll(): array
    {
        return self::all()->toArray();
    }
}