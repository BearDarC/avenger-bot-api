<?php

namespace App\Http\Controllers\Front;

use App\Models\HeroModel;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller as BaseController;

class HeroApiController extends BaseController
{
    public function index()
    {
        return HeroModel::getHeroes();
    }

    public function store(Request $request)
    {
        $request->validate([
            'name' => 'required|string|max:10',
        ]);

        $hero = HeroModel::getHeroByName($request->name);
        if ($hero)
        {
            $message = 'Hero already exists';
        }
        else
        {
            HeroModel::addHero($request->name);
            $message = 'Added successfully';
        }

        return response()->json(['message' => $message]);
    }

    public function update(Request $request, $id)
    {
        $request->validate([
            'name' => 'required|string|max:10',
        ]);

        $hero = HeroModel::getHeroById($id);
        if ($hero)
        {
            HeroModel::editHero($id, $request->name);
            $message = 'Updated successfully';
        }
        else
        {
            $message = 'Hero does not exist';
        }

        return response()->json(['message' => $message]);
    }

    public function destroy($id)
    {
        $hero = HeroModel::getHeroById($id);

        if ($hero)
        {
            HeroModel::deleteHero($id);
            $message = 'Deleted successfully';
        }
        else
        {
            $message = 'Hero does not exist';
        }

        return response()->json(['message' => $message]);
    }
}
