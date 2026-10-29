<?php

namespace App\Ai\Agents;

use App\Ai\DTO\GroupChatResponse;
use GuzzleHttp\Client;
use Illuminate\Support\Facades\Log;

/**
 * 群組閒聊 AI Agent
 *
 * 遵循 Laravel Agent 設計模式，封裝角色人設 (instructions)、輸出結構 (schema) 與生成邏輯。
 */
class GroupChatAgent
{
    protected Client $client;

    protected ?string $apiKey;

    protected string $model;

    protected ?string $heroName;

    protected ?string $customPrompt;

    public function __construct(?string $heroName = null, ?string $customPrompt = null)
    {
        $this->client = new Client;
        $this->apiKey = config('services.gemini.api_key');
        $this->model = config('services.gemini.model', 'gemini-3.5-flash');
        $this->heroName = $heroName;
        $this->customPrompt = $customPrompt;
    }

    /**
     * 靜態工廠方法，提供流暢的鏈式調用語法
     */
    public static function make(?string $heroName = null, ?string $customPrompt = null): self
    {
        return new self($heroName, $customPrompt);
    }

    /**
     * 設定扮演的英雄名稱
     */
    public function forHero(string $heroName): self
    {
        $this->heroName = $heroName;
        return $this;
    }

    /**
     * 設定自訂 System Prompt
     */
    public function withCustomPrompt(?string $customPrompt): self
    {
        $this->customPrompt = $customPrompt;
        return $this;
    }

    /**
     * 定義 Agent 的系統指導原則 (System Instructions)
     */
    public function instructions(): string
    {
        $coreRules = [
            "1. 請評估最近的對話內容是否有值得回覆的話題點、吐槽點或爆點。若是無意義的打招呼、純表情符號、極度瑣碎無趣的內容，請將 is_interesting 設為 false，並將 reply 與 reply_to_index 設為 -1。",
            "2. 若有值得回覆的爆點，請將 is_interesting 設為 true，並在 reply 填入回覆內容。回覆必須非常簡短，嚴格限制在 30 個繁體中文字以內，越精煉越好。",
            "3. 回覆時可以使用繁體中文與台語（台語可用漢字或常見諧音），若回覆中包含英文，請使用簡單常見的英文單字即可。"
        ];

        if (!empty($this->customPrompt)) {
            $instruction = $this->customPrompt . "\n\n"
                . "請閱讀以下最近的對話紀錄（JSON 陣列格式），並根據上述指示，突然插入對話回覆一句話。\n";
            $coreRules[] = "4. 必須判定你這句回覆最想針對對話紀錄中的哪一則訊息進行回覆/吐槽。請在 reply_to_index 欄位填寫該訊息的 id 欄位值（必須為整數，例如 0, 1, 2...）。如果是對大家說的、沒有特定針對哪一則訊息，則 reply_to_index 填寫 -1。";
        } else {
            $instruction = "你是一個聊天機器人。現在，你正身處一個群組聊天中。你所扮演的角色是【{$this->heroName}】。\n"
                . "請閱讀以下最近的對話紀錄（JSON 陣列格式），並以該英雄角色的性格與說話語氣，突然插入對話回覆一句話。\n";
            $coreRules[] = "4. 若有回覆，要自然、幽默、毒舌或溫暖，符合角色設定並能回應或挑戰聊天內容的重點。";
            $coreRules[] = "5. 必須判定你這句回覆最想針對對話紀錄中的哪一則訊息進行回覆/吐槽。請在 reply_to_index 欄位填寫該訊息的 id 欄位值（必須為整數，例如 0, 1, 2...）。如果是對大家說的、沒有特定針對哪一則訊息，則 reply_to_index 填寫 -1。";
        }

        return $instruction . "【核心原則】：\n" . implode("\n", $coreRules);
    }

    /**
     * 定義回傳結構綱要 (Structured Output Schema)
     */
    public function schema(): array
    {
        return [
            'type' => 'OBJECT',
            'properties' => [
                'is_interesting' => [
                    'type' => 'BOOLEAN',
                    'description' => '此對話是否有話題點、吐槽點或爆點值得你插話回覆。如果是，設為 true；如果無聊或無爆點，設為 false。',
                ],
                'reply' => [
                    'type' => 'STRING',
                    'description' => '最終的聊天回覆內容，必須限制在 30 個中文字以內。若 is_interesting 為 false 則填空字串。',
                ],
                'reply_to_index' => [
                    'type' => 'INTEGER',
                    'description' => '此回覆所針對/想要回應的對話紀錄中的訊息 id 欄位值 (例如 0, 1, 2...)。型態為整數。若無特定針對對象，填 -1。',
                ],
            ],
            'required' => ['is_interesting', 'reply', 'reply_to_index'],
        ];
    }

    /**
     * 執行 Agent 進行對話評估與生成
     *
     * @param array $history 最近對話紀錄
     * @return GroupChatResponse|null
     */
    public function ask(array $history): ?GroupChatResponse
    {
        if (empty($this->apiKey)) {
            Log::warning('[GroupChatAgent] Gemini API key 未設定在 services.php 中。');
            return null;
        }

        if (empty($this->heroName) && empty($this->customPrompt)) {
            Log::warning('[GroupChatAgent] 未指定英雄名稱或自訂人設提示詞。');
            return null;
        }

        try {
            $url = "https://generativelanguage.googleapis.com/v1beta/models/{$this->model}:generateContent?key=" . $this->apiKey;
            $historyString = json_encode($history, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);

            $response = $this->client->post($url, [
                'headers' => [
                    'Content-Type' => 'application/json',
                ],
                'json' => [
                    'contents' => [
                        [
                            'parts' => [
                                ['text' => "以下是最近的對話紀錄：\n" . $historyString],
                            ],
                        ],
                    ],
                    'systemInstruction' => [
                        'parts' => [
                            ['text' => $this->instructions()],
                        ],
                    ],
                    'generationConfig' => [
                        'responseMimeType' => 'application/json',
                        'responseSchema' => $this->schema(),
                    ],
                ],
            ]);

            if ($response->getStatusCode() === 200) {
                $body = $response->getBody()->getContents();
                Log::info('[GroupChatAgent] API 回應：' . $body);

                $contents = json_decode($body, true);
                $jsonText = $contents['candidates'][0]['content']['parts'][0]['text'] ?? null;

                if (!empty($jsonText)) {
                    $jsonText = trim($jsonText);
                    if (str_starts_with($jsonText, '```json')) {
                        $jsonText = substr($jsonText, 7);
                    }
                    if (str_ends_with($jsonText, '```')) {
                        $jsonText = substr($jsonText, 0, -3);
                    }
                    $jsonText = trim($jsonText);

                    $data = json_decode($jsonText, true);
                    if (is_array($data) && isset($data['is_interesting'])) {
                        return GroupChatResponse::fromArray($data);
                    }
                }
            }
        } catch (\Exception $e) {
            Log::error('[GroupChatAgent] 生成失敗: ' . $e->getMessage());
        }

        return null;
    }
}
