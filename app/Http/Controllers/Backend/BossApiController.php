<?php

namespace App\Http\Controllers\Backend;

use App\Models\BossListModel;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class BossApiController extends BackendApiController
{
    public function index(): array
    {
        return BossListModel::getBosses();
    }

    public function store(Request $request): JsonResponse
    {
        $this->checkToken($request);

        $request->validate([
            'name' => 'required|string|max:10',
        ]);

        $boss = BossListModel::getBossByName($request->name);
        if ($boss) {
            $message = 'Boss already exists';
        } else {
            BossListModel::addBoss($request->name);
            $message = 'Added successfully';
        }

        return response()->json(['message' => $message]);
    }

    public function show(Request $request, $id): JsonResponse
    {
        $this->checkToken($request);

        $boss = BossListModel::getBossById($id);

        if ($boss) {
            return response()->json($boss);
        }

        return response()->json(['message' => 'Boss does not exist'], 404);
    }

    public function update(Request $request, $id): JsonResponse
    {
        $this->checkToken($request);

        $request->validate([
            'name' => 'required|string|max:10',
        ]);

        $boss = BossListModel::getBossById($id);
        if ($boss) {
            BossListModel::editBoss($id, $request->name);
            $message = 'Updated successfully';
        } else {
            $message = 'Boss does not exist';
        }

        return response()->json(['message' => $message]);
    }

    public function destroy(Request $request, $id): JsonResponse
    {
        $this->checkToken($request);

        $boss = BossListModel::getBossById($id);

        if ($boss) {
            BossListModel::deleteBoss($id);
            $message = 'Deleted successfully';
        } else {
            $message = 'Boss does not exist';
        }

        return response()->json(['message' => $message]);
    }
}
