<?php

namespace App\Http\Controllers\Backend;

use App\Models\TypoListenGroupModel;
use App\Models\TypoLogModel;
use App\Models\UserListModel;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller as BaseController;

class TypoApiController extends BaseController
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

    /**
     * Get active groups from typo_listen_groups.
     * We'll also resolve group names from bot_user_list.
     */
    public function getGroups(Request $request): \Illuminate\Http\JsonResponse
    {
        $this->checkToken($request);

        // Fetch enabled groups using Model helper
        $groups = TypoListenGroupModel::getActiveGroups();

        // Resolve group names using Model helper
        $channelIds = $groups->pluck('channel_id')->filter()->unique()->toArray();
        $groupNames = UserListModel::getNamesByUserIds($channelIds);

        $result = $groups->map(function ($group) use ($groupNames) {
            $name = $groupNames[$group->channel_id] ?? null;
            return [
                'id'         => $group->id,
                'channel_id' => $group->channel_id,
                'is_active'  => $group->is_active,
                // Fallback to channel_id if there is no name in the database
                'name'       => $name ?: ('群組 (' . substr($group->channel_id, 0, 8) . '...)'),
                'created_at' => $group->created_at,
                'updated_at' => $group->updated_at,
            ];
        });

        return response()->json($result);
    }

    /**
     * Get typo statistics and trends for a specific group within a date range.
     */
    public function getStats(Request $request): \Illuminate\Http\JsonResponse
    {
        $this->checkToken($request);

        $request->validate([
            'channel_id' => 'required|string',
            'start_date' => 'nullable|date',
            'end_date'   => 'nullable|date',
        ]);

        $channelId = $request->channel_id;
        $startDate = $request->start_date;
        $endDate   = $request->end_date;

        // 1. Overall summary via Model helper
        $summary = TypoLogModel::getStatsSummary($channelId, $startDate, $endDate);

        // 2. Typo Word Ranking (top 10) via Model helper
        $typoRanking = TypoLogModel::getTypoRanking($channelId, null, $startDate, $endDate, 10)
            ->map(function ($log) {
                return [
                    'typo_id' => $log->typo_id,
                    'wrong'   => $log->typo->wrong ?? $log->wrong_text ?? '未知',
                    'correct' => $log->typo->correct ?? '未知',
                    'total'   => $log->total,
                ];
            });

        // 3. User Typo Ranking (top 10) via Model helper
        $userRanking = TypoLogModel::getUserRanking($channelId, null, $startDate, $endDate, 10)
            ->map(function ($log) {
                return [
                    'user_id' => $log->user_id,
                    'name'    => $log->user->name ?? '未知玩家 (' . $log->user_id . ')',
                    'total'   => $log->total,
                ];
            });

        // 4. Daily timeline trend (grouped by date) via Model helper
        $trend = TypoLogModel::getTrend($channelId, $startDate, $endDate);

        return response()->json([
            'summary'      => $summary,
            'typo_ranking' => $typoRanking,
            'user_ranking' => $userRanking,
            'trend'        => $trend,
        ]);
    }

    /**
     * Get specific typo details for a user in a group within a date range.
     */
    public function getUserStats(Request $request): \Illuminate\Http\JsonResponse
    {
        $this->checkToken($request);

        $request->validate([
            'channel_id' => 'required|string',
            'user_id'    => 'required|integer',
            'start_date' => 'nullable|date',
            'end_date'   => 'nullable|date',
        ]);

        $channelId = $request->channel_id;
        $userId    = $request->user_id;
        $startDate = $request->start_date;
        $endDate   = $request->end_date;

        $userTypos = TypoLogModel::getTypoRanking($channelId, $userId, $startDate, $endDate, 20)
            ->map(function ($log) {
                return [
                    'typo_id' => $log->typo_id,
                    'wrong'   => $log->typo->wrong ?? $log->wrong_text ?? '未知',
                    'correct' => $log->typo->correct ?? '未知',
                    'total'   => $log->total,
                ];
            });

        $user = UserListModel::find($userId);

        return response()->json([
            'user_name' => $user->name ?? '未知玩家',
            'typos'     => $userTypos,
        ]);
    }

    /**
     * Get which users made a specific typo in a group within a date range.
     */
    public function getTypoUsers(Request $request): \Illuminate\Http\JsonResponse
    {
        $this->checkToken($request);

        $request->validate([
            'channel_id' => 'required|string',
            'typo_id'    => 'required|integer',
            'start_date' => 'nullable|date',
            'end_date'   => 'nullable|date',
        ]);

        $channelId = $request->channel_id;
        $typoId    = $request->typo_id;
        $startDate = $request->start_date;
        $endDate   = $request->end_date;

        $users = TypoLogModel::getUsersByTypo($channelId, $typoId, $startDate, $endDate, 20)
            ->map(function ($log) {
                return [
                    'user_id' => $log->user_id,
                    'name'    => $log->user->name ?? '未知玩家 (' . $log->user_id . ')',
                    'total'   => $log->total,
                ];
            });

        $typo = \App\Models\TypoListModel::find($typoId);

        return response()->json([
            'wrong'   => $typo->wrong ?? '未知',
            'correct' => $typo->correct ?? '未知',
            'users'   => $users,
        ]);
    }
}
