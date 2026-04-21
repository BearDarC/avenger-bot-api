<?php

namespace App\Models\Avenger;

use Illuminate\Database\Eloquent\Model;

class TypoWhitelistModel extends Model
{
    protected $table = 'typo_whitelist';
    public $timestamps = false;
    protected $guarded = [];
}