<?php

namespace App\Models\Avenger;

use Illuminate\Database\Eloquent\Model;

class UserSelectHeroModel extends Model
{
    protected $table = 'bot_user_select_hero';
    public $timestamps = false;
    protected $guarded = [];
}