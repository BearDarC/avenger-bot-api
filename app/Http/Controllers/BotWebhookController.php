<?php

namespace App\Http\Controllers;

use App\Jobs\ProcessBotWebhook;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller as BaseController;
use Illuminate\Support\Facades\Log;

class BotWebhookController extends BaseController
{
    public function line(Request $request): JsonResponse
    {
        return $this->handle($request, 'line');
    }

    public function telegram(Request $request): JsonResponse
    {
        return $this->handle($request, 'telegram');
    }

    public function handle(Request $request, string $platform): JsonResponse
    {
        $payload = $request->all();

        if ($platform === 'telegram') {
            $expectedSecret = config('services.telegram.webhook_secret');
            if (!empty($expectedSecret)) {
                $headerSecret = $request->header('X-Telegram-Bot-Api-Secret-Token');
                if (!hash_equals((string) $expectedSecret, (string) $headerSecret)) {
                    Log::channel('telegram')->warning('Telegram Webhook Secret 驗證失敗', ['ip' => $request->ip()]);

                    return response()->json(['message' => 'Forbidden'], 403);
                }
            }

            Log::channel('telegram')->info('Telegram Webhook: ' . json_encode($payload, JSON_UNESCAPED_UNICODE));

            if (!empty($payload)) {
                ProcessBotWebhook::dispatch('telegram', $payload);
            }

            return response()->json('OK', 200);
        }

        if ($platform === 'line') {
            Log::channel('line')->info(json_encode($payload, JSON_UNESCAPED_UNICODE));

            $expectedDestination = config('services.line.destination');
            if ((empty($expectedDestination) || ($payload['destination'] ?? null) === $expectedDestination) && !empty($payload['events'])) {
                ProcessBotWebhook::dispatch('line', $payload['events'][0]);
            }

            return response()->json('OK', 200);
        }

        return response()->json(['message' => 'Unsupported platform'], 400);
    }

    public function info(): void
    {
        phpinfo();
    }
}
