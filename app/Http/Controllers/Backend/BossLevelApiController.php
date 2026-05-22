<?php

namespace App\Http\Controllers\Backend;

use App\Models\BossLevelModel;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller as BaseController;

class BossLevelApiController extends BaseController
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
        return BossLevelModel::getAll();
    }

    // 接收前端傳來的一整包 Level 陣列，進行批次更新
    public function update(Request $request): \Illuminate\Http\JsonResponse
    {
        $this->checkToken($request);

        // 驗證傳來的資料必須是陣列，且每個元素都必須包含這些欄位
        $validatedData = $request->validate([
            'levels'         => 'required|array',
            'levels.*.level' => 'required|integer',
            'levels.*.hp'    => 'required|integer',
            'levels.*.exp'   => 'required|integer',
            'levels.*.atk'   => 'required|integer',
            'levels.*.def'   => 'required|integer',
        ]);

        // 迴圈批次更新每一筆等級資料
        foreach ($validatedData['levels'] as $levelData)
        {
            BossLevelModel::where('id', $levelData['level'])->update([
                'health'  => $levelData['hp'],
                'exp'     => $levelData['exp'],
                'attack'  => $levelData['atk'],
                'defense' => $levelData['def'],
            ]);
        }

        return response()->json(['message' => 'Boss levels updated successfully']);
    }
}
