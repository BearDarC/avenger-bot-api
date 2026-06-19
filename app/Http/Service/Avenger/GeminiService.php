<?php

namespace App\Http\Service\Avenger;

use GuzzleHttp\Client;
use Illuminate\Support\Facades\Log;

class GeminiService
{
    private Client $client;
    private ?string $apiKey;

    public function __construct()
    {
        $this->client = new Client();
        $this->apiKey = config('services.gemini.api_key');
    }

    /**
     * 呼叫 Gemini 檢查中文錯字，並取得霸總糾正回覆
     * 
     * @param string $text
     * @return array|null 成功時回傳 ['wrong' => ..., 'correct' => ..., 'reply' => ...]，若無錯字或失敗則回傳 null
     */
    public function checkTypo(string $text): ?array
    {
        if (empty($this->apiKey)) {
            Log::warning('Gemini API key is not configured in services.php.');
            return null;
        }

        try {
            $url = "https://generativelanguage.googleapis.com/v1beta/models/gemini-1.5-flash:generateContent?key=" . $this->apiKey;

            $systemInstruction = "你是一個傲嬌、霸道的總裁。當你發現使用者的對話中有中文錯別字時，請用非常傲嬌、霸道且帶點嫌棄或責備的總裁口吻去罵那個寫錯字的人，然後提供正確的字詞與修正。你的回覆必須是繁體中文，且只輸出 JSON 格式。\n"
                . "如果完全沒有錯別字，請將 \"錯字詞\"、\"對字詞\"、\"霸總回覆\" 都設為空字串 \"\"。";

            $response = $this->client->post($url, [
                'headers' => [
                    'Content-Type' => 'application/json',
                ],
                'json' => [
                    'contents' => [
                        [
                            'parts' => [
                                ['text' => $text]
                            ]
                        ]
                    ],
                    'systemInstruction' => [
                        'parts' => [
                            ['text' => $systemInstruction]
                        ]
                    ],
                    'generationConfig' => [
                        'responseMimeType' => 'application/json',
                        'responseSchema' => [
                            'type' => 'OBJECT',
                            'properties' => [
                                '錯字詞' => [
                                    'type' => 'STRING',
                                    'description' => '句子中的錯別字詞，例如「覺的」。如果沒有錯字則為空字串'
                                ],
                                '對字詞' => [
                                    'type' => 'STRING',
                                    'description' => '修正後的正確字詞，例如「覺得」。如果沒有錯字則為空字串'
                                ],
                                '霸總回覆' => [
                                    'type' => 'STRING',
                                    'description' => '以傲嬌霸道總裁口吻糾正並毒舌責罵對方的回覆句子。如果沒有錯字則為空字串'
                                ]
                            ],
                            'required' => ['錯字詞', '對字詞', '霸總回覆']
                        ]
                    ]
                ]
            ]);

            if ($response->getStatusCode() === 200) {
                $contents = json_decode($response->getBody()->getContents(), true);
                $jsonText = $contents['candidates'][0]['content']['parts'][0]['text'] ?? null;

                if (!empty($jsonText)) {
                    // 清理可能包含的 markdown 標記 (預防萬一)
                    $jsonText = trim($jsonText);
                    if (str_starts_with($jsonText, '```json')) {
                        $jsonText = substr($jsonText, 7);
                    }
                    if (str_ends_with($jsonText, '```')) {
                        $jsonText = substr($jsonText, 0, -3);
                    }
                    $jsonText = trim($jsonText);

                    $data = json_decode($jsonText, true);

                    if (
                        !empty($data['錯字詞']) && 
                        !empty($data['對字詞']) && 
                        !empty($data['霸總回覆'])
                    ) {
                        return [
                            'wrong' => trim($data['錯字詞']),
                            'correct' => trim($data['對字詞']),
                            'reply' => trim($data['霸總回覆']),
                        ];
                    }
                }
            }
        } catch (\Exception $e) {
            Log::error('Gemini API 錯字檢查失敗: ' . $e->getMessage());
        }

        return null;
    }
}
