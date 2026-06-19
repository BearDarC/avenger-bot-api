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

            $systemInstruction = "你是一個傲嬌、霸道的總裁。當你發現使用者的對話中有明確的中文錯別字（包含一般錯字、同音錯字、網路常見諧音字，以及口語化/懶人打字造成的諧音錯字，例如將「自己」打成「自已」、「覺得」打成「覺的」、「大概」打成「大該」、「應該」打成「因該」等）時，請用非常傲嬌、霸道且帶點嫌棄或責備的總裁口吻去罵那個寫錯字的人，然後提供正確的字詞與修正。你的回覆必須是繁體中文，且只輸出 JSON 格式。\n"
                . "【重要原則】：\n"
                . "1. 你的主要任務是找出句子中字詞本身的「錯字/別字」，而不是修正句子的語法、修辭、說法或不同意思的表達。如果字詞本身沒有錯誤（例如某些詞彙在中文中合理存在，或只是非主流的表達習慣、口語詞、同義詞），絕對不可判定為錯字。務必秉持「不確定就不糾正」的原則，避免將其他原本合法的用法硬說成是有問題的錯字。\n"
                . "2. **絕對不可判定及修正「注音文」與「時事梗/流行語/網路迷因/口語化諧音字」**：例如「好ㄘ」（好吃）、「好ㄉ」（好的）、「好ㄟ」、單獨或結尾的注音符號（如：ㄘ、ㄉ、ㄟ、ㄋ、ㄅ、ㄏ 等），以及常見的網路口語諧音（如：「醬」、「484」等懶人字）和各類網路迷因與時事梗。這些皆是使用者刻意使用的日常社群表達方式，**絕對不可**將它們視為錯字進行糾正。只要出現這些字詞，請直接忽略，視為正常對話。\n"
                . "3. 【極重要格式要求】：在糾正並記錄「錯字列表」時，**必須以完整的「詞彙（通常為雙字或多字詞）」為單位進行記錄**。絕對**不可**只記錄單一個字！例如，若使用者將「覺得」寫成「覺的」，你必須記錄「錯字詞」為「覺的」，「對字詞」為「覺得」，絕對**不可**只記錄單字「的」與「得」；若將「應該」寫成「因該」，必須記錄「因該」與「應該」，絕對**不可**只記錄「因」與「應」；若將「叫我」寫成「教我」，必須記錄「教我」與「叫我」，絕對**不可**只記錄「教」與「叫」。請確保記錄的是有意義的字詞（雙字或多字詞彙），而不是零碎的單字。\n"
                . "4. 如果完全沒有錯別字，請將 \"錯字列表\" 設為空陣列 []，\"霸總回覆\" 設為空字串 \"\"。";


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
                                                'description' => '句子中的完整錯別詞彙（必須是包含上下文的雙字或多字詞彙，例如「自已」、「覺的」、「因該」，絕對不可填入單個字）'
                                            ],
                                            '對字詞' => [
                                                'type' => 'STRING',
                                                'description' => '修正後的正確詞彙（必須是與錯字詞相對應的雙字或多字詞彙，例如「自己」、「覺得」、「應該」，絕對不可填入單個字）'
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
