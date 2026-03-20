<?php

namespace App\Models\Backend;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

class TypoListModel extends Model
{
    use HasFactory;

    public static function getTypoByWrongText(string $wrongText): object|null
    {
        return DB::table('typo_list')->where('wrong', $wrongText)->first();
    }

    public static function addTypo(string $wrongText, string $correctText): void
    {
        DB::table('typo_list')->insert(['wrong' => $wrongText, 'correct' => $correctText]);
    }
}
