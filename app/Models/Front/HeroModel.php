<?php

namespace App\Models\Front;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

class HeroModel extends Model
{
    use HasFactory;

    public static function getHeroById(int $id): object|null
    {
        return DB::table('bot_hero_list')->where('id', $id)->first();
    }

    public static function getHeroByName(string $name): object|null
    {
        return DB::table('bot_hero_list')->where('id', $name)->first();
    }

    public static function getHeroes(): array
    {
        return DB::table('bot_hero_list')->get()->toArray();
    }

    public static function addHero(string $name): void
    {
        DB::table('bot_hero_list')->insert(['name' => $name]);
    }

    public static function editHero(int $id, string $name): void
    {
        DB::table('bot_hero_list')->where('id', $id)->update(['name' => $name]);
    }

    public static function deleteHero(int $id): void
    {
        DB::table('bot_hero_list')->where('id', $id)->delete();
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
