<?php

namespace App\Models\Avenger;

use Illuminate\Database\Eloquent\Model;

class UserListModel extends Model
{
    protected $table = 'bot_user_list';
    public $timestamps = false;
    protected $guarded = [];
}