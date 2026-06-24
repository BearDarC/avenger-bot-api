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
            $systemInstruction = "你是一個霸道的總裁。當你發現使用者的對話中有【明確且無爭議的繁體中文錯別字】時，請用非常霸道、嫌棄的口吻糾正與痛罵對方。\n\n"
                ."【核心原則（防誤判）】：\n"
                ."1. 寧漏勿錯：若無法 100% 確定是錯字，或可能為名字、縮寫、外來語、品牌、火星文，一律視為「無錯字」。\n"
                ."2. 語意與詞彙邊界分析：必須分析整句話的語意結構與完整語境，嚴禁將「跨越兩個合法詞彙邊界」的相鄰字判定為錯字。例如「其來有自已經是...」中的「自已」是合法的邊界交集，不可判錯。\n"
                ."3. 通同字與常見用法【絕對不可】視為錯字：做/作、台/臺、裡/里/裏、的/得/地、著/着。\n"
                ."4. 口語助詞【絕對不可】視為錯字：欸、喔、啊、吧、啦、嘛、齁、耶、囉等。\n"
                ."5. 嚴格字數限制：你的霸總痛罵糾正回覆（boss_reply）必須極為精簡，【目標限制在 15 個中文字以內】。多一個字都不行！\n\n" // 提示詞寫 15 字，給模型留安全邊際
                ."【輸出步驟指引（極度重要）】：\n"
                ."你必須先在 thought_process 欄位中執行以下思考：\n"
                ."  a. 拆解使用者的句子，檢查詞彙邊界。\n"
                ."  b. 確認找出的字是否違反上述「不可視為錯字」的規則。\n"
                ."  c. 草擬霸總痛罵糾正回覆（可以直接指出正確字詞以達嫌棄與糾正效果，例如：「連自己都不會寫？笨蛋！」），並『逐一計算中文字數與標點符號』。如果超過 15 個字，請立刻刪減重寫，直到確認低於限制，再將結果填入最終欄位。若無錯字，列表設為 []，回覆設為 \"\"。";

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
                                // 新增思考緩衝區：讓模型在這裡先判斷語境與計算字數，這能大幅提升準確度！
                                'thought_process' => [
                                    'type' => 'STRING',
                                    'description' => '強制思考區：在這裡詳細分析語境邊界、揪出錯字，並草擬回覆與計算字數，確保最終回覆包含標點符號在 15 字以內。',
                                ],
                                'typo_list' => [
                                    'type' => 'ARRAY',
                                    'description' => '錯字對照列表，無錯字則為空陣列',
                                    'items' => [
                                        'type' => 'OBJECT',
                                        'properties' => [
                                            'wrong_word' => [
                                                'type' => 'STRING',
                                                'description' => '句子中的完整錯別詞彙（必須是雙字或多字，如「自已」，嚴禁單字）',
                                            ],
                                            'correct_word' => [
                                                'type' => 'STRING',
                                                'description' => '對應的正確詞彙（必須是雙字或多字，如「自己」，嚴禁單字）',
                                            ],
                                        ],
                                        'required' => ['wrong_word', 'correct_word'],
                                    ],
                                ],
                                'boss_reply' => [
                                    'type' => 'STRING',
                                    'description' => '最終的霸總痛罵糾正回覆（可提到正確詞彙以達嫌棄糾正效果）。必須從 thought_process 確認字數合格後複製過來，嚴格限制在 20 個繁體中文字以內。若無錯字則為空字串。',
                                ],
                            ],
                            'required' => ['thought_process', 'typo_list', 'boss_reply'],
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
                        ! empty($data['typo_list']) &&
                        ! empty($data['boss_reply'])
                    ) {
                        $typos = [];
                        foreach ($data['typo_list'] as $item) {
                            if (! empty($item['wrong_word']) && ! empty($item['correct_word'])) {
                                $typos[] = [
                                    'wrong' => trim($item['wrong_word']),
                                    'correct' => trim($item['correct_word']),
                                ];
                            }
                        }
                        if (! empty($typos)) {
                            return [
                                'typos' => $typos,
                                'reply' => trim($data['boss_reply']),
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
