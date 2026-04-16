<?php

namespace App\Http\Service\Avenger;

use App\Models\Backend\TypoListModel;
use App\Models\Backend\TypoReplyModel;
use App\Models\Front\HeroModel;
use Discord\Discord;
use App\Models\Avenger\UserListModel;
use App\Models\Avenger\TypoLogModel;
use App\Models\Avenger\TypoListenGroupModel;
use App\Models\Avenger\UserSelectHeroModel;
use App\Models\Avenger\HeroImageModel;
use App\Models\Avenger\UserBossAbilityModel;
use GuzzleHttp\Exception\GuzzleException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class CommandService
{
    public array $issue = [
        '?'    => [
            '🧾 英雄列表 (更換英雄)' => '秀角',
            '🖼️ 新增英雄圖片'       => '加圖',
            '🗳️ 隨機抽英雄圖'       => '抽',
            '✨ 新增英雄名單'        => '加角',
            //'🏆 錯字排行榜'          => '錯字排行',
            //'👤 我的錯字統計'        => '我的錯字',
            //'🔥 熱門易錯字'          => '熱門錯字',
            //'🔍 查別人錯字(需標記)'   => '查錯字',
        ],
        '打王' => [
            '⚠ 召喚 Boss' => '打王',
            'ℹ️ 戰鬥資訊' => '資訊',
            '🔪 發動攻擊'  => '攻擊',
            '💉 治癒生命'  => '治療',
            '🛡 進行防禦'  => '防禦',
            '💥 施放大招'  => '大招',
        ],
    ];

    public array $quickReply_1 = [
        '?'    => '❓',
        '打王' => '⚠',
        '忘記' => '❌',
        '秀角' => '🧾',
        '加圖' => '🖼️',
        '抽'   => '🗳',
    ];
    public array $quickReply_2 = [
        '?'    => '❓',
        '抽'   => '🗳',
        '打王' => '⚠',
        '攻擊' => '🔪',
        '治療' => '💉',
        '防禦' => '🛡',
        '大招' => '💥',
    ];

    private array $hero = [];

    private MessageService|DiscordMessageService $messageService;
    private string $platform;

    public function __construct(string $platform = 'line', ?Discord $discord = null)
    {
        $this->platform = $platform;
        if ($platform === 'discord')
        {
            $this->messageService = new DiscordMessageService($discord);
        }
        else
        {
            $this->messageService = new MessageService();
        }

        //英雄列表
        $tmp = HeroModel::all();
        foreach ($tmp as $v)
        {
            $this->hero[] = $v->id . '. ' . $v->name;
        }
    }


    public function getChannel($channel)
    {
        //使用者 or 群組
        switch ($channel['type'])
        {
            case 'user':
                $channel = $channel['userId'];
                break;
            case 'group':
                $channel = $channel['groupId'];
                break;
        }
        return $channel;
    }

    public function getHero($channel): string
    {
        //英雄喊話
        $user_id = UserListModel::getIdByLineId($channel);
        if (!$user_id) return '';

        $hero_id = UserSelectHeroModel::getHeroIdByUserId($user_id);
        if (!$hero_id) return '';

        $hero_name = HeroModel::find($hero_id)?->name;
        return $hero_name ? ($hero_name . ':' . "\r\n") : '';
    }

    public function goJoinOrFollow($lineEventsRequestData): void
    {
        //加機器人 or 刪機器人
        $type    = $lineEventsRequestData->getType();
        $channel = $this->getChannel($lineEventsRequestData->getSource());

        switch ($type)
        {
            case 'join':
            case 'follow':
                $displayName = ($this->platform === 'line' && method_exists($this->messageService, 'getProfile')) ? $this->messageService->getProfile($channel) : null;

                UserListModel::create([
                    'userId'          => $channel,
                    'name'            => $displayName,
                    'name_updated_at' => now(),
                    'status'          => 'UNCHOICE',
                    'platform'        => 'line',
                ]);

                $this->sendWelcomeMsg($lineEventsRequestData, $this->hero, $this->quickReply_1);
                break;
            case 'leave':
            case 'unfollow':
                $id = UserListModel::getIdByLineId($channel);
                if (!$id) break;

                UserListModel::destroy($id);
                UserSelectHeroModel::deleteByUserId($id);
                break;
        }
    }

    /**
     * @throws GuzzleException
     */
    public function commandText($lineEventsRequestData): void
    {
        $channel      = $this->getChannel($lineEventsRequestData->getSource());
        $text         = $this->getHero($channel);
        $userMessage  = $lineEventsRequestData->getMessage()['text'];
        $messageArrry = explode(' ', $userMessage);

        $command = $messageArrry[0] ?? '';
        $content = $messageArrry[1] ?? '';

        if ($command == '錯字')
        {
            // 移除開頭的「錯字」指令，保留後面的完整字串，避免空白導致切割失敗 (例如:「錯字 覺的 -> 覺得」)
            $typoString  = trim(mb_substr($userMessage, 2));
            $typo        = explode('->', $typoString);
            $wrongText   = trim($typo[0] ?? '');
            $correctText = trim($typo[1] ?? '');

            // 加入防呆保護，避免陣列不存在導致機器人崩潰
            if (!empty($wrongText) && !empty($correctText))
            {
                $this->addTypoList($wrongText, $correctText);
                $this->sendToastFlexMsg($lineEventsRequestData, "錯字「{$wrongText}」已加入錯字庫！", [], '#00B900', false, '新增成功');
            }
            return;
        }

        $checkUserId = $lineEventsRequestData->getSource()['userId'] ?? null;

        // 檢查這個群組/頻道是否有在資料庫中被啟用錯字檢查
        if (TypoListenGroupModel::isTypoCheckEnabled($channel))
        {
            // 確保發言的「個人」有存在於資料庫中 (解決部分人不寫入 DB 的問題)
            $internalUserId = null;
            if ($checkUserId)
            {
                $individualUser = UserListModel::findByLineId($checkUserId);
                if (!$individualUser)
                {
                    // 如果這個人是第一次在群組發言，且從未私訊過機器人，就立刻幫他建檔
                    $displayName    = ($this->platform === 'line' && method_exists($this->messageService, 'getProfile')) ? $this->messageService->getProfile($checkUserId, $channel) : null;
                    $individualUser = UserListModel::create([
                        'userId'          => $checkUserId,
                        'name'            => $displayName,
                        'name_updated_at' => now(),
                        'status'          => 'UNCHOICE',
                        'platform'        => $this->platform,
                    ]);
                }
                else
                {
                    // 針對已存在的發言個人，同樣執行 7 天更新名稱的邏輯 (補足之前缺漏)
                    $needsIndivNameUpdate = false;
                    if (empty($individualUser->name))
                    {
                        $needsIndivNameUpdate = true;
                    }
                    elseif ($this->platform === 'line' && (empty($individualUser->name_updated_at) || \Carbon\Carbon::parse($individualUser->name_updated_at)->diffInDays(now()) >= 7))
                    {
                        $needsIndivNameUpdate = true;
                    }

                    if ($needsIndivNameUpdate && $this->platform === 'line' && method_exists($this->messageService, 'getProfile'))
                    {
                        $displayName = $this->messageService->getProfile($checkUserId, $channel);
                        if ($displayName)
                        {
                            $individualUser->update(['name' => $displayName, 'name_updated_at' => now()]);
                        }
                    }
                }
                $internalUserId = $individualUser->id;
            }

            $typoResult = $this->commandCheckTextTypo($userMessage, $internalUserId);
            if (!empty($typoResult))
            {
                // 發現錯字！使用複合式回覆，發送一則純文字引用 + 一張橘色的警告小卡片
                $this->sendToastFlexMsg(
                    $lineEventsRequestData,
                    $typoResult['corrections'],
                    [],
                    '#FF9800', // 警告橘
                    true, // 啟用引用回覆
                    '嗶嗶嗶~ 有錯字！',
                    $typoResult['random_reply']
                );
            }
        }

        $user = UserListModel::findByLineId($channel);

        // Handle new user creation for both platforms
        if (!$user)
        {
            $displayName = null;
            if ($this->platform === 'line' && method_exists($this->messageService, 'getProfile'))
            {
                $displayName = $this->messageService->getProfile($channel);
            }

            UserListModel::create([
                'userId'          => $channel,
                'name'            => $displayName,
                'name_updated_at' => now(),
                'status'          => 'UNCHOICE',
                'platform'        => $this->platform,
            ]);
            // For a new user, always show the welcome message and stop further processing.
            $this->sendWelcomeMsg($lineEventsRequestData, $this->hero, $this->quickReply_1);
            return;
        }

        // 定期更新玩家名稱 (7 天更新一次，避免頻繁呼叫 LINE API 導致機器人變慢)
        $needsNameUpdate = false;
        if (empty($user->name))
        {
            $needsNameUpdate = true;
        }
        elseif ($this->platform === 'line' && (empty($user->name_updated_at) || \Carbon\Carbon::parse($user->name_updated_at)->diffInDays(now()) >= 7))
        {
            $needsNameUpdate = true;
        }

        if ($needsNameUpdate && $this->platform === 'line' && method_exists($this->messageService, 'getProfile'))
        {
            $displayName = $this->messageService->getProfile($channel);
            if ($displayName)
            {
                $user->update(['name' => $displayName, 'name_updated_at' => now()]);
            }
        }

        // Block commands if user has not chosen a hero yet
        $allowedWhenUnchosen = ['選角', '秀角', '?', '加角'];
        if ($user->status === 'UNCHOICE' && !in_array($command, $allowedWhenUnchosen))
        {
            $this->sendToastFlexMsg($lineEventsRequestData, '請先從英雄列表中選擇一位英雄！', $this->quickReply_1, '#E53935', false, '請先選角');
            return;
        }

        // 只有在 user 存在，且 (狀態不是 UNCHOICE 或 指令是'選角') 的情況下才繼續
        $user_id = $user->id;
        if (!in_array($user->status, ['UNCHOICE', 'ADDING']))
        {
            // 當使用者在非 ADDING 狀態下又觸發了其他指令，清除之前可能未完成的圖片上傳狀態
            UserListModel::updateUserStatus($user_id, $user->status);
            HeroImageModel::deleteAddingImagesForUser($user_id);
        }

        $battleService = new BattleService();

        switch ($command)
        {
            case '?':
                $this->sendFlexMsg($lineEventsRequestData, $this->issue);
                break;
            case '錯字排行':
                list($start, $end, $timeLabel) = $this->getTimeRangeAndLabel($content);

                $query = TypoLogModel::query();
                if ($start && $end)
                {
                    $query->whereBetween('created_at', [$start, $end]);
                }

                $leaders = $query->selectRaw('user_id, count(*) as total, MIN(created_at) as first_time')
                    ->groupBy('user_id')
                    ->orderByDesc('total')
                    ->orderBy('first_time', 'asc')
                    ->limit(5)
                    ->with('user')
                    ->get();
                $this->messageService->replyTypoLeaderboardFlexMsg($lineEventsRequestData, $leaders, $timeLabel);
                break;
            case '我的錯字':
                list($start, $end, $timeLabel) = $this->getTimeRangeAndLabel($content);

                // 取得發話者「個人」的內部 ID，而不是「群組」的 ID
                $individualUser = $checkUserId ? UserListModel::findByLineId($checkUserId) : null;
                $targetUserId   = $individualUser ? $individualUser->id : $user_id;

                $query = TypoLogModel::where('user_id', $targetUserId);
                if ($start && $end)
                {
                    $query->whereBetween('created_at', [$start, $end]);
                }

                $myTypos = $query->selectRaw('typo_id, count(*) as total, MIN(created_at) as first_time')
                    ->groupBy('typo_id')
                    ->orderByDesc('total')
                    ->orderBy('first_time', 'asc')
                    ->limit(5)
                    ->with('typo')
                    ->get();

                $userName = $individualUser->name ?? $user->name ?? '你';
                $this->messageService->replyPersonalTypoFlexMsg(
                    $lineEventsRequestData,
                    $userName,
                    $myTypos,
                    $timeLabel
                );
                break;
            case '他的錯字':
            case '查錯字':
                $mentionees = $lineEventsRequestData->getMessage()['mention']['mentionees'] ?? [];
                if (empty($mentionees))
                {
                    $this->sendToastFlexMsg($lineEventsRequestData, '請 @標記 你想查詢的人！', [], '#E53935', false, '查詢失敗');
                    break;
                }

                $targetLineId = $mentionees[0]['userId'] ?? null;
                if (!$targetLineId)
                {
                    $this->sendToastFlexMsg($lineEventsRequestData, '無法解析標記對象！請確認標記是否正確。', [], '#E53935', false, '解析失敗');
                    break;
                }

                $targetUser = UserListModel::findByLineId($targetLineId);
                if (!$targetUser)
                {
                    $this->sendToastFlexMsg($lineEventsRequestData, '資料庫中找不到這個人的紀錄哦！', [], '#E53935', false, '查無此人');
                    break;
                }

                // 從訊息陣列中尋找是否有輸入「時間關鍵字」
                $timeKeyword  = null;
                $timeKeywords = ['全部', '所有', '上週', '上一週', '本月', '這個月', '一個月', '上月', '上個月', '今年', '去年', '本週', '這週', '一週'];
                foreach ($messageArrry as $word)
                {
                    if (in_array($word, $timeKeywords))
                    {
                        $timeKeyword = $word;
                        break;
                    }
                }

                list($start, $end, $timeLabel) = $this->getTimeRangeAndLabel($timeKeyword);

                $query = TypoLogModel::where('user_id', $targetUser->id);
                if ($start && $end) $query->whereBetween('created_at', [$start, $end]);

                $hisTypos = $query->selectRaw('typo_id, count(*) as total, MIN(created_at) as first_time')
                    ->groupBy('typo_id')
                    ->orderByDesc('total')
                    ->orderBy('first_time', 'asc')
                    ->limit(5)
                    ->with('typo')
                    ->get();

                $userName = $targetUser->name ?? '這名玩家';
                $this->messageService->replyPersonalTypoFlexMsg($lineEventsRequestData, $userName, $hisTypos, $timeLabel);
                break;
            case '熱門錯字':
                list($start, $end, $timeLabel) = $this->getTimeRangeAndLabel($content);

                $query = TypoLogModel::query();
                if ($start && $end)
                {
                    $query->whereBetween('created_at', [$start, $end]);
                }

                $topTypos = $query->selectRaw('typo_id, count(*) as total, MIN(created_at) as first_time')
                    ->groupBy('typo_id')
                    ->orderByDesc('total')
                    ->orderBy('first_time', 'asc')
                    ->limit(5)
                    ->with('typo')
                    ->get();

                $this->messageService->replyTopTyposFlexMsg($lineEventsRequestData, $topTypos, $timeLabel);
                break;
            case '抽':
                $data = HeroImageModel::query();
                if (count($messageArrry) == 2 && is_numeric($command)) $data->where('hero_id', $content);
                $url = $data->pluck('image', 'id')->toArray();
                if (count($messageArrry) == 2 && is_numeric($command) && !$url)
                {
                    $toastText = '請輸入正確編號~';
                    $this->sendToastFlexMsg($lineEventsRequestData, $toastText, $this->quickReply_1, '#E53935', false, '查無圖片');
                    return;
                }
                if (count($messageArrry) > 2) return;
                $key       = array_rand($url);
                $url       = $url[$key];
                $selection = UserSelectHeroModel::findByUserId($user_id);
                $selection?->update(['image_id' => $key]);
                $this->sendImgMsg($lineEventsRequestData, $url, $this->quickReply_1);
                break;
            case '忘記':
                if ($content) return;
                $image_id = UserSelectHeroModel::getImageIdByUserId($user_id);
                if (!$image_id)
                {
                    $toastText = '沒有圖片可以忘記~';
                    $this->sendToastFlexMsg($lineEventsRequestData, $toastText, $this->quickReply_1, '#E53935', false, '忘記失敗');
                    break;
                }
                $img       = HeroImageModel::find($image_id);
                $name      = HeroModel::find($img->hero_id)?->name;
                $toastText = (!str_contains($text, $name)) ? '他是誰... 我忘了~' : '我絕對不會忘記...自己的~';
                HeroImageModel::destroy($image_id);
                Storage::delete($img->image . '.jpg');
                $this->sendToastFlexMsg($lineEventsRequestData, $toastText, $this->quickReply_1, '#00B900', false, $toastText);
                break;
            case '秀角':
                $this->sendHeroListFlexMsg($lineEventsRequestData, $this->hero, $this->quickReply_1);
                break;
            case '加角':
                $themeColor = '#00B900';
                if (!$content)
                {
                    $toastText  = '請輸入英雄名字 (範例: 加角 英雄名字)';
                    $themeColor = '#E53935';
                }
                else
                {
                    $tmp       = HeroModel::getHeroByName($content);
                    $toastText = ($content . ($tmp ? '已在清單中~' : '已新增清單~'));
                    if (!$tmp) HeroModel::create(['name' => $content]);
                }
                $this->sendToastFlexMsg($lineEventsRequestData, $toastText, $this->quickReply_1, $themeColor, false, '新增英雄');
                break;
            case '選角':
                $themeColor = '#00B900'; // 預設成功為綠色
                if (!$content)
                {
                    $toastText  = '請輸入英雄編號~';
                    $themeColor = '#E53935'; // 錯誤提示為紅色
                }
                else
                {
                    $name = HeroModel::find($content)?->name;
                    if (!$name)
                    {
                        $toastText  = '請輸入正確編號~';
                        $themeColor = '#E53935'; // 錯誤提示為紅色
                    }
                    else
                    {
                        $heroSelect = UserSelectHeroModel::findByUserId($user_id);
                        if (!$heroSelect)
                        {
                            UserSelectHeroModel::create(['user_id' => $user_id, 'hero_id' => $content]);
                        }
                        else
                        {
                            $heroSelect->update(['hero_id' => $content]);
                            UserBossAbilityModel::updateHeroForUser($user_id, $content);
                        }
                        UserListModel::updateUserStatus($user_id, 'CHOICE');
                        $toastText = ($name . '即將為你服務~');
                    }
                }
                $this->sendToastFlexMsg($lineEventsRequestData, $toastText, $this->quickReply_1, $themeColor, false, '選角服務 :3');
                break;
            case '加圖':
                if (!$content)
                {
                    // 呼叫可點選的英雄列表，並替換點擊後的指令為「加圖」
                    $this->sendHeroListFlexMsg($lineEventsRequestData, $this->hero, $this->quickReply_1, '加圖', '請點擊上方英雄以準備上傳圖片');
                    return; // 中斷，因為已經發送了 Flex Message
                }
                else
                {
                    $name = HeroModel::find($content)?->name;
                    if (!$name)
                    {
                        $text .= '請輸入正確編號~';
                        $this->sendToastFlexMsg($lineEventsRequestData, $text, $this->quickReply_1, '#E53935');
                        return;
                    }

                    if ($user->status == 'ADDING')
                    {
                        HeroImageModel::updateHeroForAddingImage($user_id, $content);
                    }
                    else
                    {
                        UserListModel::updateUserStatus($user_id, 'ADDING');
                        HeroImageModel::create([
                            'hero_id' => $content,
                            'user_id' => $user_id,
                            'status'  => 'ADDING',
                        ]);
                    }
                    $text .= ('請上傳 ' . $name . ' 的圖片~');
                    $this->sendToastFlexMsg($lineEventsRequestData, $text, $this->quickReply_1, '#00B900', false, '準備上傳圖片');
                }
                break;
            case '打王':
                if ($content) return;
                $logs = $battleService->startBattle($user_id, $text);
                if (is_array($logs))
                {
                    $infoData = $battleService->getInfo($user_id, $text);
                    $this->sendBattleLogFlexMsg($lineEventsRequestData, $logs, $this->quickReply_2, $infoData);
                }
                else
                {
                    $this->sendToastFlexMsg($lineEventsRequestData, $logs, $this->quickReply_2, '#E53935', false, '召喚失敗');
                }
                break;
            case '資訊':
                if ($content) return;
                $infoData = $battleService->getInfo($user_id, $text);
                if ($infoData)
                {
                    $this->sendInfoFlexMsg($lineEventsRequestData, $infoData, $this->quickReply_2);
                }
                else
                {
                    $text .= '請先開始戰鬥';
                    $this->sendToastFlexMsg($lineEventsRequestData, $text, $this->quickReply_2, '#E53935', false, '請先開始戰鬥');
                }
                break;
            case '攻擊':
            case '治療':
            case '防禦':
            case '大招':
                if ($content) return;
                $logs = $battleService->executeAction($command, $user_id, $text);
                if (is_array($logs))
                {
                    $infoData = $battleService->getInfo($user_id, $text);
                    $this->sendBattleLogFlexMsg($lineEventsRequestData, $logs, $this->quickReply_2, $infoData);
                }
                else
                {
                    $this->sendToastFlexMsg($lineEventsRequestData, $logs, $this->quickReply_2, '#E53935', false, '戰鬥提醒');
                }
                break;
        }
    }

    /**
     * @throws GuzzleException
     */
    public function commandAddImage($lineEventsRequestData): void
    {
        $channel = $this->getChannel($lineEventsRequestData->getSource());
        $content = $this->messageService->getImageContent($lineEventsRequestData->getMessage()['id']);
        $user    = UserListModel::findByLineId($channel);
        if ($user->status == 'ADDING')
        {
            $uuid = uniqid();
            Storage::put('/UploadPhoto/' . $uuid . '.jpg', $content);
            $md5   = md5_file(storage_path("app/UploadPhoto/{$uuid}.jpg"));
            $exist = HeroImageModel::existsWithImageHash($md5);
            if (!$exist)
            {
                Storage::move("/UploadPhoto/{$uuid}.jpg", "/UploadPhoto/{$md5}.jpg");
                HeroImageModel::finalizeAddingImage($user->id, $md5);
                UserListModel::updateUserStatus($user->id, 'CHOICE');
                $toastText = '圖片已成功上傳！';
            }
            else
            {
                $toastText = '圖已存在~';
            }
            Storage::delete("/UploadPhoto/{$uuid}.jpg");
            $this->sendToastFlexMsg($lineEventsRequestData, $toastText, $this->quickReply_1, '#00B900', false, $toastText);
        }
    }

    /**
     * 解析使用者輸入的時間關鍵字，並回傳 [開始時間, 結束時間, 時間標籤]
     */
    private function getTimeRangeAndLabel(?string $keyword): array
    {
        $now = \Carbon\Carbon::now();
        switch ($keyword)
        {
            case '全部':
            case '所有':
                return [null, null, '全部'];
            case '上週':
            case '上一週':
                return [$now->copy()->subWeek()->startOfWeek(\Carbon\Carbon::MONDAY), $now->copy()->subWeek()->endOfWeek(\Carbon\Carbon::SUNDAY), '上週'];
            case '本月':
            case '這個月':
            case '一個月':
                return [$now->copy()->startOfMonth(), $now->copy()->endOfMonth(), '本月'];
            case '上月':
            case '上個月':
                return [$now->copy()->subMonth()->startOfMonth(), $now->copy()->subMonth()->endOfMonth(), '上個月'];
            case '今年':
                return [$now->copy()->startOfYear(), $now->copy()->endOfYear(), '今年'];
            case '去年':
                return [$now->copy()->subYear()->startOfYear(), $now->copy()->subYear()->endOfYear(), '去年'];
            case '本週':
            case '這週':
            case '一週':
            default:
                // 預設為本週
                return [$now->copy()->startOfWeek(\Carbon\Carbon::MONDAY), $now->copy()->endOfWeek(\Carbon\Carbon::SUNDAY), '本週'];
        }
    }

    public function commandCheckTextTypo($userMessage, $userId = null): array
    {
        // 導入快取機制：將錯字清單暫存 60 分鐘，大幅降低 DB 查詢負擔
        $typos = Cache::remember('typo_list_cache', 3600, function () {
            return TypoListModel::all();
        });

        $corrections = [];
        foreach ($typos as $typo)
        {
            if (Str::contains($userMessage, $typo->wrong))
            {
                $corrections[] = $typo->correct;

                // 如果有抓到使用者，就寫入錯字明細表
                if ($userId)
                {
                    TypoLogModel::create([
                        'user_id'    => $userId,
                        'typo_id'    => $typo->id,
                        //'wrong_text' => $typo->wrong,
                        'wrong_text' => mb_substr($userMessage, 0, 255),
                    ]);
                }
            }
        }

        if (empty($corrections))
        {
            return [];
        }

        $randomReply = TypoReplyModel::inRandomOrder()->first()->reply;

        return [
            'random_reply' => $randomReply,
            'corrections'  => array_slice($corrections, 0, 5)
        ];
    }

    public function addTypoList($wrongText, $correctText): void
    {
        $check = TypoListModel::getTypoByWrongText($wrongText);
        if (!$check)
        {
            TypoListModel::addTypo($wrongText, $correctText);
            // 新增錯字成功後清除快取，讓下次有人講話時能抓到最新的錯字清單
            Cache::forget('typo_list_cache');
        }
    }

    /**
     * @throws GuzzleException
     */
    public function sendTextMsg($msg, $text, $quickReply = [], $isQuote = false): void
    {
        $this->messageService->replyTextMsg($msg, $text, $quickReply, $isQuote);
    }

    /**
     * @throws GuzzleException
     */
    public function sendImgMsg($msg, $url, $quickReply): void
    {
        $this->messageService->replyImgMsg($msg, $url, $quickReply);
    }

    /**
     * @throws GuzzleException
     */
    public function sendFlexMsg($msg, $issue): void
    {
        $this->messageService->replyFlexMsg($msg, $issue);
    }

    /**
     * @throws GuzzleException
     */
    public function sendInfoFlexMsg($msg, $infoData, $quickReply = []): void
    {
        $this->messageService->replyInfoFlexMsg($msg, $infoData, $quickReply);
    }

    /**
     * @throws GuzzleException
     */
    public function sendBattleLogFlexMsg($msg, $logs, $quickReply = [], $infoData = null): void
    {
        $this->messageService->replyBattleLogFlexMsg($msg, $logs, $quickReply, $infoData);
    }

    /**
     * @throws GuzzleException
     */
    public function sendWelcomeMsg($msg, $heroList, $quickReply = []): void
    {
        $this->messageService->replyWelcomeMsg($msg, $heroList, $quickReply);
    }

    /**
     * @throws GuzzleException
     */
    public function sendHeroListFlexMsg($msg, $heroList, $quickReply = [], $actionPrefix = '選角', $footerText = '請點擊上方英雄即可選擇'): void
    {
        $this->messageService->replyHeroListFlexMsg($msg, $heroList, $quickReply, $actionPrefix, $footerText);
    }

    /**
     * @throws GuzzleException
     */
    public function sendToastFlexMsg($msg, $text, $quickReply = [], $themeColor = '#00B900', $isQuote = false, $altText = '系統通知', ?string $quoteText = null): void
    {
        $this->messageService->replyToastFlexMsg($msg, $text, $quickReply, $themeColor, $isQuote, $altText, $quoteText);
    }

    /**
     * @throws GuzzleException
     */
    public function sendButtonsTemplateMsg($msg, $altText, $title, $text, $actions = [], $isQuote = false, $thumbnailImageUrl = null): void
    {
        $this->messageService->replyButtonsTemplateMsg($msg, $altText, $title, $text, $actions, $isQuote, $thumbnailImageUrl);
    }
}