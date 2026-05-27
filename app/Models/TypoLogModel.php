<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class TypoLogModel extends Model
{
    use HasFactory;

    protected $table = 'typo_logs';

    protected $fillable = [
        'user_id',
        'typo_id',
        'wrong_text',
        'channel_id',
    ];

    public function user()
    {
        return $this->belongsTo(UserListModel::class, 'user_id', 'id');
    }

    public function typo()
    {
        return $this->belongsTo(TypoListModel::class, 'typo_id', 'id');
    }

    /**
     * Get user typo rankings (錯字大王排行榜) based on channel/user and date filters.
     */
    public static function getUserRanking(?string $channelId, ?int $userId, ?string $startDate, ?string $endDate, int $limit = 5)
    {
        $query = self::query();
        if ($channelId)
        {
            $query->where('channel_id', $channelId);
        }
        if ($userId)
        {
            $query->where('user_id', $userId);
        }
        if ($startDate)
        {
            $query->where('created_at', '>=', \Carbon\Carbon::parse($startDate)->startOfDay());
        }
        if ($endDate)
        {
            $query->where('created_at', '<=', \Carbon\Carbon::parse($endDate)->endOfDay());
        }

        return $query->selectRaw('user_id, count(*) as total, MIN(created_at) as first_time')
            ->groupBy('user_id')
            ->orderByDesc('total')
            ->orderBy('first_time', 'asc')
            ->limit($limit)
            ->with('user')
            ->get();
    }

    /**
     * Get typo word rankings (熱門錯字/個人錯字排行榜) based on channel/user and date filters.
     */
    public static function getTypoRanking(?string $channelId, ?int $userId, ?string $startDate, ?string $endDate, int $limit = 5)
    {
        $query = self::query();
        if ($channelId)
        {
            $query->where('channel_id', $channelId);
        }
        if ($userId)
        {
            $query->where('user_id', $userId);
        }
        if ($startDate)
        {
            $query->where('created_at', '>=', \Carbon\Carbon::parse($startDate)->startOfDay());
        }
        if ($endDate)
        {
            $query->where('created_at', '<=', \Carbon\Carbon::parse($endDate)->endOfDay());
        }

        return $query->selectRaw('typo_id, count(*) as total, MIN(created_at) as first_time')
            ->groupBy('typo_id')
            ->orderByDesc('total')
            ->orderBy('first_time', 'asc')
            ->limit($limit)
            ->with('typo')
            ->get();
    }

    /**
     * Get summary counts (total typos, distinct users, distinct typo words).
     */
    public static function getStatsSummary(string $channelId, ?string $startDate, ?string $endDate)
    {
        $query = self::where('channel_id', $channelId);
        if ($startDate)
        {
            $query->where('created_at', '>=', \Carbon\Carbon::parse($startDate)->startOfDay());
        }
        if ($endDate)
        {
            $query->where('created_at', '<=', \Carbon\Carbon::parse($endDate)->endOfDay());
        }

        return [
            'total_typos'    => $query->count(),
            'distinct_users' => $query->clone()->distinct('user_id')->count('user_id'),
            'distinct_typos' => $query->clone()->distinct('typo_id')->count('typo_id'),
        ];
    }

    /**
     * Get daily typo count trend timeline.
     */
    public static function getTrend(string $channelId, ?string $startDate, ?string $endDate)
    {
        $query = self::where('channel_id', $channelId);
        if ($startDate)
        {
            $query->where('created_at', '>=', \Carbon\Carbon::parse($startDate)->startOfDay());
        }
        if ($endDate)
        {
            $query->where('created_at', '<=', \Carbon\Carbon::parse($endDate)->endOfDay());
        }

        return $query->selectRaw('DATE(created_at) as date_label, count(*) as total')
            ->groupBy('date_label')
            ->orderBy('date_label', 'asc')
            ->get()
            ->map(function ($row) {
                return [
                    'date'  => $row->date_label,
                    'total' => (int)$row->total,
                ];
            });
    }

    /**
     * Get ranking of users who made a specific typo.
     */
    public static function getUsersByTypo(string $channelId, int $typoId, ?string $startDate, ?string $endDate, int $limit = 20)
    {
        $query = self::query()
            ->where('channel_id', $channelId)
            ->where('typo_id', $typoId);

        if ($startDate)
        {
            $query->where('created_at', '>=', \Carbon\Carbon::parse($startDate)->startOfDay());
        }
        if ($endDate)
        {
            $query->where('created_at', '<=', \Carbon\Carbon::parse($endDate)->endOfDay());
        }

        return $query->selectRaw('user_id, count(*) as total, MIN(created_at) as first_time')
            ->groupBy('user_id')
            ->orderByDesc('total')
            ->orderBy('first_time', 'asc')
            ->limit($limit)
            ->with('user')
            ->get();
    }
}