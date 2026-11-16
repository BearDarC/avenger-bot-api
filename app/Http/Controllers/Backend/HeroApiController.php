<?php

namespace App\Http\Controllers\Backend;

use App\Models\HeroLevelModel;
use App\Models\HeroListModel;
use App\Models\HeroImageModel;

// 🌟 假設你的 Image 表對應的模型叫做 HeroImageModel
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

    public function index(): \Illuminate\Http\JsonResponse
    {
        $heroes  = HeroListModel::all();
        $heroIds = $heroes->pluck('id');

        // 為了避免 N+1 查詢效能問題，一次把所有英雄的圖片撈出來並依 hero_id 分組
        $imagesByHero = HeroImageModel::whereIn('hero_id', $heroIds)->orderBy('id', 'desc')->get()->groupBy('hero_id');

        $result = $heroes->map(function ($hero) use ($imagesByHero) {
            $heroImages = $imagesByHero->get($hero->id);
            $mainImage  = $heroImages ? $heroImages->first() : null;

            $photoDir = $this->getPhotoDir();

            return [
                'id'        => $hero->id,
                'name'      => $hero->name,
                'image_url' => ($mainImage && !empty($mainImage->image)) ? $photoDir . $mainImage->image . '.jpg' : null,
            ];
        });

        return response()->json($result);
    }

    public function store(Request $request): \Illuminate\Http\JsonResponse
    {
        $this->checkToken($request);

        $request->validate([
            'name' => 'required|string|max:10',
        ]);

        $hero = HeroListModel::getHeroByName($request->name);
        if ($hero)
        {
            $message = 'Hero already exists';
        }
        else
        {
            HeroListModel::addHero($request->name);
            $message = 'Added successfully';
        }

        return response()->json(['message' => $message]);
    }

    public function show(Request $request, $id): \Illuminate\Http\JsonResponse
    {
        $this->checkToken($request);

        $hero = HeroListModel::getHeroById($id);

        if ($hero)
        {
            // 從 Image 表中撈出該英雄的所有圖片
            $images    = HeroImageModel::where('hero_id', $id)->orderBy('id', 'desc')->get();
            $mainImage = $images->first(); // 取第一張當作主圖

            $photoDir = $this->getPhotoDir();

            return response()->json([
                'id'             => $hero->id,
                'name'           => $hero->name,
                // 加上 !empty 判斷
                'image_url'      => ($mainImage && !empty($mainImage->image)) ? $photoDir . $mainImage->image . '.jpg' : null,
                'gallery_images' => $images->map(function ($img) use ($photoDir) {
                    return [
                        'id'  => $img->id,
                        'url' => !empty($img->image) ? $photoDir . $img->image . '.jpg' : null,
                    ];
                })->values()->toArray() // 🌟 強制轉為純陣列，避免前端 Vue 的 .length 判斷失效
            ]);
        }

        return response()->json(['message' => 'Hero does not exist'], 404);
    }

    public function update(Request $request, $id): \Illuminate\Http\JsonResponse
    {
        $this->checkToken($request);

        $request->validate([
            'name' => 'required|string|max:10',
        ]);

        $hero = HeroListModel::getHeroById($id);
        if ($hero)
        {
            HeroListModel::editHero($id, $request->name);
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

        $hero = HeroListModel::getHeroById($id);

        if ($hero)
        {
            HeroListModel::deleteHero($id);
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

            // 🌟 圖片改為新增紀錄到 Image 表
            HeroImageModel::insert([
                'hero_id' => $id,
                'user_id' => 0,
                'image'   => $md5,
                'status'  => 'ADDED',
            ]);

            Storage::delete('/UploadPhoto/' . $uuid . '.jpg');

            return response()->json(['message' => '圖片上傳成功', 'md5' => $md5]);
        }

        return response()->json(['message' => '未收到檔案'], 400);
    }

    public function deleteImage(Request $request, $imageId): \Illuminate\Http\JsonResponse
    {
        $this->checkToken($request);

        // 透過圖片 ID 找到該筆圖片紀錄並刪除
        $image = HeroImageModel::find($imageId);
        if ($image)
        {
            // 可選：如果你想連同實體檔案一起刪除，可以取消下方註解
            Storage::delete('/UploadPhoto/' . $image->image . '.jpg');
            $image->delete();
            return response()->json(['message' => '圖片已刪除']);
        }

        return response()->json(['message' => '找不到該圖片'], 404);
    }

    private function getPhotoDir(): string
    {
        $photoPath = (string) (config('services.telegram.photo_path') ?: env('APP_PHOTO_PATH', 'UploadPhoto'));
        if (preg_match('/^https?:\/\//i', $photoPath)) {
            return rtrim($photoPath, '/') . '/';
        }

        return '/' . trim($photoPath, '/') . '/';
    }
}
