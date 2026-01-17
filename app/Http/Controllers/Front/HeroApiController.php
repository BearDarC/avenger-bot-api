<?php

namespace App\Http\Controllers\Front;

use App\Models\HeroModel;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller as BaseController;

class HeroApiController extends BaseController
{
    private function checkToken(Request $request)
    {
        $serverToken = env('LINEBOT_ADMIN_SECRET');
        $clientToken = $request->header('X-Admin-Token');
        if ($clientToken !== $serverToken)
        {
            abort(403, '密碼錯誤，無權限操作');
        }
    }

    public function index()
    {
        return HeroModel::getHeroes();
    }

    public function store(Request $request)
    {
        $this->checkToken($request);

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
        $this->checkToken($request);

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

    public function destroy(Request $request, $id)
    {
        $this->checkToken($request);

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
