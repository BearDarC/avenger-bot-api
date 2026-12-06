<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class TypoListModel extends Model
{
    use HasFactory;

    protected $table = 'typo_list';
    public $timestamps = false;
    protected $guarded = [];

    public static function getTypoByWrongText(string $wrongText): object|null
    {
        return self::whereRaw('LOWER(wrong) = LOWER(?)', [$wrongText])->first();
    }

    public static function addTypo(string $wrongText, string $correctText): void
    {
        self::create(['wrong' => $wrongText, 'correct' => $correctText]);
    }
}
