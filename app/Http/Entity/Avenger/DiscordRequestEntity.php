<?php

namespace App\Http\Entity\Avenger;

use Discord\Parts\Channel\Message;

class DiscordRequestEntity
{
    private string $type;
    private array $message;
    private array $source;
    private Message $originalMessage;

    public function getType(): string
    {
        return $this->type;
    }

    public function setType(string $type): void
    {
        $this->type = $type;
    }

    public function getMessage(): array
    {
        return $this->message;
    }

    public function setMessage(array $message): void
    {
        $this->message = $message;
    }

    public function getSource(): array
    {
        return $this->source;
    }

    public function setSource(array $source): void
    {
        $this->source = $source;
    }

    public function getOriginalMessage(): Message
    {
        return $this->originalMessage;
    }

    // 為了防止 CommandService 某些地方可能呼叫 getReplyToken() 導致缺少方法報錯
    public function getReplyToken(): string
    {
        return 'discord_dummy_token';
    }

    public static function fromMessage(Message $message): self
    {
        $entity = new self();

        // 偽裝成與 LINE 相同的事件類型，讓 CommandService 能順利放行
        $entity->type = 'message';

        // 補上 'type' => 'text' 以及模擬訊息 ID
        $entity->message = [
            'type' => 'text',
            'text' => $message->content,
            'id'   => $message->id,
        ];

        // 如果有圖片附件，將 id 替換為圖片的 URL，方便 DiscordMessageService 下載
        if ($message->attachments->count() > 0)
        {
            $entity->message['type'] = 'image';
            $entity->message['id']   = $message->attachments->first()->url;
        }

        $entity->source          = ['type' => 'user', 'userId' => $message->author->id];
        $entity->originalMessage = $message;

        return $entity;
    }
}