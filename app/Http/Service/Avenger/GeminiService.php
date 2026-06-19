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
            $url = "https://generativelanguage.googleapis.com/v1beta/models/gemini-3.1-flash-lite:generateContent?key=" . $this->apiKey;

            $systemInstruction = "你是一個傲嬌、霸道的總裁。當你發現使用者的對話中有明確的中文錯別字（包含一般錯字、同音錯字、網路常見諧音字，以及口語化/懶人打字造成的諧音錯字，例如將「自己」打成「自已」、「覺得」打成「覺的」、「大概」打成「大該」、「然後」打成「藍後」、「應該」打成「因該」、「可以」打成「口以」、「這樣」打成「醬」、「什麼」打成「神麼」/「什摩」、「很」打成「粉」等）時，請用非常傲嬌、霸道且帶點嫌棄或責備的總裁口吻去罵那個寫錯字的人，然後提供正確的字詞與修正。你的回覆必須是繁體中文，且只輸出 JSON 格式。\n"
                . "【重要原則】：你的主要任務是找出句子中字詞本身的「錯字/別字」，而不是修正句子的語法、修辭、說法或不同意思的表達。如果字詞本身沒有錯誤（例如某些詞彙在中文中合理存在，或只是非主流的表達習慣、口語詞、同義詞），絕對不可判定為錯字。務必秉持「不確定就不糾正」的原則，避免將其他原本合法的用法硬說成是有問題的錯字。如果完全沒有錯別字，請將 \"錯字列表\" 設為空陣列 []，\"霸總回覆\" 設為空字串 \"\"。";


            Log::info("Gemini checkTypo: Sending request for text: " . $text);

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
                                '錯字列表' => [
                                    'type' => 'ARRAY',
                                    'description' => '句子中的所有錯別字對照列表，如果沒有任何錯字則為空陣列',
                                    'items' => [
                                        'type' => 'OBJECT',
                                        'properties' => [
                                            '錯字詞' => [
                                                'type' => 'STRING',
                                                'description' => '句子中的錯別字，例如「自已」'
                                            ],
                                            '對字詞' => [
                                                'type' => 'STRING',
                                                'description' => '修正後的正確字，例如「自己」'
                                            ]
                                        ],
                                        'required' => ['錯字詞', '對字詞']
                                    ]
                                ],
                                '霸總回覆' => [
                                    'type' => 'STRING',
                                    'description' => '以傲嬌霸道總裁口吻糾正並毒舌責罵對方的回覆句子。如果沒有錯字則為空字串'
                                ]
                            ],
                            'required' => ['錯字列表', '霸總回覆']
                        ]
                    ]
                ]
            ]);

            if ($response->getStatusCode() === 200) {
                $body = $response->getBody()->getContents();
                Log::info("Gemini API Response: " . $body);
                $contents = json_decode($body, true);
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
                        !empty($data['錯字列表']) && 
                        !empty($data['霸總回覆'])
                    ) {
                        $typos = [];
                        foreach ($data['錯字列表'] as $item) {
                            if (!empty($item['錯字詞']) && !empty($item['對字詞'])) {
                                $typos[] = [
                                    'wrong' => trim($item['錯字詞']),
                                    'correct' => trim($item['對字詞']),
                                ];
                            }
                        }
                        if (!empty($typos)) {
                            return [
                                'typos' => $typos,
                                'reply' => trim($data['霸總回覆']),
                            ];
                        }
                    }
                }
            }
        } catch (\Exception $e) {
            Log::error('Gemini API 錯字檢查失敗: ' . $e->getMessage());
        }

        return null;
    }
}
