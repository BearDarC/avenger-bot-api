<?php

namespace App\Models\Front;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

class HeroModel extends Model
{
    use HasFactory;

    protected $table = 'bot_hero_list';
    public $timestamps = false;
    protected $guarded = [];

    public static function getHeroById(int $id): object|null
    {
        return self::find($id);
    }

    public static function getHeroByName(string $name): object|null
    {
        return self::where('name', $name)->first(); // 修復了原本 where('id', $name) 試圖用字串找整數的 Bug
    }

    public static function getHeroes(): array
    {
        return self::all()->toArray();
    }

    public static function addHero(string $name): void
    {
        self::create(['name' => $name]);
    }

    public static function editHero(int $id, string $name): void
    {
        self::where('id', $id)->update(['name' => $name]);
    }

    public static function deleteHero(int $id): void
    {
        self::where('id', $id)->delete();
    }

    public static function updateImage(int $id, string $md5): void
    {
        DB::table('bot_hero_image')->insert(
            [
                'hero_id' => $id,
                'user_id' => 1,
                'image'   => $md5,
                'status'  => 'ADDED',
            ]
        );
    }
}
