<?php

namespace Tests\Feature;

use App\Jobs\ProcessBotWebhook;
use App\Models\HeroListModel;
use App\Models\UserListModel;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpClientRequest;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class LineWebhookTest extends TestCase
{
    use RefreshDatabase;

    private string $channelSecret = 'test-channel-secret';

    private string $destination = 'U_test_destination';

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'services.line.channel_secret' => $this->channelSecret,
            'services.line.destination' => $this->destination,
            'services.line.channel_access_token' => 'test-access-token',
            'services.line.address' => 'https://api.line.me/v2/bot/message',
            'services.line.content_address' => 'https://api-data.line.me/v2/bot/message/',
            'services.line.photo_path' => 'UploadPhoto',
        ]);
    }

    private function signPayload(string $rawBody): string
    {
        return base64_encode(hash_hmac('sha256', $rawBody, $this->channelSecret, true));
    }

    private function sampleLineWebhookPayload(string $text = '?'): array
    {
        return [
            'destination' => $this->destination,
            'events' => [
                [
                    'type' => 'message',
                    'message' => [
                        'type' => 'text',
                        'id' => '100001',
                        'text' => $text,
                        'quoteToken' => 'quote-token-001',
                    ],
                    'webhookEventId' => '01TESTWEBHOOK0001',
                    'deliveryContext' => ['isRedelivery' => false],
                    'timestamp' => 1700000000000,
                    'source' => [
                        'type' => 'user',
                        'userId' => 'U_line_user_001',
                    ],
                    'replyToken' => 'reply-token-xyz-123',
                    'mode' => 'active',
                ],
            ],
        ];
    }

    public function test_line_webhook_rejects_missing_or_invalid_signature(): void
    {
        Queue::fake();

        $rawBody = json_encode($this->sampleLineWebhookPayload());

        // 缺少簽章
        $this->call('POST', '/api/line', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
        ], $rawBody)->assertStatus(403);

        // 錯誤簽章
        $this->call('POST', '/api/line', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_LINE_SIGNATURE' => 'invalid-signature',
        ], $rawBody)->assertStatus(403);

        Queue::assertNothingPushed();
    }

    public function test_line_webhook_verifies_signature_and_dispatches_job_to_queue(): void
    {
        Queue::fake();

        $payload = $this->sampleLineWebhookPayload('?');
        $rawBody = json_encode($payload);
        $signature = $this->signPayload($rawBody);

        $response = $this->call('POST', '/api/line', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_LINE_SIGNATURE' => $signature,
        ], $rawBody);

        $response->assertStatus(200);

        Queue::assertPushed(ProcessBotWebhook::class, 1);
    }

    public function test_line_webhook_with_empty_events_returns_ok_without_dispatching(): void
    {
        Queue::fake();

        $rawBody = json_encode([
            'destination' => $this->destination,
            'events' => [],
        ]);

        $this->call('POST', '/api/line', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_LINE_SIGNATURE' => $this->signPayload($rawBody),
        ], $rawBody)->assertStatus(200);

        Queue::assertNothingPushed();
    }

    public function test_line_webhook_ignores_mismatched_destination(): void
    {
        Queue::fake();

        $payload = $this->sampleLineWebhookPayload('?');
        $payload['destination'] = 'U_other_bot';
        $rawBody = json_encode($payload);

        $this->call('POST', '/api/line', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_LINE_SIGNATURE' => $this->signPayload($rawBody),
        ], $rawBody)->assertStatus(200);

        Queue::assertNothingPushed();
    }

    public function test_process_line_webhook_job_calls_mocked_line_reply_api(): void
    {
        Http::preventStrayRequests();
        Http::fake([
            'https://api.line.me/v2/bot/message/reply' => Http::response(['sentMessages' => []], 200),
            'https://api.line.me/v2/bot/profile/*' => Http::response(['displayName' => '測試玩家'], 200),
        ]);

        HeroListModel::create(['name' => '美國隊長']);
        UserListModel::create([
            'userId' => 'U_line_user_001',
            'name' => '測試玩家',
            'name_updated_at' => now(),
            'status' => 'CHOICE',
            'platform' => 'line',
        ]);

        $payload = $this->sampleLineWebhookPayload('?');
        $rawBody = json_encode($payload);

        $this->call('POST', '/api/line', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_LINE_SIGNATURE' => $this->signPayload($rawBody),
        ], $rawBody)->assertStatus(200);

        Http::assertSent(function (HttpClientRequest $request): bool {
            $body = $request->data();

            return $request->url() === 'https://api.line.me/v2/bot/message/reply'
                && $request->method() === 'POST'
                && ($body['replyToken'] ?? null) === 'reply-token-xyz-123'
                && ($body['messages'][0]['type'] ?? null) === 'flex'
                && ($body['messages'][0]['altText'] ?? null) === '指令說明';
        });
    }
}
