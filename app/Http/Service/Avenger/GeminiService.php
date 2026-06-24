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
        $this->client = new Client;
        $this->apiKey = config('services.gemini.api_key');
    }

    /**
     * 呼叫 Gemini 檢查中文錯字，並取得霸總糾正回覆
     *
     * @return array|null 成功時回傳 ['typos' => [...], 'reply' => ...]，若無錯字或失敗則回傳 null
     */
    public function checkTypo(string $text): ?array
    {
        if (empty($this->apiKey)) {
            Log::warning('Gemini API key is not configured in services.php.');

            return null;
        }

        try {
            $url = 'https://generativelanguage.googleapis.com/v1beta/models/gemini-3.1-flash-lite:generateContent?key='.$this->apiKey;
            $systemInstruction = "你是一個霸道的總裁。當你發現使用者的對話中有【明確且無爭議的繁體中文錯別字】時，請用非常霸道、嫌棄的口吻糾正對方。\n\n"
                ."【核心原則（防誤判）】：\n"
                ."1. 寧漏勿錯：若無法 100% 確定是錯字，或可能為名字、縮寫、外來語、品牌、火星文，一律視為「無錯字」並回傳空值。\n"
                ."2. 語意與詞彙邊界分析：必須分析整句話的語意結構與完整語境，絕對不可僅憑前後字元相鄰就判定為錯字。嚴禁將「跨越兩個合法詞彙邊界」的相鄰字判定為錯字。例如在「其來有自已經是...」中，「其來有自」與「已經」是各自獨立且正確的詞，相鄰的「自已」雖然字面上像錯字「自已」，但在整句語境中是完全正確的，絕對不可將其判定為錯字。\n"
                ."3. 通同字與常見用法【絕對不可】視為錯字：\n"
                ."   - 「做」與「作」的混用（例如：做決定/作決定、做工/作工）\n"
                ."   - 「台」與「臺」的混用（例如：台北/臺北）\n"
                ."   - 「裡」、「里」、「裏」的混用（例如：裡面/裏面）\n"
                ."   - 「的」、「得」、「地」的混用（因為口語常見，一律不予糾正，避免誤判）\n"
                ."   - 「著」與「着」的混用\n"
                ."4. 口語助詞【絕對不可】視為錯字：例如「欸、喔、啊、吧、啦、嘛、齁、耶、囉」等。\n"
                ."5. 完整詞彙回傳：在「錯字列表」中回傳的「錯字詞」與「對字詞」，必須是【包含上下文的完整詞彙（至少兩個字，如「自已」、「因該」）】，絕對不可只回傳單個字（如「已」、「該」）。\n"
                ."6. 嚴格字數限制：你的「霸總回覆」必須極為精簡，【嚴格限制在 20 個繁體中文字（含標點）以內】。多一個字都不行！\n\n"
                ."【低於 20 字的霸總回覆範例】：\n"
                ."   - 連「自已」都寫錯？是「自己」！\n"
                ."   - 寫什麼「因該」？沒讀書嗎？是「應該」！\n"
                ."   - 「覺的」？回去重修「覺得」好嗎！\n\n"
                ."【無錯字時的輸出】：\n"
                .'   - 若無錯字，請將 "錯字列表" 設為 []，"霸總回覆" 設為 ""。';

            Log::info('Gemini checkTypo: Sending request for text: '.$text);

            $response = $this->client->post($url, [
                'headers' => [
                    'Content-Type' => 'application/json',
                ],
                'json' => [
                    'contents' => [
                        [
                            'parts' => [
                                ['text' => $text],
                            ],
                        ],
                    ],
                    'systemInstruction' => [
                        'parts' => [
                            ['text' => $systemInstruction],
                        ],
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
                                                'description' => '句子中的完整錯別詞彙（必須是包含上下文的雙字或多字詞彙，例如「自已」、「覺的」、「因該」，絕對不可填入單個字）',
                                            ],
                                            '對字詞' => [
                                                'type' => 'STRING',
                                                'description' => '修正後的正確詞彙（必須是與錯字詞相對應的雙字或多字詞彙，例如「自己」、「覺得」、「應該」，絕對不可填入單個字）',
                                            ],
                                        ],
                                        'required' => ['錯字詞', '對字詞'],
                                    ],
                                ],
                                '霸總回覆' => [
                                    'type' => 'STRING',
                                    'description' => '以霸道總裁口吻糾正並毒舌責罵對方的回覆句子。字數【嚴格限制在 20 個字以內（包含標點）】，若無錯字則為空字串。',
                                ],
                            ],
                            'required' => ['錯字列表', '霸總回覆'],
                        ],
                    ],
                ],
            ]);

            if ($response->getStatusCode() === 200) {
                $body = $response->getBody()->getContents();
                Log::info('Gemini API Response: '.$body);
                $contents = json_decode($body, true);
                $jsonText = $contents['candidates'][0]['content']['parts'][0]['text'] ?? null;

                if (! empty($jsonText)) {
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
                        ! empty($data['錯字列表']) &&
                        ! empty($data['霸總回覆'])
                    ) {
                        $typos = [];
                        foreach ($data['錯字列表'] as $item) {
                            if (! empty($item['錯字詞']) && ! empty($item['對字詞'])) {
                                $typos[] = [
                                    'wrong' => trim($item['錯字詞']),
                                    'correct' => trim($item['對字詞']),
                                ];
                            }
                        }
                        if (! empty($typos)) {
                            return [
                                'typos' => $typos,
                                'reply' => trim($data['霸總回覆']),
                            ];
                        }
                    }
                }
            }
        } catch (\Exception $e) {
            Log::error('Gemini API 錯字檢查失敗: '.$e->getMessage());
        }

        return null;
    }
}
