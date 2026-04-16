<?php

namespace App\Models\Avenger;

use App\Models\Backend\TypoListModel;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class TypoLogModel extends Model
{
    use HasFactory;

    protected $table = 'typo_logs';

    protected $fillable = [
        'user_id',
        'typo_id',
        'wrong_text',
        'channel_id',
    ];

    public function user()
    {
        return $this->belongsTo(UserListModel::class, 'user_id', 'id');
    }

    public function typo()
    {
        return $this->belongsTo(TypoListModel::class, 'typo_id', 'id');
    }
}