<?php

namespace App\Http\Service\Avenger;

use Discord\Builders\MessageBuilder;
use Discord\Builders\Components\Button;
use Discord\Discord;
use Discord\Builders\Components\ActionRow;
use Discord\Builders\Components\SelectMenu;
use Discord\Builders\Components\Option;
use Discord\Parts\Channel\Message;
use Discord\Parts\Embed\Embed;
use Discord\Parts\Interactions\Interaction;
use App\Console\Commands\DiscordBotRun;
use Illuminate\Support\Facades\Log;

class DiscordMessageService
{
    private ?Discord $discord;

    public function __construct(?Discord $discord)
    {
        $this->discord = $discord;
    }

    /**
     * @param Message $originalMessage The original message from Discord.
     * @param MessageBuilder $builder The message builder with content.
     */
    private function reply(Message $originalMessage, MessageBuilder $builder): void
    {
        $originalMessage->reply($builder)->done(null, function (\Exception $e) {
            Log::error("Discord reply error: " . $e->getMessage());
        });
    }

    /**
     * Sends a plain text message.
     *
     * @param object $msg The request entity (DiscordRequestEntity).
     * @param string|array $text
     */
    public function replyTextMsg(object $msg, $text, array $quickReply = [], bool $isQuote = false): void
    {
        if (is_array($text))
        {
            $text = implode("\n", $text);
        }
        $builder = MessageBuilder::new()->setContent($text);
        if ($isQuote)
        {
            $builder->setReplyTo($msg->getOriginalMessage());
        }
        $this->addQuickReplies($builder, $quickReply);
        $this->reply($msg->getOriginalMessage(), $builder);
    }

    /**
     * Sends the hero list as a select menu.
     *
     * @param object $msg The request entity (DiscordRequestEntity).
     * @param array $heroList The list of heroes.
     * @param array $quickReply (Not used in Discord, but kept for compatibility).
     * @param string $actionPrefix The prefix for the command.
     * @param string $footerText The helper text.
     */
    public function replyHeroListFlexMsg(object $msg, array $heroList, array $quickReply, string $actionPrefix = '選角', string $footerText = '請點擊上方英雄即可選擇'): void
    {
        $originalMessage = $msg->getOriginalMessage();

        // 使用注入進來的 Discord 實例
        $embed = new Embed($this->discord);
        $embed->setTitle("📜 英雄列表");
        $embed->setDescription("請從下方的選單選擇一位英雄。");
        $embed->setColor(0x00B900); // 迎新綠

        // 為這個特定的互動產生一個獨一無二的 ID
        $customId = 'hero_select_' . uniqid();

        // 使用正確的 Builder 來建立下拉選單
        $select = new SelectMenu($customId);
        $select->setPlaceholder($footerText);

        // Discord's select menu has a limit of 25 options.
        $options = array_slice($heroList, 0, 25);

        foreach ($options as $heroString)
        {
            list($id, $name) = explode('. ', $heroString, 2);
            $select->addOption(new Option('. ' . $name, "{$actionPrefix} {$id}"));
        }

        // 將處理此互動所需的資料暫存起來
        DiscordBotRun::$interactionContexts[$customId] = [
            'original_message' => $originalMessage,
            'action_prefix'    => $actionPrefix,
            'created_at'       => time(), // 供未來可能需要的超時清理機制使用
        ];

        $builder = MessageBuilder::new()
            ->addEmbed($embed)
            ->addComponent($select);
        $this->addQuickReplies($builder, $quickReply);

        $this->reply($originalMessage, $builder);
    }

    /**
     * 發送單行系統通知 (Toast)
     */
    public function replyToastFlexMsg(object $msg, $text, array $quickReply, string $themeColor, bool $isQuote = false, string $altText = '系統通知'): void
    {
        if (is_array($text))
        {
            $text = implode("\n", $text);
        }

        // 將 '#E53935' 轉換為 Discord Embed 需要的整數格式 0xE53935
        $colorInt = hexdec(ltrim($themeColor, '#'));

        $embed = new Embed($this->discord);
        $embed->setDescription($text);
        $embed->setColor($colorInt);

        $builder = MessageBuilder::new()->addEmbed($embed);

        // 如果是錯字捕捉，使用 Discord 的回覆 (Reply) 功能來標記原始訊息
        if ($isQuote)
        {
            $builder->setReplyTo($msg->getOriginalMessage());
        }

        $this->addQuickReplies($builder, $quickReply);
        $this->reply($msg->getOriginalMessage(), $builder);
    }

    /**
     * 發送指令說明選單 (?)
     */
    public function replyFlexMsg(object $msg, array $issue): void
    {
        $originalMessage = $msg->getOriginalMessage();

        foreach ($issue as $category => $commands)
        {
            $title      = ($category === '?') ? '📜 基本指令' : '⚔️ 打王指令';
            $themeColor = ($category === '?') ? 0x009688 : 0xFF9800; // Teal & Orange

            // 每個分類都建立一個獨立的訊息，包含 Embed 和按鈕
            $builder = MessageBuilder::new();

            $embed = new Embed($this->discord);
            $embed->setTitle($title);
            $embed->setColor($themeColor);
            $embed->setDescription('請點擊下方按鈕進行操作 👇');

            $builder->addEmbed($embed);

            // 將指令轉換為按鈕，每 5 個一排
            $commandChunks = array_chunk($commands, 5, true);

            foreach ($commandChunks as $chunk)
            {
                $actionRow = new \Discord\Builders\Components\ActionRow();
                foreach ($chunk as $label => $text)
                {
                    // 按鈕的 custom_id 就是要執行的指令
                    $button = new Button(Button::STYLE_SECONDARY, $text);
                    $button->setLabel($label);
                    $actionRow->addComponent($button);
                }
                $builder->addComponent($actionRow);
            }

            $this->reply($originalMessage, $builder);
        }
    }

    /**
     * 發送歡迎訊息
     */
    public function replyWelcomeMsg(object $msg, array $heroList, array $quickReply): void
    {
        $embed = new Embed($this->discord);
        $embed->setTitle("🎉 歡迎加入復仇者聯盟！");
        $embed->setDescription("請依照以下步驟完成英雄選擇：\n\n**1.** 點開下方的選單。\n**2.** 找到並點擊您喜愛的英雄即可完成選角！");
        $embed->setColor(0x00B900);

        $builder = MessageBuilder::new()->addEmbed($embed);
        $this->reply($msg->getOriginalMessage(), $builder);

        // 緊接著發送英雄下拉選單
        $this->replyHeroListFlexMsg($msg, $heroList, $quickReply, '選角', '請點擊此處選擇英雄...');
    }

    /**
     * 發送圖片訊息 (用於「抽」)
     */
    public function replyImgMsg(object $msg, string $url, array $quickReply): void
    {
        $photoPath = env('APP_PHOTO_PATH');
        // 組裝完整的圖片網址
        $fullUrl = rtrim($photoPath, '/') . '/' . ltrim($url, '/');

        $embed = new Embed($this->discord);
        $embed->setImage($fullUrl);
        $embed->setColor(0x00B900);

        $builder = MessageBuilder::new()->addEmbed($embed);
        $this->addQuickReplies($builder, $quickReply);
        $this->reply($msg->getOriginalMessage(), $builder);
    }

    /**
     * 取得圖片內容 (Discord 直接透過 URL 下載)
     */
    public function getImageContent(string $url)
    {
        // Discord 的附件可以直接透過 URL 下載內容
        return file_get_contents($url);
    }

    /**
     * 發送戰鬥資訊面板
     */
    public function replyInfoFlexMsg(object $msg, array $infoData, array $quickReply): void
    {
        $embed = new Embed($this->discord);
        $embed->setTitle("⚔️ 戰鬥狀態面板");
        $embed->setColor(0x009688); // Teal 色

        $heroData = $infoData['hero'];
        $bossData = $infoData['boss'];

        $heroHealthBar = $this->buildProgressBar($heroData['health_current'], $heroData['health_max'], '🟩', '⬛');
        $heroRageBar   = $this->buildProgressBar($heroData['rage_current'], 100, '🟨', '⬛');

        $bossHealthBar = $this->buildProgressBar($bossData['health_current'], $bossData['health_max'], '🟥', '⬛');
        $bossRageBar   = $this->buildProgressBar($bossData['rage_current'], 100, '🟨', '⬛');

        $embed->addFieldValues(
            "🦸‍♂️ 英雄: {$heroData['name']} (Lv. {$heroData['level']})",
            "**HP:** {$heroHealthBar} `{$heroData['health_current']} / {$heroData['health_max']}`\n" .
            "**SP:** {$heroRageBar} `{$heroData['rage_current']} / 100`",
            false
        );

        $embed->addFieldValues(
            "👿 Boss: {$bossData['name']} (Lv. {$bossData['level']})",
            "**HP:** {$bossHealthBar} `{$bossData['health_current']} / {$bossData['health_max']}`\n" .
            "**SP:** {$bossRageBar} `{$bossData['rage_current']} / 100`",
            false
        );

        $builder = MessageBuilder::new()->addEmbed($embed);
        $this->addQuickReplies($builder, $quickReply);
        $this->reply($msg->getOriginalMessage(), $builder);
    }

    /**
     * 發送戰鬥紀錄
     */
    public function replyBattleLogFlexMsg(object $msg, array $logs, array $quickReply, ?array $infoData = null): void
    {
        $heroName = $infoData['hero']['name'] ?? null;
        $bossName = $infoData['boss']['name'] ?? null;

        $desc = "";
        foreach ($logs as $log)
        {
            if ($heroName) $log = str_replace($heroName, "**{$heroName}**", $log);
            if ($bossName) $log = str_replace($bossName, "**{$bossName}**", $log);
            $desc .= "🔹 {$log}\n\n";
        }

        $embed = new Embed($this->discord);
        $embed->setTitle("⚔️ 戰鬥紀錄");
        $embed->setDescription(trim($desc));
        $embed->setColor(0xE53935); // 戰鬥紅

        $builder = MessageBuilder::new()->addEmbed($embed);

        // 如果沒有附帶資訊面板，就把按鈕放在戰鬥紀錄下方
        if (!$infoData)
        {
            $this->addQuickReplies($builder, $quickReply);
        }

        $this->reply($msg->getOriginalMessage(), $builder);

        // 如果有附帶資訊面板的資料，就緊接著發送資訊面板
        if ($infoData)
        {
            $this->replyInfoFlexMsg($msg, $infoData, $quickReply);
        }
    }

    /**
     * 輔助方法：將 QuickReply 陣列轉換為 Discord 按鈕
     */
    private function addQuickReplies(MessageBuilder $builder, array $quickReply): void
    {
        if (empty($quickReply)) return;

        $labelMap = [
            '?'    => '指令說明',
            '打王' => '召喚 Boss',
            '忘記' => '忘記圖片',
            '秀角' => '英雄列表',
            '加圖' => '新增圖片',
            '抽'   => '抽張圖片',
            '攻擊' => '攻擊',
            '治療' => '治療',
            '防禦' => '防禦',
            '大招' => '大招',
        ];

        // Discord 限制一排最多 5 個按鈕，所以我們將按鈕分組
        $chunks = array_chunk($quickReply, 5, true);

        foreach ($chunks as $chunk)
        {
            $actionRow = new ActionRow();
            foreach ($chunk as $command => $emoji)
            {
                $label  = $emoji . ' ' . ($labelMap[$command] ?? $command);
                $button = new Button(Button::STYLE_SECONDARY, $command); // custom_id 設為指令名稱
                $button->setLabel($label);
                $actionRow->addComponent($button);
            }
            $builder->addComponent($actionRow);
        }
    }

    // 輔助方法：產生 Emoji 文字進度條
    private function buildProgressBar(int $current, int $max, string $fillChar, string $emptyChar): string
    {
        $percentage   = $max > 0 ? $current / $max : 0;
        $percentage   = max(0, min(1, $percentage));
        $filledLength = (int)round($percentage * 10);
        $emptyLength  = 10 - $filledLength;
        return str_repeat($fillChar, $filledLength) . str_repeat($emptyChar, $emptyLength);
    }
}