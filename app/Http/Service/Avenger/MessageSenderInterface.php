<?php

namespace App\Http\Service\Avenger;

use App\Http\Entity\Avenger\BotRequestInterface;

interface MessageSenderInterface
{
    public function getProfile(string $id, ?string $sourceId = null): ?string;

    public function getImageContent(string $id);

    public function replyTextMsg(BotRequestInterface $msg, $text, array $quickReply, bool|string $isQuote): void;

    public function replyImgMsg(BotRequestInterface $msg, string $url, array $quickReply): void;

    public function replyWelcomeMsg(BotRequestInterface $msg, array $heroList, array $quickReply): void;

    public function replyHeroListFlexMsg(
        BotRequestInterface $msg,
        array $heroList,
        array $quickReply,
        string $actionPrefix = '選角',
        string $footerText = '請點擊上方英雄即可選擇'
    ): void;

    public function replyFlexMsg(BotRequestInterface $msg, array $issue): void;

    public function replyInfoFlexMsg(BotRequestInterface $msg, array $infoData, array $quickReply): void;

    public function replyBattleLogFlexMsg(
        BotRequestInterface $msg,
        array $logs,
        array $quickReply,
        ?array $infoData = null
    ): void;

    public function replyToastFlexMsg(
        BotRequestInterface $msg,
        $text,
        array $quickReply,
        string $themeColor,
        bool $isQuote = false,
        string $altText = '系統通知',
        ?string $quoteText = null
    ): void;

    public function replyButtonsTemplateMsg(
        BotRequestInterface $msg,
        string $altText,
        ?string $title,
        string $text,
        array $actions = [],
        bool $isQuote = false,
        ?string $thumbnailImageUrl = null
    ): void;

    public function replyTypoLeaderboardFlexMsg(BotRequestInterface $msg, $leaders, string $timeLabel = '本週'): void;

    public function replyPersonalTypoFlexMsg(BotRequestInterface $msg, $userName, $typos, string $timeLabel = '本週'): void;

    public function replyTopTyposFlexMsg(BotRequestInterface $msg, $typos, string $timeLabel = '本週'): void;
}
