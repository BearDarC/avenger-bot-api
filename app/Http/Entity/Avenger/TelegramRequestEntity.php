<?php

namespace App\Http\Entity\Avenger;

class TelegramRequestEntity implements BotRequestInterface
{
    private string $type;
    private array $message;
    private array $source;
    private string $chatId;
    private ?int $messageId = null;
    private ?string $callbackQueryId = null;
    private ?string $displayName = null;
    private ?string $chatName = null;
    private bool $isCallback = false;

    public function getType(): string
    {
        return $this->type;
    }

    public function getMessage(): array
    {
        return $this->message;
    }

    public function getSource(): array
    {
        return $this->source;
    }

    public function getChatId(): string
    {
        return $this->chatId;
    }

    public function getMessageId(): ?int
    {
        return $this->messageId;
    }

    public function getCallbackQueryId(): ?string
    {
        return $this->callbackQueryId;
    }

    public function getDisplayName(): ?string
    {
        return $this->displayName;
    }

    public function getChatName(): ?string
    {
        return $this->chatName;
    }

    public function isCallback(): bool
    {
        return $this->isCallback;
    }

    // 與 LINE Entity 介面相容，避免外部呼叫 getReplyToken() 時報錯
    public function getReplyToken(): string
    {
        return 'telegram_dummy_token';
    }

    /**
     * 將 Telegram Webhook Update 轉換為統一的 RequestEntity
     */
    public static function fromUpdate(array $update): ?self
    {
        if (isset($update['callback_query'])) {
            return self::fromCallbackQuery($update['callback_query']);
        }

        if (isset($update['message'])) {
            return self::fromMessage($update['message']);
        }

        if (isset($update['my_chat_member'])) {
            return self::fromMyChatMember($update['my_chat_member']);
        }

        return null;
    }

    private static function fromMessage(array $message): ?self
    {
        $from = $message['from'] ?? null;
        $chat = $message['chat'] ?? null;
        if (!$from || !$chat || !empty($from['is_bot'])) {
            return null;
        }

        $entity = new self();
        $entity->chatId = (string) $chat['id'];
        $entity->messageId = isset($message['message_id']) ? (int) $message['message_id'] : null;
        $entity->displayName = self::buildDisplayName($from);
        $entity->chatName = $chat['title'] ?? $entity->displayName;
        $entity->source = self::buildSource($chat, $from);

        if (!empty($message['new_chat_members'])) {
            $botId = self::getBotId();
            foreach ($message['new_chat_members'] as $member) {
                if ($botId && (int) ($member['id'] ?? 0) === $botId) {
                    $entity->type = 'join';
                    $entity->message = [];

                    return $entity;
                }
            }
        }

        if (!empty($message['left_chat_member'])) {
            $botId = self::getBotId();
            if ($botId && (int) ($message['left_chat_member']['id'] ?? 0) === $botId) {
                $entity->type = 'leave';
                $entity->message = [];

                return $entity;
            }
        }

        if (!empty($message['photo'])) {
            // 若附圖同時帶有文字說明（caption），優先以文字訊息解析，讓「傳圖＋指令」能正常觸發
            $caption = trim((string) ($message['caption'] ?? ''));
            if ($caption !== '') {
                $caption = preg_replace('/^(\/\w+)@\w+/', '$1', $caption);

                $entity->type = 'message';
                $entity->message = [
                    'type' => 'text',
                    'text' => $caption,
                    'id' => (string) ($message['message_id'] ?? ''),
                    'quoteToken' => isset($message['message_id']) ? (string) $message['message_id'] : null,
                ];

                return $entity;
            }

            // Telegram 圖片陣列依解析度由小到大排列，取最後一張最高畫質的 file_id
            $largestPhoto = end($message['photo']);
            $entity->type = 'message';
            $entity->message = [
                'type' => 'image',
                'id' => $largestPhoto['file_id'],
            ];

            return $entity;
        }

        if (isset($message['text'])) {
            $text = trim($message['text']);

            // 群組內點擊 /start@BotName 或私聊輸入 /start 時，觸發歡迎選角流程
            if (preg_match('/^\/start(?:@\w+)?$/i', $text)) {
                $entity->type = 'follow';
                $entity->message = [];

                return $entity;
            }

            // 去除群組指令後方的 @BotUsername（例如 /help@AvengerRPGBot -> /help）
            $text = preg_replace('/^(\/\w+)@\w+/', '$1', $text);

            $entity->type = 'message';
            $entity->message = [
                'type' => 'text',
                'text' => $text,
                'id' => (string) ($message['message_id'] ?? ''),
                'quoteToken' => isset($message['message_id']) ? (string) $message['message_id'] : null,
            ];

            return $entity;
        }

        return null;
    }

    private static function fromCallbackQuery(array $callbackQuery): ?self
    {
        $from = $callbackQuery['from'] ?? null;
        $message = $callbackQuery['message'] ?? null;
        $data = $callbackQuery['data'] ?? null;

        if (!$from || !$message || $data === null || !empty($from['is_bot'])) {
            return null;
        }

        $chat = $message['chat'];

        $entity = new self();
        $entity->type = 'message';
        $entity->chatId = (string) $chat['id'];
        $entity->messageId = isset($message['message_id']) ? (int) $message['message_id'] : null;
        $entity->callbackQueryId = (string) $callbackQuery['id'];
        $entity->isCallback = true;
        $entity->displayName = self::buildDisplayName($from);
        $entity->chatName = $chat['title'] ?? $entity->displayName;
        $entity->source = self::buildSource($chat, $from);
        $entity->message = [
            'type' => 'text',
            'text' => $data,
            'id' => (string) ($message['message_id'] ?? ''),
        ];

        return $entity;
    }

    private static function fromMyChatMember(array $memberUpdate): ?self
    {
        $chat = $memberUpdate['chat'] ?? null;
        $from = $memberUpdate['from'] ?? null;
        $oldStatus = $memberUpdate['old_chat_member']['status'] ?? null;
        $newStatus = $memberUpdate['new_chat_member']['status'] ?? null;

        if (!$chat || !$from || !$newStatus) {
            return null;
        }

        $chatType = $chat['type'] ?? 'private';
        $eventType = null;

        if ($chatType === 'private') {
            if ($newStatus === 'kicked') {
                $eventType = 'unfollow';
            } elseif ($newStatus === 'member' && $oldStatus === 'kicked') {
                $eventType = 'follow';
            }
        }

        if (!$eventType) {
            return null;
        }

        $entity = new self();
        $entity->type = $eventType;
        $entity->chatId = (string) $chat['id'];
        $entity->displayName = self::buildDisplayName($from);
        $entity->source = self::buildSource($chat, $from);
        $entity->message = [];

        return $entity;
    }

    private static function getBotId(): ?int
    {
        $token = (string) config('services.telegram.bot_token');
        $botId = explode(':', $token)[0] ?? '';

        return is_numeric($botId) ? (int) $botId : null;
    }

    private static function buildSource(array $chat, array $from): array
    {
        $chatType = $chat['type'] ?? 'private';
        $userId = (string) $from['id'];

        if (in_array($chatType, ['group', 'supergroup'], true)) {
            return [
                'type' => 'group',
                'groupId' => (string) $chat['id'],
                'userId' => $userId,
            ];
        }

        return [
            'type' => 'user',
            'userId' => $userId,
        ];
    }

    private static function buildDisplayName(array $from): string
    {
        $fullName = trim(($from['first_name'] ?? '') . ' ' . ($from['last_name'] ?? ''));

        return $fullName !== '' ? $fullName : ($from['username'] ?? 'Telegram User');
    }
}
