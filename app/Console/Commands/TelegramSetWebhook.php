<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\Http;

class TelegramSetWebhook extends Command
{
    protected $signature = 'telegram:set-webhook {url? : 完整的 Webhook HTTPS 網址 (預設為 APP_URL/api/telegram)}';

    protected $description = '註冊 Telegram Bot 的 Webhook 網址與 Secret Token';

    public function handle(): int
    {
        $token = config('services.telegram.bot_token');
        if (empty($token)) {
            $this->error('請先在 .env 設定 TELEGRAM_BOT_TOKEN');

            return self::FAILURE;
        }

        $url = $this->argument('url')
            ?: rtrim((string) config('app.url'), '/') . '/api/telegram';

        if (!str_starts_with($url, 'https://')) {
            $this->error("Telegram 強制要求 HTTPS 網址，目前的網址為：{$url}");

            return self::FAILURE;
        }

        $payload = [
            'url' => $url,
            'allowed_updates' => ['message', 'callback_query', 'my_chat_member'],
        ];

        $secret = config('services.telegram.webhook_secret');
        if (!empty($secret)) {
            $payload['secret_token'] = $secret;
        } else {
            $this->warn('未設定 TELEGRAM_WEBHOOK_SECRET，建議補上以驗證請求來源。');
        }

        $sslVerify = config('services.telegram.ssl_verify');
        $verify = $sslVerify !== null ? filter_var($sslVerify, FILTER_VALIDATE_BOOLEAN) : !app()->environment('local');

        $response = Http::withOptions(['verify' => $verify])
            ->timeout(15)
            ->post("https://api.telegram.org/bot{$token}/setWebhook", $payload);

        if ($response->successful() && $response->json('ok')) {
            $this->info("Telegram Webhook 註冊成功：{$url}");

            return self::SUCCESS;
        }

        $this->error('註冊失敗：' . $response->body());

        return self::FAILURE;
    }
}
