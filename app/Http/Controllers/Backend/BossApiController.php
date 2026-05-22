<?php

namespace App\Http\Controllers\Backend;

use App\Models\BossListModel;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller as BaseController;

class BossApiController extends BaseController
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
        return BossListModel::getBosses();
    }

    public function store(Request $request): \Illuminate\Http\JsonResponse
    {
        $this->checkToken($request);

        $request->validate([
            'name' => 'required|string|max:10',
        ]);

        $boss = BossListModel::getBossByName($request->name);
        if ($boss)
        {
            $message = 'Boss already exists';
        }
        else
        {
            BossListModel::addBoss($request->name);
            $message = 'Added successfully';
        }

        return response()->json(['message' => $message]);
    }

    public function show(Request $request, $id): \Illuminate\Http\JsonResponse
    {
        $this->checkToken($request);

        $boss = BossListModel::getBossById($id);

        if ($boss)
        {
            return response()->json($boss);
        }

        return response()->json(['message' => 'Boss does not exist'], 404);
    }

    public function update(Request $request, $id): \Illuminate\Http\JsonResponse
    {
        $this->checkToken($request);

        $request->validate([
            'name' => 'required|string|max:10',
        ]);

        $boss = BossListModel::getBossById($id);
        if ($boss)
        {
            BossListModel::editBoss($id, $request->name);
            $message = 'Updated successfully';
        }
        else
        {
            $message = 'Boss does not exist';
        }

        return response()->json(['message' => $message]);
    }

    public function destroy(Request $request, $id): \Illuminate\Http\JsonResponse
    {
        $this->checkToken($request);

        $boss = BossListModel::getBossById($id);

        if ($boss)
        {
            BossListModel::deleteBoss($id);
            $message = 'Deleted successfully';
        }
        else
        {
            $message = 'Boss does not exist';
        }

        return response()->json(['message' => $message]);
    }
}
