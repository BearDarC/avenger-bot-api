<?php

namespace App\Http\Controllers\Front;

use App\Models\Front\HeroModel;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller as BaseController;
use Illuminate\Support\Facades\Storage;

class HeroApiController extends BaseController
{
    private function checkToken(Request $request): void
    {
        $serverToken = env('LINEBOT_ADMIN_SECRET');
        $clientToken = $request->header('X-Admin-Token');
        if ($clientToken !== $serverToken)
        {
            abort(403, '密碼錯誤，無權限操作');
        }
    }

    public function index(): array
    {
        return HeroModel::getHeroes();
    }

    public function store(Request $request): \Illuminate\Http\JsonResponse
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

    public function update(Request $request, $id): \Illuminate\Http\JsonResponse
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

    public function destroy(Request $request, $id): \Illuminate\Http\JsonResponse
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

    public function uploadImage(Request $request, $id): \Illuminate\Http\JsonResponse
    {
        $this->checkToken($request); // 驗證管理員 Token

        if ($request->hasFile('image'))
        {
            $file = $request->file('image');

            $content = file_get_contents($file->getRealPath());
            $uuid    = uniqid();

            Storage::put('/UploadPhoto/' . $uuid . '.jpg', $content);
            $md5 = md5_file(storage_path('app/UploadPhoto/') . $uuid . '.jpg');

            Storage::move('/UploadPhoto/' . $uuid . '.jpg', '/UploadPhoto/' . $md5 . '.jpg');
            HeroModel::updateImage($id, $md5);
            Storage::delete('/UploadPhoto/' . $uuid . '.jpg');

            return response()->json(['message' => '圖片上傳成功', 'md5' => $md5]);
        }

        return response()->json(['message' => '未收到檔案'], 400);
    }
}
