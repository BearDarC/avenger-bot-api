<?php

namespace App\Http\Service\Avenger;

use App\Models\HeroImageModel;
use App\Models\HeroListModel;
use App\Models\TypoCheckUserModel;
use App\Models\TypoListenGroupModel;
use App\Models\TypoListModel;
use App\Models\TypoLogModel;
use App\Models\TypoReplyModel;
use App\Models\TypoWhitelistModel;
use App\Models\UserBossAbilityModel;
use App\Models\UserListModel;
use App\Models\UserSelectHeroModel;
use Carbon\Carbon;
use GuzzleHttp\Exception\GuzzleException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class CommandService
{
    public array $issue = [
        '?' => [
            '🧾 英雄列表 (更換英雄)' => '秀角',
            '🖼️ 新增英雄圖片' => '加圖',
            '🗳️ 隨機抽英雄圖' => '抽',
            '✨ 新增英雄名單' => '加角',
            // '🏆 錯字排行榜'          => '錯字排行',
            // '👤 我的錯字統計'        => '我的錯字',
            // '🔥 熱門易錯字'          => '熱門錯字',
            // '🔍 查別人錯字(需標記)'   => '查錯字',
            // '🛡️ 新增錯字白名單'      => '白名單',
        ],
        '打王' => [
            '⚠ 召喚 Boss' => '打王',
            'ℹ️ 戰鬥資訊' => '資訊',
            '🔪 發動攻擊' => '攻擊',
            '💉 治癒生命' => '治療',
            '🛡 進行防禦' => '防禦',
            '💥 施放大招' => '大招',
        ],
    ];

    public array $quickReply_1 = [
        '?' => '❓',
        '打王' => '⚠',
        '忘記' => '❌',
        '秀角' => '🧾',
        '加圖' => '🖼️',
        '抽' => '🗳',
    ];

    public array $quickReply_2 = [
        '?' => '❓',
        '抽' => '🗳',
        '打王' => '⚠',
        '攻擊' => '🔪',
        '治療' => '💉',
        '防禦' => '🛡',
        '大招' => '💥',
    ];

    private array $hero = [];

    private MessageSenderInterface $messageService;

    private string $platform;

    public function __construct(string $platform = 'line')
    {
        $this->platform = $platform;
        $this->messageService = match ($platform) {
            'telegram' => new TelegramMessageService(),
            default => new LineMessageService(),
        };

        // 英雄列表
        $tmp = HeroListModel::all();
        foreach ($tmp as $v) {
            $this->hero[] = $v->id.'. '.$v->name;
        }
    }

    public function getChannel($channel)
    {
        // 使用者 or 群組
        switch ($channel['type']) {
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
        // 優化：使用 Eager Loading 將 3 次 DB 查詢合併為 1 次
        $user = UserListModel::with('selection.hero')->where('userId', $channel)->first();

        $heroName = $user?->selection?->hero?->name;

        return $heroName ? ($heroName.':'."\r\n") : '';
    }

    public function getHeroName($channel): ?string
    {
        $user = UserListModel::with('selection.hero')->where('userId', $channel)->first();

        return $user?->selection?->hero?->name;
    }

    public function goJoinOrFollow($lineEventsRequestData): void
    {
        // 加機器人 or 刪機器人
        $type = $lineEventsRequestData->getType();
        $channel = $this->getChannel($lineEventsRequestData->getSource());

        switch ($type) {
            case 'join':
            case 'follow':
                // 優化：呼叫集中的使用者管理方法
                $knownChatName = method_exists($lineEventsRequestData, 'getChatName') ? $lineEventsRequestData->getChatName() : null;
                $this->findOrCreateUser($channel, null, $knownChatName);
                $this->sendWelcomeMsg($lineEventsRequestData, $this->hero, $this->quickReply_1);
                break;
            case 'leave':
            case 'unfollow':
                // 優化：直接使用 findByLineId 找到模型後刪除，更符合 Eloquent 風格
                $user = UserListModel::findByLineId($channel);
                $user?->delete(); // 關聯刪除應在 Model 層用事件處理
                TypoListenGroupModel::where('channel_id', $channel)->delete();
                break;
        }
    }

    /**
     * @throws GuzzleException
     */
    public function commandText($lineEventsRequestData): void
    {
        $channel = $this->getChannel($lineEventsRequestData->getSource());
        $text = $this->getHero($channel);
        $userMessage = $lineEventsRequestData->getMessage()['text'];
        $messageArrry = explode(' ', $userMessage);

        $command = $messageArrry[0] ?? '';
        $content = $messageArrry[1] ?? '';

        if ($command == '錯字') {
            // 移除開頭的「錯字」指令，保留後面的完整字串，避免空白導致切割失敗 (例如:「錯字 覺的 -> 覺得」)
            $typoString = trim(mb_substr($userMessage, 2));
            $typo = explode('->', $typoString);
            $wrongText = trim($typo[0] ?? '');
            $correctText = trim($typo[1] ?? '');

            // 加入防呆保護，避免陣列不存在導致機器人崩潰
            if (! empty($wrongText) && ! empty($correctText)) {
                $this->addTypoList($wrongText, $correctText);
                $this->sendToastFlexMsg($lineEventsRequestData, '已加入錯字庫！', [], '#00B900', false, '錯字錯字！');
            }

            return;
        }

        if ($command == '白名單') {
            // 移除開頭的「白名單」指令，保留後面的完整字串
            $whitelistWord = trim(mb_substr($userMessage, 3));

            // 加入防呆保護
            if (! empty($whitelistWord)) {
                $isAdded = $this->addTypoWhitelist($whitelistWord);
                if ($isAdded) {
                    $this->sendToastFlexMsg($lineEventsRequestData, "已將「{$whitelistWord}」加入白名單！\n下次檢查錯字時會自動忽略此詞彙。", [], '#00B900', false, '新增成功');
                } else {
                    $this->sendToastFlexMsg($lineEventsRequestData, "「{$whitelistWord}」已經在白名單裡面囉！", [], '#FF9800', false, '重複新增');
                }
            } else {
                $this->sendToastFlexMsg($lineEventsRequestData, "格式錯誤！請輸入如：\n白名單 睡覺的", [], '#E53935', false, '格式錯誤');
            }

            return;
        }

        if ($command == '加入錯字事件') {
            $data = ['is_active' => true];
            if (method_exists($lineEventsRequestData, 'getChatName') && $lineEventsRequestData->getChatName()) {
                $data['name'] = mb_substr($lineEventsRequestData->getChatName(), 0, 100);
            }
            TypoListenGroupModel::updateOrCreate(['channel_id' => $channel], $data);
            $this->sendToastFlexMsg($lineEventsRequestData, '已開啟此頻道的錯字檢查功能！', [], '#00B900', false, '開啟成功');

            return;
        }

        if ($command == '移除錯字事件') {
            TypoListenGroupModel::where('channel_id', $channel)->update(['is_active' => false]);
            $this->sendToastFlexMsg($lineEventsRequestData, '已關閉此頻道的錯字檢查功能！', [], '#FF9800', false, '移除成功');

            return;
        }

        if ($command == '開啟AI互動') {
            $data = ['is_ai_active' => true];
            if (method_exists($lineEventsRequestData, 'getChatName') && $lineEventsRequestData->getChatName()) {
                $data['name'] = mb_substr($lineEventsRequestData->getChatName(), 0, 100);
            }
            TypoListenGroupModel::updateOrCreate(['channel_id' => $channel], $data);
            $this->sendToastFlexMsg($lineEventsRequestData, '已開啟此頻道的 AI 互動功能！', [], '#00B900', false, '開啟成功');

            return;
        }

        if ($command == '關閉AI互動') {
            TypoListenGroupModel::where('channel_id', $channel)->update(['is_ai_active' => false]);
            $this->sendToastFlexMsg($lineEventsRequestData, '已關閉此頻道的 AI 互動功能！', [], '#FF9800', false, '移除成功');

            return;
        }

        $checkUserId = $lineEventsRequestData->getSource()['userId'] ?? null;

        // 檢查使用者是否在排除檢查名單內
        $isExcluded = false;
        if ($checkUserId) {
            $isExcluded = in_array($checkUserId, TypoCheckUserModel::getExcludedUserIds());
        }

        // 檢查這個群組/頻道是否有在資料庫中被啟用錯字檢查，且使用者不在排除名單內
        $isTypoCheckEnabled = TypoListenGroupModel::isTypoCheckEnabled($channel);
        if ($isTypoCheckEnabled && $checkUserId && ! $isExcluded) {
            if ($this->handleTypoCheck($lineEventsRequestData, $userMessage, $checkUserId, $channel)) {
                return;
            }
        }

        // 優化：集中處理使用者/頻道的查找、建立與名稱更新
        $knownChatName = method_exists($lineEventsRequestData, 'getChatName') ? $lineEventsRequestData->getChatName() : null;
        $user = $this->findOrCreateUser($channel, null, $knownChatName);

        // 如果是新建立的使用者/頻道，發送歡迎訊息並中止後續指令
        if ($user->wasRecentlyCreated) {
            $this->sendWelcomeMsg($lineEventsRequestData, $this->hero, $this->quickReply_1);

            return;
        }

        // Block commands if user has not chosen a hero yet
        $allowedWhenUnchosen = ['選角', '秀角', '?', '加角'];
        if ($user->status === 'UNCHOICE' && ! in_array($command, $allowedWhenUnchosen)) {
            $this->sendToastFlexMsg($lineEventsRequestData, '請先從英雄列表中選擇一位英雄！', $this->quickReply_1, '#E53935', false, '請先選角');

            return;
        }

        // 只有在 user 存在，且 (狀態不是 UNCHOICE 或 指令是'選角') 的情況下才繼續
        $user_id = $user->id;
        if (! in_array($user->status, ['UNCHOICE', 'ADDING'])) {
            // 當使用者在非 ADDING 狀態下又觸發了其他指令，清除之前可能未完成的圖片上傳狀態
            UserListModel::updateUserStatus($user_id, $user->status);
            HeroImageModel::deleteAddingImagesForUser($user_id);
        }

        $battleService = new BattleService;

        switch ($command) {
            case '?':
                $this->sendFlexMsg($lineEventsRequestData, $this->issue);
                break;
            case '錯字排行':
            case '我的錯字':
            case '他的錯字':
            case '查錯字':
            case '熱門錯字':
                $this->handleTypoReportCommands($command, $content, $lineEventsRequestData, $user_id, $checkUserId, $channel);
                break;
            case '抽':
                $data = HeroImageModel::query();
                if (count($messageArrry) == 2 && is_numeric($command)) {
                    $data->where('hero_id', $content);
                }
                $url = $data->pluck('image', 'id')->toArray();
                if (count($messageArrry) == 2 && is_numeric($command) && ! $url) {
                    $toastText = '請輸入正確編號~';
                    $this->sendToastFlexMsg($lineEventsRequestData, $toastText, $this->quickReply_1, '#E53935', false, '查無圖片');

                    return;
                }
                if (count($messageArrry) > 2) {
                    return;
                }
                $key = array_rand($url);
                $url = $url[$key];
                $selection = UserSelectHeroModel::findByUserId($user_id);
                $selection?->update(['image_id' => $key]);
                $this->sendImgMsg($lineEventsRequestData, $url, $this->quickReply_1);
                break;
            case '忘記':
                if ($content) {
                    return;
                }
                $image_id = UserSelectHeroModel::getImageIdByUserId($user_id);
                if (! $image_id) {
                    $toastText = '沒有圖片可以忘記~';
                    $this->sendToastFlexMsg($lineEventsRequestData, $toastText, $this->quickReply_1, '#E53935', false, '忘記失敗');
                    break;
                }
                $img = HeroImageModel::find($image_id);
                $name = HeroListModel::find($img->hero_id)?->name;
                $toastText = (! str_contains($text, $name)) ? '他是誰... 我忘了~' : '我絕對不會忘記...自己的~';
                HeroImageModel::destroy($image_id);
                Storage::delete($img->image.'.jpg');
                $this->sendToastFlexMsg($lineEventsRequestData, $toastText, $this->quickReply_1, '#00B900', false, $toastText);
                break;
            case '秀角':
                $this->sendHeroListFlexMsg($lineEventsRequestData, $this->hero, $this->quickReply_1);
                break;
            case '加角':
                $themeColor = '#00B900';
                if (! $content) {
                    $toastText = '請輸入英雄名字 (範例: 加角 英雄名字)';
                    $themeColor = '#E53935';
                } else {
                    $tmp = HeroListModel::getHeroByName($content);
                    $toastText = ($content.($tmp ? '已在清單中~' : '已新增清單~'));
                    if (! $tmp) {
                        HeroListModel::create(['name' => $content]);
                    }
                }
                $this->sendToastFlexMsg($lineEventsRequestData, $toastText, $this->quickReply_1, $themeColor, false, '新增英雄');
                break;
            case '選角':
                $themeColor = '#00B900'; // 預設成功為綠色
                if (! $content) {
                    $toastText = '請輸入英雄編號~';
                    $themeColor = '#E53935'; // 錯誤提示為紅色
                } else {
                    $name = HeroListModel::find($content)?->name;
                    if (! $name) {
                        $toastText = '請輸入正確編號~';
                        $themeColor = '#E53935'; // 錯誤提示為紅色
                    } else {
                        $heroSelect = UserSelectHeroModel::findByUserId($user_id);
                        if (! $heroSelect) {
                            UserSelectHeroModel::create(['user_id' => $user_id, 'hero_id' => $content]);
                        } else {
                            $heroSelect->update(['hero_id' => $content]);
                            UserBossAbilityModel::updateHeroForUser($user_id, $content);
                        }
                        UserListModel::updateUserStatus($user_id, 'CHOICE');
                        $toastText = ($name.'即將為你服務~');
                    }
                }
                $this->sendToastFlexMsg($lineEventsRequestData, $toastText, $this->quickReply_1, $themeColor, false, '選角服務 :3');
                break;
            case '加圖':
                if (! $content) {
                    // 呼叫可點選的英雄列表，並替換點擊後的指令為「加圖」
                    $this->sendHeroListFlexMsg($lineEventsRequestData, $this->hero, $this->quickReply_1, '加圖', '請點擊上方英雄以準備上傳圖片');

                    return; // 中斷，因為已經發送了 Flex Message
                } else {
                    $name = HeroListModel::find($content)?->name;
                    if (! $name) {
                        $text .= '請輸入正確編號~';
                        $this->sendToastFlexMsg($lineEventsRequestData, $text, $this->quickReply_1, '#E53935');

                        return;
                    }

                    if ($user->status == 'ADDING') {
                        HeroImageModel::updateHeroForAddingImage($user_id, $content);
                    } else {
                        UserListModel::updateUserStatus($user_id, 'ADDING');
                        HeroImageModel::create([
                            'hero_id' => $content,
                            'user_id' => $user_id,
                            'status' => 'ADDING',
                        ]);
                    }
                    $text .= ('請上傳 '.$name.' 的圖片~');
                    $this->sendToastFlexMsg($lineEventsRequestData, $text, $this->quickReply_1, '#00B900', false, '準備上傳圖片');
                }
                break;
            case '打王':
                if ($content) {
                    return;
                }
                $logs = $battleService->startBattle($user_id, $text);
                if (is_array($logs)) {
                    $infoData = $battleService->getInfo($user_id, $text);
                    $this->sendBattleLogFlexMsg($lineEventsRequestData, $logs, $this->quickReply_2, $infoData);
                } else {
                    $this->sendToastFlexMsg($lineEventsRequestData, $logs, $this->quickReply_2, '#E53935', false, '召喚失敗');
                }
                break;
            case '資訊':
                if ($content) {
                    return;
                }
                $infoData = $battleService->getInfo($user_id, $text);
                if ($infoData) {
                    $this->sendInfoFlexMsg($lineEventsRequestData, $infoData, $this->quickReply_2);
                } else {
                    $text .= '請先開始戰鬥';
                    $this->sendToastFlexMsg($lineEventsRequestData, $text, $this->quickReply_2, '#E53935', false, '請先開始戰鬥');
                }
                break;
            case '攻擊':
            case '治療':
            case '防禦':
            case '大招':
                if ($content) {
                    return;
                }
                $logs = $battleService->executeAction($command, $user_id, $text);
                if (is_array($logs)) {
                    $infoData = $battleService->getInfo($user_id, $text);
                    $this->sendBattleLogFlexMsg($lineEventsRequestData, $logs, $this->quickReply_2, $infoData);
                } else {
                    $this->sendToastFlexMsg($lineEventsRequestData, $logs, $this->quickReply_2, '#E53935', false, '戰鬥提醒');
                }
                break;
            default:
                $isAiChatEnabled = config('services.gemini.ai_chat_enabled', true);
                $isGroupEnabled = TypoListenGroupModel::isAiEnabled($channel);
                if ($isAiChatEnabled && $isGroupEnabled) {
                    $heroName = $this->getHeroName($channel);
                    $customPrompt = TypoListenGroupModel::getAiPrompt($channel);
                    if (empty($heroName) && empty($customPrompt)) {
                        break;
                    }

                    $maxLimit = (int) config('services.gemini.chat_max_limit', 10);
                    $cacheKey = "chat_history_{$channel}";
                    $history = Cache::get($cacheKey, []);

                    // 確保舊快取結構相容（轉換為無 user_name 且包含 id 的新結構）
                    $migrated = false;
                    foreach ($history as $index => &$item) {
                        if (!isset($item['id'])) {
                            $item['id'] = $index;
                            $migrated = true;
                        }
                        if (isset($item['user_name'])) {
                            unset($item['user_name']);
                            $migrated = true;
                        }
                    }
                    unset($item);
                    if ($migrated) {
                        Cache::put($cacheKey, $history, 86400);
                    }

                    // 算出遞增的穩定 ID
                    $nextId = 0;
                    if (!empty($history)) {
                        $nextId = (int)(end($history)['id'] ?? 0) + 1;
                    }

                    // 將新對話儲存為簡化的陣列（只包含 id、text 與 quote_token）
                    $history[] = [
                        'id' => $nextId,
                        'text' => $userMessage,
                        'quote_token' => $lineEventsRequestData->getMessage()['quoteToken'] ?? null,
                    ];

                    // 確保歷史訊息不超過上限
                    if (count($history) > $maxLimit) {
                        $history = array_slice($history, -$maxLimit);
                    }

                    // 取得或產生下次觸發門檻
                    $triggerKey = "chat_trigger_count_{$channel}";
                    $nextTriggerCount = Cache::get($triggerKey);
                    if ($nextTriggerCount === null || $nextTriggerCount > $maxLimit) {
                        $nextTriggerCount = rand(1, $maxLimit);
                        Cache::put($triggerKey, $nextTriggerCount, 86400);
                        \Illuminate\Support\Facades\Log::info("AI Chat Threshold Generated: channel={$channel}, new threshold={$nextTriggerCount}");
                    }
                    
                    $currentCount = count($history);
                    \Illuminate\Support\Facades\Log::info("AI Chat Progress: ({$currentCount} / {$nextTriggerCount})");

                    if (count($history) >= $nextTriggerCount) {
                        $customPrompt = TypoListenGroupModel::getAiPrompt($channel);
                        \Illuminate\Support\Facades\Log::info("AI Chat triggered for channel {$channel} at count ".count($history)." (trigger threshold: {$nextTriggerCount}).");

                        $geminiService = new GeminiService;
                        $result = $geminiService->chat($history, $heroName, $customPrompt);

                        if ($result && ! empty($result['is_interesting']) && ! empty($result['reply'])) {
                            $reply = $result['reply'];
                            $replyToIndex = isset($result['reply_to_index']) ? (int) $result['reply_to_index'] : -1;
                            $quoteToken = null;

                            // 如果 AI 判定有想要回應的特定訊息 ID，則取得對應的 quote_token
                            foreach ($history as $item) {
                                if (isset($item['id']) && (int)$item['id'] === $replyToIndex) {
                                    $quoteToken = $item['quote_token'] ?? null;
                                    \Illuminate\Support\Facades\Log::info("AI Chat reply_to_index match found: ID={$replyToIndex}, text={$item['text']}, quoteToken=".($quoteToken ? 'yes' : 'no'));
                                    break;
                                }
                            }

                            if ($quoteToken === null) {
                                \Illuminate\Support\Facades\Log::info('AI Chat reply_to_index is -1 or invalid, no message quoted.');
                            }

                            // 發送訊息（如果有 quoteToken 則進行引用，否則直接傳出）
                            $this->sendTextMsg($lineEventsRequestData, $reply, [], $quoteToken ?? false);
                        } else {
                            \Illuminate\Support\Facades\Log::info("AI Chat skipped for channel {$channel} because Gemini determined there was no interesting highlight.");
                        }

                        // 觸發後清空歷史快取並重新產生下一次的隨機觸發門檻
                        Cache::forget($cacheKey);
                        $nextTriggerCount = rand(1, $maxLimit);
                        Cache::put($triggerKey, $nextTriggerCount, 86400);
                    } else {
                        // 未滿門檻，將更新後的歷史對話存回快取，設定 24 小時有效期間
                        Cache::put($cacheKey, $history, 86400);
                    }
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
        $user = UserListModel::findByLineId($channel);
        if ($user->status == 'ADDING') {
            $uuid = uniqid();
            Storage::put('/UploadPhoto/'.$uuid.'.jpg', $content);
            $md5 = md5_file(storage_path("app/UploadPhoto/{$uuid}.jpg"));
            $exist = HeroImageModel::existsWithImageHash($md5);
            if (! $exist) {
                Storage::move("/UploadPhoto/{$uuid}.jpg", "/UploadPhoto/{$md5}.jpg");
                HeroImageModel::finalizeAddingImage($user->id, $md5);
                UserListModel::updateUserStatus($user->id, 'CHOICE');
                $toastText = '圖片已成功上傳！';
            } else {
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
        switch ($keyword) {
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

    /**
     * 集中處理使用者查找、建立與名稱更新的邏輯
     */
    private function findOrCreateUser(string $lineId, ?string $sourceId = null, ?string $knownDisplayName = null): UserListModel
    {
        $user = UserListModel::findByLineId($lineId);
        $knownDisplayName = is_string($knownDisplayName) ? trim($knownDisplayName) : null;
        if ($knownDisplayName === '') {
            $knownDisplayName = null;
        }

        // 1. 如果使用者不存在，則建立
        if (! $user) {
            $displayName = $knownDisplayName;
            if ($displayName === null && in_array($this->platform, ['line', 'telegram'], true) && method_exists($this->messageService, 'getProfile')) {
                $displayName = $this->messageService->getProfile($lineId, $sourceId);
            }

            return UserListModel::create([
                'userId' => $lineId,
                'name' => $displayName,
                'name_updated_at' => now(),
                'status' => 'UNCHOICE',
                'platform' => $this->platform,
            ]);
        }

        $needsUpdate = empty($user->name) ||
            (in_array($this->platform, ['line', 'telegram'], true) && (empty($user->name_updated_at) || Carbon::parse($user->name_updated_at)->diffInDays(now()) >= 7));

        if ($needsUpdate) {
            $displayName = $knownDisplayName;
            if ($displayName === null && method_exists($this->messageService, 'getProfile')) {
                $displayName = $this->messageService->getProfile($lineId, $sourceId);
            }

            if ($displayName) {
                $updateData = ['name_updated_at' => now()];
                if ($displayName !== $user->name) {
                    $updateData['name'] = $displayName;
                }
                $user->update($updateData);
            }
        }

        return $user;
    }

    /**
     * 處理錯字檢查相關邏輯
     *
     * @throws GuzzleException
     */
    private function handleTypoCheck($lineEventsRequestData, string $userMessage, string $checkUserId, string $channel): bool
    {
        // 確保發言的「個人」存在於資料庫中
        $knownDisplayName = method_exists($lineEventsRequestData, 'getDisplayName') ? $lineEventsRequestData->getDisplayName() : null;
        $individualUser = $this->findOrCreateUser($checkUserId, $channel, $knownDisplayName);
        $internalUserId = $individualUser->id;

        $typoResult = $this->commandCheckTextTypo($userMessage, $internalUserId, $channel);
        if (! empty($typoResult)) {
            // 發現錯字！使用複合式回覆
            $this->sendToastFlexMsg(
                $lineEventsRequestData,
                $typoResult['corrections'],
                [],
                '#FF9800', // 警告橘
                true, // 啟用引用回覆
                '嗶嗶嗶~ 有錯字！',
                $typoResult['random_reply']
            );

            return true;
        }

        return false;
    }

    /**
     * 處理所有錯字統計報告相關的指令
     *
     * @throws GuzzleException
     */
    private function handleTypoReportCommands(string $command, string $content, $lineEventsRequestData, ?int $user_id, ?string $checkUserId, string $channel): void
    {
        $isGroup = ($lineEventsRequestData->getSource()['type'] ?? '') === 'group';

        switch ($command) {
            case '錯字排行':
                // 防呆：錯字排行指令只應在群組內使用
                if (! $isGroup) {
                    $this->sendToastFlexMsg($lineEventsRequestData, '「錯字排行」指令只能在群組中使用哦！', [], '#E53935', false, '指令錯誤');
                    break;
                }
                [$start, $end, $timeLabel] = $this->getTimeRangeAndLabel($content);
                $leaders = TypoLogModel::getUserRanking($channel, null, $start, $end, 5);
                $this->messageService->replyTypoLeaderboardFlexMsg($lineEventsRequestData, $leaders, $timeLabel);
                break;

            case '我的錯字':
                [$start, $end, $timeLabel] = $this->getTimeRangeAndLabel($content);
                $individualUser = $checkUserId ? UserListModel::findByLineId($checkUserId) : null;
                $targetUserId = $individualUser ? $individualUser->id : $user_id;
                $myTypos = TypoLogModel::getTypoRanking(null, $targetUserId, $start, $end, 5);
                $userName = $individualUser->name ?? UserListModel::find($user_id)?->name ?? '你';
                $this->messageService->replyPersonalTypoFlexMsg($lineEventsRequestData, $userName, $myTypos, $timeLabel);
                break;

            case '他的錯字':
            case '查錯字':
                $mentionees = $lineEventsRequestData->getMessage()['mention']['mentionees'] ?? [];
                if (empty($mentionees)) {
                    $this->sendToastFlexMsg($lineEventsRequestData, '請 @標記 你想查詢的人！', [], '#E53935', false, '查詢失敗');
                    break;
                }

                $targetLineId = $mentionees[0]['userId'] ?? null;
                if (! $targetLineId) {
                    $this->sendToastFlexMsg($lineEventsRequestData, '無法解析標記對象！請確認標記是否正確。', [], '#E53935', false, '解析失敗');
                    break;
                }

                $targetUser = UserListModel::findByLineId($targetLineId);
                if (! $targetUser) {
                    $this->sendToastFlexMsg($lineEventsRequestData, '資料庫中找不到這個人的紀錄哦！', [], '#E53935', false, '查無此人');
                    break;
                }

                // 從訊息陣列中尋找是否有輸入「時間關鍵字」
                $timeKeyword = null;
                $timeKeywords = ['全部', '所有', '上週', '上一週', '本月', '這個月', '一個月', '上月', '上個月', '今年', '去年', '本週', '這週', '一週'];
                // 把 @user 這種 mention tag 濾掉，避免影響時間關鍵字判斷
                $filteredMessageArray = array_filter(explode(' ', $lineEventsRequestData->getMessage()['text']), function ($word) {
                    return ! str_starts_with($word, '@');
                });
                foreach ($filteredMessageArray as $word) {
                    if (in_array($word, $timeKeywords)) {
                        $timeKeyword = $word;
                        break;
                    }
                }

                [$start, $end, $timeLabel] = $this->getTimeRangeAndLabel($timeKeyword);
                $hisTypos = TypoLogModel::getTypoRanking(null, $targetUser->id, $start, $end, 5);
                $userName = $targetUser->name ?? '這名玩家';
                $this->messageService->replyPersonalTypoFlexMsg($lineEventsRequestData, $userName, $hisTypos, $timeLabel);
                break;

            case '熱門錯字':
                // 防呆：熱門錯字指令只應在群組內使用
                if (! $isGroup) {
                    $this->sendToastFlexMsg($lineEventsRequestData, '「熱門錯字」指令只能在群組中使用哦！', [], '#E53935', false, '指令錯誤');
                    break;
                }
                [$start, $end, $timeLabel] = $this->getTimeRangeAndLabel($content);
                $topTypos = TypoLogModel::getTypoRanking($channel, null, $start, $end, 5);
                $this->messageService->replyTopTyposFlexMsg($lineEventsRequestData, $topTypos, $timeLabel);
                break;
        }
    }

    public function commandCheckTextTypo($userMessage, $userId = null, ?string $channel = null): array
    {
        // 導入快取機制：將錯字清單暫存 60 分鐘，大幅降低 DB 查詢負擔
        $typos = Cache::remember('typo_list_cache', 3600, function () {
            // 僅載入非 AI 偵測的本地錯字名單，避免 AI 偵測到的錯字造成本機字串比對誤檢
            return TypoListModel::where('is_ai', false)->get();
        });

        // 1. 導入白名單快取機制：將合法字詞清單暫存 60 分鐘
        $whitelist = Cache::remember('typo_whitelist_cache', 3600, function () {
            return TypoWhitelistModel::pluck('word')->toArray();
        });

        $filteredMessage = $userMessage;
        foreach ($whitelist as $validWord) {
            $filteredMessage = str_replace($validWord, '***', $filteredMessage);
        }

        $corrections = [];
        foreach ($typos as $typo) {
            // 3. 改用遮蔽後的 $filteredMessage 來檢查錯字
            if (Str::contains($filteredMessage, $typo->wrong)) {
                $corrections[] = $typo->correct;

                // 如果有抓到使用者，就寫入錯字明細表
                if ($userId) {
                    TypoLogModel::create([
                        'user_id' => $userId,
                        'typo_id' => $typo->id,
                        'wrong_text' => mb_substr($userMessage, 0, 255),
                        'channel_id' => $channel,
                    ]);
                }
            }
        }

        if (empty($corrections)) {
            return [];
        }

        $randomReply = TypoReplyModel::inRandomOrder()->first()->reply;

        return [
            'random_reply' => $randomReply,
            'corrections' => array_slice($corrections, 0, 5),
        ];
    }

    public function addTypoList($wrongText, $correctText): void
    {
        $check = TypoListModel::getTypoByWrongText($wrongText);
        if (! $check) {
            TypoListModel::addTypo($wrongText, $correctText);
            // 新增錯字成功後清除快取，讓下次有人講話時能抓到最新的錯字清單
            Cache::forget('typo_list_cache');
        }
    }

    public function addTypoWhitelist(string $word): bool
    {
        $check = TypoWhitelistModel::where('word', $word)->exists();
        if (! $check) {
            TypoWhitelistModel::create(['word' => $word]);
            // 新增白名單成功後清除快取，下次檢查錯字時會自動重新撈取並快取
            Cache::forget('typo_whitelist_cache');

            return true;
        }

        return false;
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
