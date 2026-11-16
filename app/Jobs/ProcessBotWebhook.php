<?php

namespace App\Jobs;

use App\Http\Entity\Avenger\BotRequestInterface;
use App\Http\Entity\Avenger\LineEventsRequestEntity;
use App\Http\Entity\Avenger\TelegramRequestEntity;
use App\Http\Service\Avenger\TelegramMessageService;
use App\Http\Service\Avenger\WelcomeService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

class ProcessBotWebhook implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    protected string $platform;
    protected array $payload;

    public function __construct(string $platform, array $payload)
    {
        $this->platform = $platform;
        $this->payload = $payload;
    }

    public function handle(): void
    {
        try {
            $entity = $this->resolveRequestEntity();
            if (!$entity) {
                return;
            }

            if ($entity instanceof TelegramRequestEntity) {
                if ($entity->getCallbackQueryId()) {
                    $cmd = $entity->getMessage()['text'] ?? '';
                    $toast = in_array($cmd, ['攻擊', '治療', '防禦', '大招', '打王'], true)
                        ? "⚔️ 已執行：{$cmd}"
                        : null;
                    (new TelegramMessageService())->answerCallbackQuery($entity->getCallbackQueryId(), $toast);
                } elseif ($entity->getMessageId()) {
                    Cache::put("tg:latest_msg:{$entity->getChatId()}", $entity->getMessageId(), now()->addHours(6));
                }
            }

            (new WelcomeService($this->platform))->welcome($entity);
        } catch (\Throwable $e) {
            $logChannel = in_array($this->platform, ['line', 'telegram'], true) ? $this->platform : 'single';
            Log::channel($logChannel)->error("Bot Webhook Job 處理失敗 ({$this->platform}): " . $e->getMessage(), [
                'payload' => $this->payload,
                'exception' => $e,
            ]);
        }
    }

    private function resolveRequestEntity(): ?BotRequestInterface
    {
        return match ($this->platform) {
            'telegram' => TelegramRequestEntity::fromUpdate($this->payload),
            'line' => LineEventsRequestEntity::fromArray($this->payload),
            default => null,
        };
    }
}
