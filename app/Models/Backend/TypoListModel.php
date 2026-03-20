<?php

namespace App\Models\Backend;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

class TypoListModel extends Model
{
    use HasFactory;

    public static function getTypoByWrongText(string $falseText): object
    {
        return DB::table('typo_list')->where('wrong', $falseText)->first();
    }

    public static function addTypo(string $falseText, string $correctText): void
    {
        DB::table('typo_list')->insert(['wrong' => $falseText, 'correct' => $correctText]);
    }
}
