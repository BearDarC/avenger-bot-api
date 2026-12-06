<?php

namespace App\Http\Service\Avenger;

use App\Http\Entity\Avenger\TelegramRequestEntity;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class TelegramMessageService implements MessageSenderInterface
{
    private string $token;
    private string $apiBase;

    public function __construct()
    {
        $this->token = (string) config('services.telegram.bot_token');
        $this->apiBase = "https://api.telegram.org/bot{$this->token}";
    }

    /**
     * 取得使用者顯示名稱（透過 Telegram getChat API）
     */
    public function getProfile(string $id, ?string $sourceId = null): ?string
    {
        $attempts = 0;
        $maxAttempts = 2;

        while ($attempts < $maxAttempts) {
            $attempts++;
            try {
                $response = $this->http(10)->post("{$this->apiBase}/getChat", [
                    'chat_id' => $id,
                ]);

                if (!$response->successful()) {
                    return null;
                }

                $chat = $response->json('result');
                if (!is_array($chat)) {
                    return null;
                }

                $fullName = trim(($chat['first_name'] ?? '') . ' ' . ($chat['last_name'] ?? ''));

                return $fullName !== '' ? $fullName : ($chat['username'] ?? $chat['title'] ?? null);
            } catch (\Throwable $e) {
                if ($attempts < $maxAttempts) {
                    usleep(300000); // 偶發連線重置 (cURL error 35) 時等 0.3 秒自動重試一次
                    continue;
                }

                Log::channel('telegram')->warning('Telegram getProfile failed: ' . $this->maskToken($e->getMessage()));

                return null;
            }
        }

        return null;
    }

    /**
     * 回應 Inline 按鈕點擊，消除按鈕上的載入轉圈並顯示即時浮動提示
     */
    public function answerCallbackQuery(string $callbackQueryId, ?string $text = null): void
    {
        try {
            $payload = ['callback_query_id' => $callbackQueryId];
            if ($text !== null && $text !== '') {
                $payload['text'] = $text;
            }

            $this->http(5)->post("{$this->apiBase}/answerCallbackQuery", $payload);
        } catch (\Throwable $e) {
            Log::channel('telegram')->warning('Telegram answerCallbackQuery failed: ' . $this->maskToken($e->getMessage()));
        }
    }

    /**
     * 發送純文字訊息
     */
    public function replyTextMsg(object $msg, $text, array $quickReply = [], bool|string $isQuote = false): void
    {
        if (is_array($text)) {
            $text = implode("\n", $text);
        }

        $options = [];
        if (is_string($isQuote) && is_numeric($isQuote)) {
            $options['reply_parameters'] = ['message_id' => (int) $isQuote];
        } elseif ($isQuote && $msg->getMessageId()) {
            $options['reply_parameters'] = ['message_id' => $msg->getMessageId()];
        }

        $keyboard = $this->buildQuickReplyKeyboard($quickReply);
        if ($keyboard) {
            $options['reply_markup'] = $keyboard;
        }

        $this->sendText($msg->getChatId(), $this->esc((string) $text), $options);
    }

    /**
     * 發送圖片訊息（用於「抽」）
     */
    public function replyImgMsg(object $msg, string $url, array $quickReply = []): void
    {
        $photoPath = config('services.telegram.photo_path') ?: env('APP_PHOTO_PATH', '');
        $cleanUrl = ltrim($url, '/');
        $urlFile = preg_match('/\.(jpe?g|png|gif|webp)$/i', $cleanUrl) ? $cleanUrl : "{$cleanUrl}.jpg";
        $fullUrl = rtrim((string) $photoPath, '/') . '/' . $urlFile;

        $payload = [
            'chat_id' => $msg->getChatId(),
            'photo' => $fullUrl,
        ];

        $keyboard = $this->buildQuickReplyKeyboard($quickReply);
        if ($keyboard) {
            $payload['reply_markup'] = $keyboard;
        }

        $this->postApi('sendPhoto', $payload);
    }

    /**
     * 下載圖片二進位內容（用於「加圖」）
     */
    public function getImageContent(string $fileId): ?string
    {
        $response = $this->http(15)->post("{$this->apiBase}/getFile", [
            'file_id' => $fileId,
        ]);

        if (!$response->successful()) {
            Log::channel('telegram')->error('Telegram getFile error: ' . $response->body());

            return null;
        }

        $filePath = $response->json('result.file_path');
        if (!$filePath) {
            return null;
        }

        $fileResponse = $this->http(30)->get("https://api.telegram.org/file/bot{$this->token}/{$filePath}");

        return $fileResponse->successful() ? $fileResponse->body() : null;
    }

    /**
     * 發送歡迎訊息
     */
    public function replyWelcomeMsg(object $msg, array $heroList, array $quickReply = []): void
    {
        $html = "🎉 <b>歡迎加入復仇者聯盟！</b>\n\n"
            . "請點擊下方按鈕選擇一位英雄，開始你的冒險：";

        $this->sendText($msg->getChatId(), $html, ['parse_mode' => 'HTML']);
        $this->replyHeroListFlexMsg($msg, $heroList, $quickReply, '選角', '請點擊上方英雄即可選擇');
    }

    /**
     * 發送英雄列表（使用 Inline Keyboard 按鈕，每排 2 位）
     */
    public function replyHeroListFlexMsg(
        object $msg,
        array $heroList,
        array $quickReply = [],
        string $actionPrefix = '選角',
        string $footerText = '請點擊上方英雄即可選擇'
    ): void {
        $buttons = [];
        foreach ($heroList as $heroString) {
            [$id, $name] = explode('. ', $heroString, 2);
            $buttons[] = [
                'text' => "🦸 {$name}",
                'callback_data' => "{$actionPrefix} {$id}",
            ];
        }

        $rows = array_chunk($buttons, 2);

        $quickRows = $this->buildQuickReplyRows($quickReply);
        if (!empty($quickRows)) {
            $rows = array_merge($rows, $quickRows);
        }

        $html = "📜 <b>英雄列表</b>\n<i>" . $this->esc($footerText) . '</i>';

        $this->sendText($msg->getChatId(), $html, [
            'parse_mode' => 'HTML',
            'reply_markup' => ['inline_keyboard' => $rows],
        ]);
    }

    /**
     * 發送單行／系統通知（Toast）
     */
    public function replyToastFlexMsg(
        object $msg,
        $text,
        array $quickReply = [],
        string $themeColor = '#00B900',
        bool $isQuote = false,
        string $altText = '系統通知',
        ?string $quoteText = null
    ): void {
        if ($quoteText) {
            // 第一則：引用原始錯字訊息，回覆警告標題
            $quoteOptions = ['parse_mode' => 'HTML'];
            if ($isQuote && $msg->getMessageId()) {
                $quoteOptions['reply_parameters'] = ['message_id' => $msg->getMessageId()];
            }
            $this->sendText($msg->getChatId(), '🚨 <b>' . $this->esc($altText) . '</b>', $quoteOptions);

            // 第二則：吐槽語 + 正確的字
            $items = is_array($text) ? $text : [$text];
            $formattedItems = array_map(
                fn ($item) => '<b><code>' . $this->esc((string) $item) . '</code></b>',
                array_filter($items, fn ($item) => (string) $item !== '')
            );
            $correctionLine = implode('、', $formattedItems);

            $html = '💬 ' . $this->esc($quoteText) . "\n{$correctionLine}";

            $options = ['parse_mode' => 'HTML'];
            $keyboard = $this->buildQuickReplyKeyboard($quickReply);
            if ($keyboard) {
                $options['reply_markup'] = $keyboard;
            }

            $this->sendText($msg->getChatId(), $html, $options);

            return;
        }

        if (is_array($text)) {
            $text = implode("\n", $text);
        }

        $badge = match (strtoupper($themeColor)) {
            '#FF9800' => '⚠️',
            '#E53935' => '🔴',
            '#009688' => '💠',
            default => '✅',
        };

        $html = "{$badge} <b>" . $this->esc($altText) . "</b>\n"
            . $this->esc((string) $text);

        $options = ['parse_mode' => 'HTML'];
        if ($isQuote && $msg->getMessageId()) {
            $options['reply_parameters'] = ['message_id' => $msg->getMessageId()];
        }

        $keyboard = $this->buildQuickReplyKeyboard($quickReply);
        if ($keyboard) {
            $options['reply_markup'] = $keyboard;
        }

        $this->sendText($msg->getChatId(), $html, $options);
    }

    /**
     * 發送指令說明選單 (?)
     */
    public function replyFlexMsg(object $msg, array $issue): void
    {
        foreach ($issue as $category => $commands) {
            $title = ($category === '?') ? '📜 基本指令' : '⚔️ 打王指令';

            $buttons = [];
            foreach ($commands as $label => $commandText) {
                $buttons[] = [
                    'text' => $label,
                    'callback_data' => $commandText,
                ];
            }

            $html = "<b>{$title}</b>\n請點擊下方按鈕進行操作 👇";

            $this->sendText($msg->getChatId(), $html, [
                'parse_mode' => 'HTML',
                'reply_markup' => ['inline_keyboard' => array_chunk($buttons, 2)],
            ]);
        }
    }

    /**
     * 發送戰鬥資訊面板
     */
    public function replyInfoFlexMsg(object $msg, array $infoData, array $quickReply = []): void
    {
        $html = $this->formatBattleStatusHtml($infoData);

        $options = ['parse_mode' => 'HTML'];
        $keyboard = $this->buildQuickReplyKeyboard($quickReply);
        if ($keyboard) {
            $options['reply_markup'] = $keyboard;
        }

        $this->sendNewBattleCard($msg->getChatId(), $html, $options);
    }

    /**
     * 發送戰鬥紀錄（與狀態面板合併為單一戰鬥卡，點擊按鈕時原地更新）
     */
    public function replyBattleLogFlexMsg(object $msg, array $logs, array $quickReply = [], ?array $infoData = null): void
    {
        $heroName = $infoData['hero']['name'] ?? null;
        $bossName = $infoData['boss']['name'] ?? null;

        $logBlock = $this->formatBattleLogsBlock($logs, $heroName, $bossName);
        $updatedAt = now()->format('H:i:s');

        if ($infoData) {
            $html = "⚔️ <b>戰鬥狀態面板</b>\n"
                . "🕒 <code>最後更新 {$updatedAt}</code>\n"
                . "━━━━━━━━━━━━━━━━\n"
                . $logBlock . "\n\n"
                . $this->formatBattleFightersHtml($infoData);
        } else {
            $html = "🏁 <b>戰鬥結算</b>\n"
                . "🕒 <code>{$updatedAt}</code>\n"
                . "━━━━━━━━━━━━━━━━\n"
                . $logBlock;
        }

        $options = ['parse_mode' => 'HTML'];
        $keyboard = $this->buildQuickReplyKeyboard($quickReply);
        if ($keyboard) {
            $options['reply_markup'] = $keyboard;
        }

        // 若是從面板按鈕觸發：沒被洗上去就原地更新；被洗上去超過 5 則就清掉舊按鈕並重發到最底下
        if ($msg instanceof TelegramRequestEntity && $msg->isCallback() && $msg->getMessageId()) {
            $latestMsgId = (int) Cache::get("tg:latest_msg:{$msg->getChatId()}", 0);
            $isBuried = $latestMsgId > 0 && ($latestMsgId - $msg->getMessageId()) > 5;

            if (!$isBuried) {
                if ($this->editText($msg->getChatId(), $msg->getMessageId(), $html, $options)) {
                    return;
                }
            }
        }

        $this->sendNewBattleCard($msg->getChatId(), $html, $options);
    }

    private function sendNewBattleCard(string $chatId, string $html, array $options): void
    {
        $prevBattleMsgId = (int) Cache::get("tg:latest_battle_msg:{$chatId}", 0);
        if ($prevBattleMsgId > 0) {
            if (!$this->deleteMessage($chatId, $prevBattleMsgId)) {
                $this->clearInlineKeyboard($chatId, $prevBattleMsgId);
            }
        }

        $this->sendText($chatId, $html, $options);

        $newBattleMsgId = (int) Cache::get("tg:latest_msg:{$chatId}", 0);
        if ($newBattleMsgId > 0) {
            Cache::put("tg:latest_battle_msg:{$chatId}", $newBattleMsgId, now()->addHours(6));
        }
    }

    private function formatBattleStatusHtml(array $infoData): string
    {
        $updatedAt = now()->format('H:i:s');

        return "⚔️ <b>戰鬥狀態面板</b>\n"
            . "🕒 <code>最後更新 {$updatedAt}</code>\n"
            . "━━━━━━━━━━━━━━━━\n"
            . $this->formatBattleFightersHtml($infoData);
    }

    private function formatBattleFightersHtml(array $infoData): string
    {
        $hero = $infoData['hero'];
        $boss = $infoData['boss'];

        $heroHpBar = $this->buildProgressBar($hero['health_current'], $hero['health_max'], '🟩', '⬛', 6);
        $heroSpBar = $this->buildProgressBar($hero['rage_current'], 100, '🟨', '⬛', 6);

        $bossHpBar = $this->buildProgressBar($boss['health_current'], $boss['health_max'], '🟥', '⬛', 6);
        $bossSpBar = $this->buildProgressBar($boss['rage_current'], 100, '🟨', '⬛', 6);

        $bossEnrageBadge = !empty($boss['is_enraged']) ? ' 🔥<b>狂暴</b>' : '';

        return '🦸‍♂️ <b>' . $this->esc($hero['name']) . "</b> (Lv. {$hero['level']})\n"
            . "<code>HP</code> {$heroHpBar} <code>{$hero['health_current']}/{$hero['health_max']}</code>\n"
            . "<code>SP</code> {$heroSpBar} <code>{$hero['rage_current']}/100</code>\n\n"
            . '👿 <b><code>' . $this->esc($boss['name']) . "</code></b> (Lv. {$boss['level']}){$bossEnrageBadge}\n"
            . "<code>HP</code> {$bossHpBar} <code>{$boss['health_current']}/{$boss['health_max']}</code>\n"
            . "<code>SP</code> {$bossSpBar} <code>{$boss['rage_current']}/100</code>";
    }

    private function formatBattleLogsBlock(array $logs, ?string $heroName, ?string $bossName): string
    {
        $heroLogs = [];
        $bossLogs = [];
        $inBossPhase = false;

        foreach ($logs as $log) {
            $raw = (string) $log;
            if (!$inBossPhase && $bossName && (
                str_starts_with($raw, $bossName) ||
                str_starts_with($raw, "🔥 {$bossName}") ||
                $raw === '六顆無限寶石產生變化'
            )) {
                // 排除「{Boss}死亡了」歸在玩家擊殺結果
                if (!str_contains($raw, '死亡了')) {
                    $inBossPhase = true;
                }
            }

            if ($inBossPhase) {
                $bossLogs[] = $raw;
            } else {
                $heroLogs[] = $raw;
            }
        }

        if (!empty($heroLogs) && !empty($bossLogs)) {
            $heroBox = $this->renderLogQuoteBox(null, $heroLogs, $heroName, $bossName);
            $bossBox = $this->renderLogQuoteBox(null, $bossLogs, $heroName, $bossName);

            return "{$heroBox}\n{$bossBox}";
        }

        return $this->renderLogQuoteBox('📜 <b>本回合戰報</b>', $logs, $heroName, $bossName);
    }

    private function renderLogQuoteBox(?string $header, array $logs, ?string $heroName, ?string $bossName): string
    {
        $lines = $header ? [$header] : [];
        foreach ($logs as $log) {
            $formattedLog = str_replace(
                ['發動攻擊 ', '爆氣攻擊 ', '咆哮攻擊 '],
                ["發動攻擊\n  ", "爆氣攻擊\n  ", "咆哮攻擊\n  "],
                (string) $log
            );
            $escaped = $this->esc($formattedLog);
            // 高亮數字（傷害／補血數值）
            $escaped = preg_replace('/\b(\d+)\b/', '<code>$1</code>', $escaped);
            if ($heroName) {
                $escapedName = $this->esc($heroName);
                $escaped = str_replace($escapedName, "<b>{$escapedName}</b>", $escaped);
            }
            if ($bossName) {
                $escapedBoss = $this->esc($bossName);
                $escaped = str_replace($escapedBoss, "<b><code>{$escapedBoss}</code></b>", $escaped);
            }
            $lines[] = "▸ {$escaped}";
        }

        return '<blockquote>' . implode("\n", $lines) . '</blockquote>';
    }

    private function editText(string $chatId, int $messageId, string $text, array $options = []): bool
    {
        if (mb_strlen($text) > 4000) {
            return false;
        }

        $payload = array_merge([
            'chat_id' => $chatId,
            'message_id' => $messageId,
            'text' => $text,
        ], $options);

        return $this->postApi('editMessageText', $payload);
    }

    private function deleteMessage(string $chatId, int $messageId): bool
    {
        return $this->postApi('deleteMessage', [
            'chat_id' => $chatId,
            'message_id' => $messageId,
        ]);
    }

    private function clearInlineKeyboard(string $chatId, int $messageId): void
    {
        $this->postApi('editMessageReplyMarkup', [
            'chat_id' => $chatId,
            'message_id' => $messageId,
            'reply_markup' => ['inline_keyboard' => []],
        ]);
    }

    /**
     * 發送按鈕樣板訊息
     */
    public function replyButtonsTemplateMsg(
        object $msg,
        string $altText,
        ?string $title,
        string $text,
        array $actions = [],
        bool $isQuote = false,
        ?string $thumbnailImageUrl = null
    ): void {
        $html = '';
        if ($title) {
            $html .= '<b>' . $this->esc($title) . "</b>\n";
        }
        $html .= $this->esc($text);

        $buttons = [];
        foreach ($actions as $action) {
            $label = $action['label'] ?? '了解';
            if (($action['type'] ?? 'message') === 'uri' && !empty($action['uri'])) {
                $buttons[] = ['text' => $label, 'url' => $action['uri']];
            } else {
                $buttons[] = ['text' => $label, 'callback_data' => $action['text'] ?? $label];
            }
        }

        $options = ['parse_mode' => 'HTML'];
        if (!empty($buttons)) {
            $options['reply_markup'] = ['inline_keyboard' => array_chunk($buttons, 2)];
        }
        if ($isQuote && $msg->getMessageId()) {
            $options['reply_parameters'] = ['message_id' => $msg->getMessageId()];
        }

        $this->sendText($msg->getChatId(), $html, $options);
    }

    /**
     * 回覆錯字排行榜（支援按鈕切換時間區間與原地更新）
     */
    public function replyTypoLeaderboardFlexMsg(object $msg, $leaders, string $timeLabel = '本週'): void
    {
        $medals = ['🥇', '🥈', '🥉', '4️⃣', '5️⃣'];
        $rows = [];

        if (empty($leaders) || count($leaders) === 0) {
            $rows[] = '✨ ' . $this->esc("{$timeLabel}還沒有人打錯字哦！繼續保持！");
        } else {
            foreach ($leaders as $index => $leader) {
                $medal = $medals[$index] ?? '🏅';
                $name = $this->esc($leader->user->name ?? '未知英雄');
                $count = (int) $leader->total;
                $rows[] = "{$medal} <b>{$name}</b> — <code>{$count} 次</code>";
            }
        }

        $html = $this->formatTypoCardHtml(
            '🏆 <b>' . $this->esc($timeLabel) . '錯字王排行榜</b>',
            $rows
        );

        $options = [
            'parse_mode' => 'HTML',
            'reply_markup' => $this->buildTypoReportKeyboard($msg, '錯字排行', $timeLabel),
        ];

        $this->sendOrEditTypoCard($msg, $html, $options);
    }

    /**
     * 回覆個人錯字統計（支援按鈕切換時間區間與原地更新）
     */
    public function replyPersonalTypoFlexMsg(object $msg, $userName, $typos, string $timeLabel = '本週'): void
    {
        $rows = [];

        if (empty($typos) || count($typos) === 0) {
            $rows[] = '✨ ' . $this->esc("太完美了！{$timeLabel}沒有任何錯字紀錄！");
        } else {
            foreach ($typos as $typo) {
                $wrong = $this->esc($typo->typo->wrong ?? '未知錯字');
                $correct = $this->esc($typo->typo->correct ?? '?');
                $count = (int) $typo->total;
                $rows[] = "• {$wrong} 👉 <b>{$correct}</b> (<code>{$count} 次</code>)";
            }
        }

        $html = $this->formatTypoCardHtml(
            '👤 <b>' . $this->esc($userName) . ' ' . $this->esc($timeLabel) . '錯字紀錄</b>',
            $rows
        );

        $rawText = (string) ($msg->getMessage()['text'] ?? '');
        $isQueryOther = str_starts_with($rawText, '查錯字') || str_starts_with($rawText, '他的錯字');

        $options = [
            'parse_mode' => 'HTML',
            'reply_markup' => $this->buildTypoReportKeyboard($msg, '我的錯字', $timeLabel, !$isQueryOther),
        ];

        $this->sendOrEditTypoCard($msg, $html, $options);
    }

    /**
     * 回覆熱門易錯字排行榜（支援按鈕切換時間區間與原地更新）
     */
    public function replyTopTyposFlexMsg(object $msg, $typos, string $timeLabel = '本週'): void
    {
        $medals = ['🥇', '🥈', '🥉', '4️⃣', '5️⃣'];
        $rows = [];

        if (empty($typos) || count($typos) === 0) {
            $rows[] = '✨ ' . $this->esc("{$timeLabel}還沒有任何錯字紀錄！");
        } else {
            foreach ($typos as $index => $typo) {
                $medal = $medals[$index] ?? '🏅';
                $wrong = $this->esc($typo->typo->wrong ?? '未知錯字');
                $correct = $this->esc($typo->typo->correct ?? '?');
                $count = (int) $typo->total;
                $rows[] = "{$medal} {$wrong} 👉 <b>{$correct}</b> (<code>{$count} 次</code>)";
            }
        }

        $html = $this->formatTypoCardHtml(
            '🔥 <b>' . $this->esc($timeLabel) . '熱門易錯字</b>',
            $rows
        );

        $options = [
            'parse_mode' => 'HTML',
            'reply_markup' => $this->buildTypoReportKeyboard($msg, '熱門錯字', $timeLabel),
        ];

        $this->sendOrEditTypoCard($msg, $html, $options);
    }

    private function formatTypoCardHtml(string $titleHtml, array $rows): string
    {
        $updatedAt = now()->format('H:i:s');

        return "{$titleHtml}\n"
            . "🕒 <code>更新時間 {$updatedAt}</code>\n"
            . "━━━━━━━━━━━━━━━━\n"
            . '<blockquote>' . implode("\n", $rows) . '</blockquote>';
    }

    private function buildTypoReportKeyboard(
        object $msg,
        string $activeCommand,
        string $timeLabel,
        bool $includeTimeFilters = true
    ): array {
        $keyboard = [];

        if ($includeTimeFilters) {
            $periods = ['本週', '上週', '本月', '全部'];
            $timeButtons = [];
            foreach ($periods as $period) {
                $label = $period === $timeLabel ? "✓ {$period}" : $period;
                $timeButtons[] = [
                    'text' => $label,
                    'callback_data' => "{$activeCommand} {$period}",
                ];
            }
            $keyboard[] = $timeButtons;
        }

        $isGroup = ($msg->getSource()['type'] ?? '') === 'group';
        if ($isGroup) {
            $tabs = [
                '錯字排行' => '🏆 錯字排行',
                '熱門錯字' => '🔥 熱門錯字',
                '我的錯字' => '👤 我的錯字',
            ];
            $tabButtons = [];
            foreach ($tabs as $cmd => $label) {
                $isActive = $includeTimeFilters && $cmd === $activeCommand;
                $tabButtons[] = [
                    'text' => $isActive ? "🔄 {$cmd}" : $label,
                    'callback_data' => "{$cmd} {$timeLabel}",
                ];
            }
            $keyboard[] = $tabButtons;
        } elseif ($includeTimeFilters) {
            $keyboard[] = [[
                'text' => '🔄 重新整理',
                'callback_data' => "{$activeCommand} {$timeLabel}",
            ]];
        }

        return ['inline_keyboard' => $keyboard];
    }

    private function sendOrEditTypoCard(object $msg, string $html, array $options): void
    {
        if ($msg instanceof TelegramRequestEntity && $msg->isCallback() && $msg->getMessageId()) {
            $latestMsgId = (int) Cache::get("tg:latest_msg:{$msg->getChatId()}", 0);
            $isBuried = $latestMsgId > 0 && ($latestMsgId - $msg->getMessageId()) > 5;

            if (!$isBuried && $this->editText($msg->getChatId(), $msg->getMessageId(), $html, $options)) {
                return;
            }
        }

        $this->sendText($msg->getChatId(), $html, $options);
    }

    private function buildQuickReplyKeyboard(array $quickReply): ?array
    {
        $rows = $this->buildQuickReplyRows($quickReply);

        return !empty($rows) ? ['inline_keyboard' => $rows] : null;
    }

    private function buildQuickReplyRows(array $quickReply): array
    {
        if (empty($quickReply)) {
            return [];
        }

        $labelMap = [
            '?' => '指令說明',
            '打王' => '召喚 Boss',
            '忘記' => '忘記圖片',
            '秀角' => '英雄列表',
            '加圖' => '新增圖片',
            '抽' => '抽張圖片',
            '攻擊' => '攻擊',
            '治療' => '治療',
            '防禦' => '防禦',
            '大招' => '大招',
        ];

        $generalButtons = [];
        $battleButtons = [];
        $battleCommands = ['攻擊', '治療', '防禦', '大招'];

        foreach ($quickReply as $commandText => $emoji) {
            $displayLabel = $labelMap[$commandText] ?? $commandText;
            $button = [
                'text' => "{$emoji} {$displayLabel}",
                'callback_data' => (string) $commandText,
            ];

            if (in_array($commandText, $battleCommands, true)) {
                $battleButtons[] = $button;
            } else {
                $generalButtons[] = $button;
            }
        }

        $rows = !empty($generalButtons) ? array_chunk($generalButtons, 3) : [];
        if (!empty($battleButtons)) {
            $rows = array_merge($rows, array_chunk($battleButtons, 4));
        }

        return $rows;
    }

    private function buildProgressBar(int $current, int $max, string $fillEmoji, string $emptyEmoji, int $length = 10): string
    {
        if ($max <= 0 || $current <= 0) {
            return str_repeat($emptyEmoji, $length);
        }
        if ($current >= $max) {
            return str_repeat($fillEmoji, $length);
        }

        $filled = (int) floor(($current / $max) * $length);
        $filled = max(1, min($length - 1, $filled));

        return str_repeat($fillEmoji, $filled) . str_repeat($emptyEmoji, $length - $filled);
    }

    private function esc(string $text): string
    {
        return htmlspecialchars($text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }

    private function sendText(string $chatId, string $text, array $options = []): void
    {
        // Telegram 單則訊息上限為 4096 字元
        $chunks = $this->splitText($text, 4000);
        $lastIndex = count($chunks) - 1;

        foreach ($chunks as $index => $chunk) {
            $payload = array_merge([
                'chat_id' => $chatId,
                'text' => $chunk,
            ], $options);

            // 只有最後一段附加按鈕，避免重複出現
            if ($index !== $lastIndex) {
                unset($payload['reply_markup']);
            }
            if ($index > 0) {
                unset($payload['reply_parameters']);
            }

            $ok = $this->postApi('sendMessage', $payload);
            // 若 HTML 格式偶發解析失敗，退回純文字重送，確保使用者能收到回覆
            if (!$ok && isset($payload['parse_mode'])) {
                unset($payload['parse_mode']);
                $payload['text'] = strip_tags($chunk);
                $this->postApi('sendMessage', $payload);
            }
        }
    }

    private function splitText(string $text, int $maxLength): array
    {
        if (mb_strlen($text) <= $maxLength) {
            return [$text];
        }

        $chunks = [];
        while (mb_strlen($text) > $maxLength) {
            $chunks[] = mb_substr($text, 0, $maxLength);
            $text = mb_substr($text, $maxLength);
        }
        if ($text !== '') {
            $chunks[] = $text;
        }

        return $chunks;
    }

    private function http(int $timeout = 15): \Illuminate\Http\Client\PendingRequest
    {
        $sslVerify = config('services.telegram.ssl_verify');
        $verify = $sslVerify !== null ? filter_var($sslVerify, FILTER_VALIDATE_BOOLEAN) : !app()->environment('local');

        return Http::withOptions([
            'verify' => $verify,
            'curl' => [
                CURLOPT_IPRESOLVE => CURL_IPRESOLVE_V4,
            ],
        ])->timeout($timeout);
    }

    private function maskToken(string $message): string
    {
        if ($this->token === '') {
            return $message;
        }

        return str_replace($this->token, '***', $message);
    }

    private function postApi(string $method, array $payload): bool
    {
        $attempts = 0;
        $maxAttempts = 2;

        while ($attempts < $maxAttempts) {
            $attempts++;
            try {
                $response = $this->http(15)->post("{$this->apiBase}/{$method}", $payload);

                if (!$response->successful()) {
                    $body = $response->body();

                    // 同一秒內連點造成內容相同，或觸發 429 限流時，不再退回重發新卡片（避免洗出多張卡片）
                    if ($method === 'editMessageText' && (
                        str_contains($body, 'message is not modified') ||
                        $response->status() === 429
                    )) {
                        if ($response->status() === 429) {
                            Log::channel('telegram')->warning("Telegram {$method} rate limited (429): " . $body);
                        }

                        return true;
                    }

                    Log::channel('telegram')->error("Telegram {$method} error: " . $body, [
                        'photo' => $payload['photo'] ?? null,
                    ]);

                    return false;
                }

                // 記錄機器人自己發出的最新 message_id，用於判斷戰鬥卡是否被洗上去
                if (in_array($method, ['sendMessage', 'sendPhoto'], true) && isset($payload['chat_id'])) {
                    $sentMessageId = $response->json('result.message_id');
                    if ($sentMessageId) {
                        Cache::put("tg:latest_msg:{$payload['chat_id']}", (int) $sentMessageId, now()->addHours(6));
                    }
                }

                return true;
            } catch (\Throwable $e) {
                if ($attempts < $maxAttempts) {
                    usleep(300000); // 偶發連線重置 (cURL error 35) 時等 0.3 秒自動重試一次
                    continue;
                }

                Log::channel('telegram')->error("Telegram {$method} exception: " . $this->maskToken($e->getMessage()));

                // editMessageText 因網路異常失敗時，不退回重發新卡片以免洗版
                return $method === 'editMessageText';
            }
        }

        return false;
    }
}
