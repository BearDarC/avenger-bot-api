<?php

namespace App\Ai\DTO;

use ArrayAccess;
use JsonSerializable;

/**
 * AI 群組閒聊回應資料傳輸物件 (DTO)
 * 支援物件屬性與陣列存取，兼具型別安全與向下相容性
 */
class GroupChatResponse implements ArrayAccess, JsonSerializable
{
    public function __construct(
        public readonly bool $isInteresting,
        public readonly string $reply,
        public readonly int $replyToIndex
    ) {}

    /**
     * 從 API 回傳的 Raw 陣列快速實例化
     */
    public static function fromArray(array $data): self
    {
        return new self(
            isInteresting: (bool) ($data['is_interesting'] ?? false),
            reply: isset($data['reply']) ? trim($data['reply']) : '',
            replyToIndex: isset($data['reply_to_index']) ? (int) $data['reply_to_index'] : -1
        );
    }

    /**
     * 轉為原生陣列格式
     */
    public function toArray(): array
    {
        return [
            'is_interesting' => $this->isInteresting,
            'reply' => $this->reply,
            'reply_to_index' => $this->replyToIndex,
        ];
    }

    public function jsonSerialize(): array
    {
        return $this->toArray();
    }

    // --- ArrayAccess 實作（向下相容舊版 $result['reply'] 取值方式） ---

    public function offsetExists(mixed $offset): bool
    {
        return in_array($offset, ['is_interesting', 'reply', 'reply_to_index']);
    }

    public function offsetGet(mixed $offset): mixed
    {
        return match ($offset) {
            'is_interesting' => $this->isInteresting,
            'reply' => $this->reply,
            'reply_to_index' => $this->replyToIndex,
            default => null,
        };
    }

    public function offsetSet(mixed $offset, mixed $value): void
    {
        // 唯讀物件不支援寫入
    }

    public function offsetUnset(mixed $offset): void
    {
        // 唯讀物件不支援刪除
    }
}
