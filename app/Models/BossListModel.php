<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class BossListModel extends Model
{
    use HasFactory;

    protected $table = 'bot_boss_list';
    public $timestamps = false;
    protected $guarded = [];

    public static function getBossById(int $id): object|null
    {
        return self::find($id);
    }

    public static function getBossByName(string $name): object|null
    {
        return self::where('name', $name)->first(); // 修復了原本 where('id', $name) 試圖用字串找整數的 Bug
    }

    public static function getBosses(): array
    {
        return self::all()->toArray();
    }

    public static function addBoss(string $name): void
    {
        self::create(['name' => $name]);
    }

    public static function editBoss(int $id, string $name): void
    {
        self::where('id', $id)->update(['name' => $name]);
    }

    public static function deleteBoss(int $id): void
    {
        self::where('id', $id)->delete();
    }
}
