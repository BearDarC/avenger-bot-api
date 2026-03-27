<?php

namespace App\Http\Service\Avenger;

use GuzzleHttp\Client;
use GuzzleHttp\Exception\GuzzleException;
use Illuminate\Support\Facades\Log;

class MessageService
{
    private Client $client;
    private array $headers;
    private string $address;
    private string $photoAddress;
    private string $photoPath;


    public function __construct()
    {
        $this->client       = new Client();
        $this->headers      = [
            'Content-Type'  => 'application/json',
            'Authorization' => 'Bearer ' . env('LINEBOT_CHARLIE_CHANNEL_ACCESS_TOKEN'),
        ];
        $this->address      = env('LINEBOT_ADDRESS');
        $this->photoAddress = env('LINEBOT_CONTENT_ADDRESS');
        $this->photoPath    = env('APP_PHOTO_PATH');
    }

    /**
     * @throws GuzzleException
     */
    public function replyTextMsg($msg, $text, $quickReply, $isQuote): void
    {
        $body['replyToken'] = $msg->getReplyToken();
        if (!is_array($text)) $text = [$text];
        $cnt = count($text);
        foreach ($text as $k => $v)
        {
            $body['messages'][$k] = [
                'type' => 'text',
                'text' => $v,
            ];

            if ($isQuote) $body['messages'][$k]['quoteToken'] = $msg->getMessage()['quoteToken'] ?? '';

            if ($quickReply)
            {
                if ($cnt == $k + 1) $body['messages'][$k]['quickReply'] = $this->quickReply($quickReply);
            }
        }

        $this->client->request(
            'POST',
            ($this->address . '/reply'),
            [
                'headers' => $this->headers,
                'body'    => json_encode($body)
            ]
        );
    }

    /**
     * @throws GuzzleException
     */
    public function replyImgMsg($msg, $url, $quickReply): void
    {
        $body = [
            'replyToken' => $msg->getReplyToken(),
            'messages'   => [
                [
                    'type'               => 'image',
                    'originalContentUrl' => $this->photoPath . '/' . $url,
                    'previewImageUrl'    => $this->photoPath . '/' . $url,
                    'quickReply'         => $this->quickReply($quickReply),
                ]
            ],
        ];

        Log::info(json_encode($body));

        $this->client->request(
            'POST',
            ($this->address . '/reply'),
            [
                'headers' => $this->headers,
                'body'    => json_encode($body)
            ]
        );
    }

    public function quickReply($msg): array
    {
        $labelMap = [
            '?'    => '指令說明',
            '打王' => '召喚 Boss',
            '忘記' => '忘記圖片',
            '秀角' => '英雄列表',
            '加圖' => '新增圖片',
            '抽'   => '抽張圖片',
            '攻擊' => '攻擊',
            '治療' => '治療',
            '防禦' => '防禦',
            '大招' => '大招',
        ];

        $result = [];
        foreach ($msg as $k => $v)
        {
            // 組成更易懂的標籤，例如 "❓ 指令說明"
            $label = $v . ' ' . ($labelMap[$k] ?? $k);

            $result[] = [
                'type'   => 'action',
                'action' => [
                    'type'  => 'message',
                    'text'  => $k,
                    'label' => $label,
                ],
            ];
        }

        return ['items' => $result];
    }

    /**
     * @throws GuzzleException
     */
    public function replyWelcomeMsg($msg, array $heroList, array $quickReply): void
    {
        $messages = [];

        // 1. Welcome Flex Message
        $messages[] = [
            'type'     => 'flex',
            'altText'  => '歡迎加入復仇者聯盟！',
            'contents' => $this->buildWelcomeBubble(),
        ];

        // 2. Hero List Carousel Flex Message
        $heroBubbles   = [];
        $chunkedHeroes = array_chunk($heroList, 10); // 每 10 個英雄一個卡片

        foreach ($chunkedHeroes as $chunk)
        {
            $title         = "英雄列表";
            $heroBubbles[] = $this->buildHeroListBubble($title, $chunk);
        }

        $flexMessage = [
            'type'     => 'flex',
            'altText'  => '請選擇一位英雄',
            'contents' => [
                'type'     => 'carousel',
                'contents' => $heroBubbles,
            ]
        ];

        // 將 Quick Reply 綁在最後一個訊息 (Flex Message) 上
        if (!empty($quickReply))
        {
            $flexMessage['quickReply'] = $this->quickReply($quickReply);
        }

        $messages[] = $flexMessage;

        $body = [
            'replyToken' => $msg->getReplyToken(),
            'messages'   => $messages,
        ];

        $this->client->request(
            'POST',
            ($this->address . '/reply'),
            [
                'headers' => $this->headers,
                'body'    => json_encode($body)
            ]
        );
    }

    /**
     * @throws GuzzleException
     */
    public function replyHeroListFlexMsg($msg, array $heroList, array $quickReply, string $actionPrefix = '選角', string $footerText = '請點擊上方英雄即可選擇'): void
    {
        $heroBubbles   = [];
        $chunkedHeroes = array_chunk($heroList, 10); // 每 10 個英雄一個卡片

        foreach ($chunkedHeroes as $chunk)
        {
            $title         = "英雄列表";
            $heroBubbles[] = $this->buildHeroListBubble($title, $chunk, $actionPrefix, $footerText);
        }

        $flexMessage = [
            'type'     => 'flex',
            'altText'  => '英雄列表',
            'contents' => [
                'type'     => 'carousel',
                'contents' => $heroBubbles,
            ]
        ];

        if (!empty($quickReply))
        {
            $flexMessage['quickReply'] = $this->quickReply($quickReply);
        }

        $body = [
            'replyToken' => $msg->getReplyToken(),
            'messages'   => [$flexMessage],
        ];

        $this->client->request(
            'POST',
            ($this->address . '/reply'),
            [
                'headers' => $this->headers,
                'body'    => json_encode($body)
            ]
        );
    }

    private function buildWelcomeBubble(): array
    {
        $themeColor = '#00B900'; // Welcome Green

        return [
            'type'   => 'bubble',
            'header' => [
                'type'            => 'box',
                'layout'          => 'vertical',
                'backgroundColor' => $themeColor,
                'paddingAll'      => '20px',
                'contents'        => [
                    [
                        'type'   => 'text',
                        'text'   => '歡迎加入',
                        'weight' => 'bold',
                        'size'   => 'xl',
                        'color'  => '#ffffff',
                    ],
                    [
                        'type'  => 'text',
                        'text'  => '復仇者聯盟',
                        'size'  => 'sm',
                        'color' => '#ffffffcc'
                    ]
                ],
            ],
            'body'   => [
                'type'       => 'box',
                'layout'     => 'vertical',
                'spacing'    => 'lg',
                'paddingAll' => '20px',
                'contents'   => [
                    [
                        'type'   => 'text',
                        'text'   => '請依照以下步驟完成英雄選擇：',
                        'wrap'   => true,
                        'size'   => 'md',
                        'weight' => 'bold',
                        'color'  => '#333333',
                    ],
                    [
                        'type'   => 'separator',
                        'margin' => 'lg',
                    ],
                    $this->buildStep('1', '從下方卡片中，找到喜愛的英雄。'),
                    $this->buildStep('2', '直接點擊卡片選擇英雄即可選角。'),
                ],
            ],
        ];
    }

    private function buildHeroListBubble(string $title, array $heroChunk, string $actionPrefix = '選角', string $footerText = '請點擊上方英雄即可選擇'): array
    {
        $themeColor = '#00B900';

        $heroRows = [];
        foreach ($heroChunk as $heroString)
        {
            list($id, $name) = explode('. ', $heroString, 2);
            $heroRows[] = [
                'type'            => 'box',
                'layout'          => 'baseline',
                'spacing'         => 'md',
                'cornerRadius'    => 'md',
                'backgroundColor' => '#F8F9FA', // 用柔和的底色取代生硬的邊框
                'action'          => [
                    'type'  => 'message',
                    'label' => "選擇 {$name}", // 輔助標籤
                    'text'  => "{$actionPrefix} {$id}",
                ],
                'contents'        => [
                    [
                        'type'   => 'text',
                        'text'   => '• ' . $name, // 加入項目符號
                        'flex'   => 9, // 移除 ID 後，將空間全部讓給英雄名字
                        'size'   => 'md',
                        'color'  => '#333333',
                        'wrap'   => true,
                        'weight' => 'bold', // 將名字加粗，提升點擊區塊的視覺重點
                    ],
                    [
                        'type'  => 'text',
                        'text'  => '〉', // 加入引導箭頭暗示可點擊
                        'flex'  => 1,
                        'size'  => 'sm',
                        'color' => '#cccccc',
                        'align' => 'end',
                    ],
                ]
            ];
        }

        return [
            'type'   => 'bubble',
            'size'   => 'kilo',
            'header' => [
                'type'            => 'box',
                'layout'          => 'vertical',
                'backgroundColor' => $themeColor,
                'paddingAll'      => '20px',
                'contents'        => [
                    [
                        'type'   => 'text',
                        'text'   => $title,
                        'weight' => 'bold',
                        'size'   => 'xl',
                        'color'  => '#ffffff',
                    ],
                    [
                        'type'  => 'text',
                        'text'  => 'Hero List',
                        'size'  => 'sm',
                        'color' => '#ffffffcc'
                    ]
                ],
            ],
            'body'   => [
                'type'       => 'box',
                'layout'     => 'vertical',
                'spacing'    => 'lg',
                'paddingAll' => '20px',
                'contents'   => $heroRows,
            ],
            'footer' => [
                'type'       => 'box',
                'layout'     => 'vertical',
                'paddingAll' => '20px',
                'contents'   => [
                    [
                        'type'  => 'text',
                        'text'  => $footerText,
                        'align' => 'center',
                        'size'  => 'sm',
                        'color' => '#888888',
                        'wrap'  => true,
                    ]
                ]
            ]
        ];
    }

    private function buildStep(string $stepNumber, string $text): array
    {
        return [
            'type'     => 'box',
            'layout'   => 'baseline',
            'spacing'  => 'md',
            'contents' => [
                [
                    'type'   => 'text',
                    'text'   => $stepNumber . '.',
                    'flex'   => 1,
                    'size'   => 'md',
                    'weight' => 'bold',
                    'color'  => '#00B900',
                ],
                [
                    'type'  => 'text',
                    'text'  => $text,
                    'flex'  => 8,
                    'wrap'  => true,
                    'size'  => 'sm',
                    'color' => '#666666',
                ]
            ]
        ];
    }

    /**
     * @throws GuzzleException
     */
    public function replyFlexMsg($msg, $issue): void
    {
        $carouselContents = [];
        foreach ($issue as $category => $commands)
        {
            $carouselContents[] = $this->buildCommandBubble($category, $commands);
        }

        $body = [
            'replyToken' => $msg->getReplyToken(),
            'messages'   => [
                [
                    'type'     => 'flex',
                    'altText'  => '指令說明',
                    'contents' => [
                        'type'     => 'carousel',
                        'contents' => $carouselContents,
                    ],
                ]
            ]
        ];

        $this->client->request(
            'POST',
            ($this->address . '/reply'),
            [
                'headers' => $this->headers,
                'body'    => json_encode($body)
            ]
        );
    }

    private function buildCommandBubble(string $category, array $commands): array
    {
        $title       = ($category === '?') ? '基本指令' : '打王指令';
        $subtitle    = 'Commands Info';
        $buttonLabel = ($category === '?') ? '抽抽照片 (抽)' : '挑戰 Boss (打王)';
        $buttonText  = ($category === '?') ? '抽' : '打王';
        $themeColor  = ($category === '?') ? '#009688' : '#FF9800'; // Teal & Orange 主題色

        $commandRows = [];
        if ($category === '?')
        {
            // 基本指令選單：套用可點擊的清單風格
            foreach ($commands as $label => $text)
            {
                $commandRows[] = [
                    'type'            => 'box',
                    'layout'          => 'baseline',
                    'spacing'         => 'md',
                    'cornerRadius'    => 'md',
                    'backgroundColor' => '#F8F9FA',
                    'action'          => [
                        'type'  => 'message',
                        'label' => $label,
                        'text'  => $text,
                    ],
                    'contents'        => [
                        [
                            'type'   => 'text',
                            'text'   => '• ' . $label,
                            'flex'   => 9,
                            'size'   => 'sm',
                            'color'  => '#333333',
                            'wrap'   => true,
                            'weight' => 'bold',
                        ],
                        [
                            'type'  => 'text',
                            'text'  => '〉',
                            'flex'  => 1,
                            'size'  => 'sm',
                            'color' => '#cccccc',
                            'align' => 'end',
                        ],
                    ]
                ];
            }
        }
        else
        {
            // 打王指令選單：維持左右標籤風格
            foreach ($commands as $label => $text)
            {
                $isCommandPair = !str_contains($label, ':');

                if ($isCommandPair)
                {
                    $commandRows[] = [
                        'type'     => 'box',
                        'layout'   => 'horizontal',
                        'spacing'  => 'lg',
                        'contents' => [
                            $this->buildCommandTag($label, $themeColor),
                            $this->buildCommandTag($text, $themeColor),
                        ],
                    ];
                }
                else
                {
                    $commandRows[] = [
                        'type'       => 'box',
                        'layout'     => 'horizontal',
                        'spacing'    => 'lg',
                        'alignItems' => 'center',
                        'contents'   => [
                            [
                                'type'  => 'text',
                                'text'  => $label,
                                'flex'  => 1,
                                'size'  => 'sm',
                                'color' => '#666666',
                                'wrap'  => true,
                            ],
                            $this->buildCommandTag($text, $themeColor),
                        ],
                    ];
                }
            }
        }

        return [
            'type'   => 'bubble',
            'header' => [
                'type'            => 'box',
                'layout'          => 'vertical',
                'backgroundColor' => $themeColor,
                'paddingAll'      => '20px',
                'contents'        => [
                    [
                        'type'   => 'text',
                        'text'   => $title,
                        'weight' => 'bold',
                        'size'   => 'xl',
                        'color'  => '#ffffff',
                    ],
                    [
                        'type'  => 'text',
                        'text'  => $subtitle,
                        'size'  => 'sm',
                        'color' => '#ffffffcc'
                    ]
                ],
            ],
            'body'   => [
                'type'       => 'box',
                'layout'     => 'vertical',
                'spacing'    => 'md',
                'paddingAll' => '20px',
                'contents'   => $commandRows,
            ],
            'footer' => [
                'type'       => 'box',
                'layout'     => 'vertical',
                'paddingAll' => '20px',
                'contents'   => [
                    [
                        'type'   => 'button',
                        'style'  => 'primary',
                        'color'  => $themeColor, // 按鈕顏色與 Header 主題色呼應
                        'action' => [
                            'type'  => 'message',
                            'label' => $buttonLabel,
                            'text'  => $buttonText,
                        ],
                    ],
                ],
            ],
        ];
    }

    private function buildCommandTag(string $text, string $themeColor, int $flex = 1): array
    {
        // 特殊處理 '參照以下'，讓它變回普通說明文字，而不是一個可以按的指令標籤
        if ($text === '參照以下')
        {
            return [
                'type'   => 'text',
                'text'   => $text,
                'flex'   => $flex,
                'size'   => 'sm',
                'color'  => '#aaaaaa',
                'align'  => 'center',
                'weight' => 'bold',
            ];
        }

        return [
            'type'            => 'box',
            'layout'          => 'vertical',
            'flex'            => $flex,
            'backgroundColor' => '#f4f4f4',
            'cornerRadius'    => 'md',
            'paddingAll'      => '8px',
            'action'          => [
                'type'  => 'message',
                'label' => $text,
                'text'  => $text,
            ],
            'contents'        => [
                [
                    'type'   => 'text',
                    'text'   => $text,
                    'size'   => 'sm',
                    'color'  => $themeColor,
                    'weight' => 'bold',
                    'align'  => 'center',
                    'wrap'   => true,
                ]
            ]
        ];
    }

    /**
     * @throws GuzzleException
     */
    public function getImageContent($msg_id)
    {
        $result = $this->client->request(
            'GET',
            ($this->photoAddress . '/' . $msg_id . '/content'),
            ['headers' => $this->headers]
        );

        if ($result->getStatusCode() == 200) return $result->getBody();
    }

    /**
     * @throws GuzzleException
     */
    public function replyInfoFlexMsg($msg, $infoData, $quickReply): void
    {
        $flexContent = $this->buildInfoFlexContent($infoData);

        $message = [
            'type'       => 'flex',
            'altText'    => '戰鬥資訊',
            'contents'   => $flexContent,
            'quickReply' => $this->quickReply($quickReply),
        ];

        $body = [
            'replyToken' => $msg->getReplyToken(),
            'messages'   => [$message],
        ];

        $this->client->request(
            'POST',
            ($this->address . '/reply'),
            [
                'headers' => $this->headers,
                'body'    => json_encode($body)
            ]
        );
    }

    private function buildInfoFlexContent(array $infoData): array
    {
        $heroData = $infoData['hero'];
        $bossData = $infoData['boss'];

        return [
            'type'     => 'carousel',
            'contents' => [
                $this->buildCharacterBubble($heroData, '#66a3ff', 'Hero'), // 藍色代表英雄
                $this->buildCharacterBubble($bossData, '#cc3300', 'Boss'), // 紅色代表 Boss
            ]
        ];
    }

    private function buildCharacterBubble(array $characterData, string $themeColor, string $type): array
    {
        $healthPercentage = ($characterData['health_max'] > 0) ? floor(($characterData['health_current'] / $characterData['health_max']) * 100) : 0;
        $ragePercentage   = floor(($characterData['rage_current'] / 100) * 100); // 怒氣最大值固定為 100

        return [
            'type'   => 'bubble',
            'header' => [
                'type'            => 'box',
                'layout'          => 'vertical',
                'contents'        => [
                    [
                        'type'   => 'text',
                        'text'   => "{$type}: {$characterData['name']}",
                        'weight' => 'bold',
                        'size'   => 'xl',
                        'color'  => '#ffffff'
                    ],
                    [
                        'type'  => 'text',
                        'text'  => 'Level: ' . $characterData['level'],
                        'size'  => 'sm',
                        'color' => '#ffffffcc'
                    ]
                ],
                'backgroundColor' => $themeColor,
                'paddingAll'      => '20px'
            ],
            'body'   => [
                'type'     => 'box',
                'layout'   => 'vertical',
                'spacing'  => 'lg',
                'contents' => [
                    // Health Bar
                    $this->buildProgressBar(
                        'Health',
                        $characterData['health_current'],
                        $characterData['health_max'],
                        '#4CAF50', // 綠色
                        $healthPercentage
                    ),
                    // Rage Bar
                    $this->buildProgressBar(
                        'Rage',
                        $characterData['rage_current'],
                        100, // 怒氣最大值固定為 100
                        '#FFC107', // 琥珀色
                        $ragePercentage
                    )
                ]
            ]
        ];
    }

    private function buildProgressBar(string $label, int $current, int $max, string $color, int $percentage): array
    {
        $percentage = max(0, min(100, $percentage)); // 確保百分比在 0 ~ 100 之間

        $barContents = [];
        if ($percentage > 0)
        {
            $barContents[] = [
                'type'            => 'box',
                'layout'          => 'vertical',
                'height'          => '100%',
                'width'           => $percentage . '%',
                'backgroundColor' => $color,
                'cornerRadius'    => '10px',
                'contents'        => [['type' => 'filler']] // 👈 關鍵：LINE 規定 box 裡面一定要有 contents，不能是空的！
            ];
        }
        else
        {
            // 如果是 0%，外層的背景框還是需要有一個填充物才不會報錯
            $barContents[] = ['type' => 'filler'];
        }

        return [
            'type'     => 'box',
            'layout'   => 'vertical',
            'spacing'  => 'sm',
            'contents' => [
                [
                    'type'     => 'box',
                    'layout'   => 'baseline',
                    'contents' => [
                        [
                            'type'   => 'text',
                            'text'   => $label,
                            'flex'   => 2,
                            'size'   => 'sm',
                            'weight' => 'bold'
                        ],
                        [
                            'type'  => 'text',
                            'text'  => "$current / $max",
                            'flex'  => 3,
                            'size'  => 'sm',
                            'align' => 'end'
                        ]
                    ]
                ],
                [
                    'type'            => 'box',
                    'layout'          => 'vertical',
                    'height'          => '20px',
                    'backgroundColor' => '#f0f0f0',
                    'cornerRadius'    => '10px',
                    'contents'        => $barContents
                ]
            ]
        ];
    }

    /**
     * @throws GuzzleException
     */
    public function replyBattleLogFlexMsg($msg, array $logs, $quickReply, $infoData = null): void
    {
        // 如果有要附加資訊卡片，戰鬥紀錄最多只能用 4 個氣泡 (保留 1 個空間給資訊)
        $maxLogs = $infoData ? 4 : 5;

        // LINE API 限制一次回覆最多 5 個訊息
        // 為了系統穩定，如果紀錄超過上限，將後面的文字合併
        if (count($logs) > $maxLogs)
        {
            $firstPart = array_slice($logs, 0, $maxLogs - 1);
            $rest      = array_slice($logs, $maxLogs - 1);
            $logs      = $firstPart;
            $logs[]    = implode("\r\n", $rest);
        }

        $heroName = $infoData['hero']['name'] ?? null;
        $bossName = $infoData['boss']['name'] ?? null;

        $messages = [];
        foreach ($logs as $index => $log)
        {
            $isLast = ($index === count($logs) - 1);

            $flexContent = [
                'type' => 'bubble',
                'body' => [
                    'type'       => 'box',
                    'layout'     => 'horizontal',
                    'spacing'    => 'md',
                    'paddingAll' => '16px', // 獨立氣泡稍微縮小內距，更精緻
                    'contents'   => [
                        [
                            'type'            => 'box',
                            'layout'          => 'vertical',
                            'width'           => '4px',
                            'backgroundColor' => '#E53935', // 左側紅色裝飾條
                            'cornerRadius'    => '2px',
                            'contents'        => [['type' => 'filler']]
                        ],
                        [
                            'type'     => 'text',
                            'flex'     => 1,
                            'wrap'     => true,
                            'contents' => $this->buildLogTextSpans($log, $heroName, $bossName),
                        ]
                    ]
                ]
            ];

            $message = [
                'type'     => 'flex',
                'altText'  => '戰鬥紀錄',
                'contents' => $flexContent,
            ];

            // 如果沒有資訊卡片，才把 QuickReply 綁在最後一筆戰鬥紀錄上
            if ($isLast && !$infoData && !empty($quickReply))
            {
                $message['quickReply'] = $this->quickReply($quickReply);
            }

            $messages[] = $message;
        }

        // 組合最後的資訊面板
        if ($infoData)
        {
            $infoMessage = [
                'type'     => 'flex',
                'altText'  => '戰鬥資訊',
                'contents' => $this->buildInfoFlexContent($infoData),
            ];

            if (!empty($quickReply))
            {
                $infoMessage['quickReply'] = $this->quickReply($quickReply);
            }
            $messages[] = $infoMessage;
        }

        $body = [
            'replyToken' => $msg->getReplyToken(),
            'messages'   => $messages,
        ];

        $this->client->request(
            'POST',
            ($this->address . '/reply'),
            [
                'headers' => $this->headers,
                'body'    => json_encode($body)
            ]
        );
    }

    /**
     * 自動捕捉英雄與 Boss 的名字，並套用專屬的顏色與粗體
     */
    private function buildLogTextSpans(string $log, ?string $heroName, ?string $bossName): array
    {
        $contents = [];

        $searchPatterns = [];
        if (!empty($heroName)) $searchPatterns[] = preg_quote($heroName, '/');
        if (!empty($bossName)) $searchPatterns[] = preg_quote($bossName, '/');

        // 如果沒有抓到名字，直接回傳放大的普通文字
        if (empty($searchPatterns))
        {
            return [['type' => 'span', 'text' => $log, 'size' => 'md', 'color' => '#333333']];
        }

        $pattern = '/(' . implode('|', $searchPatterns) . ')/';
        $parts   = preg_split($pattern, $log, -1, PREG_SPLIT_DELIM_CAPTURE | PREG_SPLIT_NO_EMPTY);

        foreach ($parts as $part)
        {
            if ($part === $heroName)
            {
                $contents[] = [
                    'type'   => 'span',
                    'text'   => $part,
                    'color'  => '#1976D2', // 英雄用顯眼的藍色
                    'weight' => 'bold',
                    'size'   => 'md',
                ];
            }
            elseif ($part === $bossName)
            {
                $contents[] = [
                    'type'   => 'span',
                    'text'   => $part,
                    'color'  => '#D32F2F', // Boss用顯眼的紅色
                    'weight' => 'bold',
                    'size'   => 'md',
                ];
            }
            else
            {
                $contents[] = [
                    'type'  => 'span',
                    'text'  => $part,
                    'color' => '#333333',
                    'size'  => 'md',
                ];
            }
        }

        return $contents;
    }

    /**
     * @throws GuzzleException
     */
    public function replyToastFlexMsg($msg, $text, array $quickReply, string $themeColor, bool $isQuote = false, string $altText = '系統通知'): void
    {
        if (!is_array($text))
        {
            $text = [$text];
        }

        // 如果文字陣列為空，直接返回，避免 LINE API 報錯 (400 Bad Request)
        if (empty($text))
        {
            return;
        }

        $messages = [];
        $cnt      = count($text);

        foreach ($text as $k => $v)
        {
            $flexContent = [
                'type' => 'bubble',
                'body' => [
                    'type'       => 'box',
                    'layout'     => 'horizontal',
                    'spacing'    => 'md',
                    'paddingAll' => '16px',
                    'contents'   => [
                        [
                            'type'            => 'box',
                            'layout'          => 'vertical',
                            'width'           => '4px',
                            'backgroundColor' => $themeColor, // 動態接收顏色
                            'cornerRadius'    => '2px',
                            'contents'        => [['type' => 'filler']]
                        ],
                        [
                            'type'  => 'text',
                            'text'  => $v,
                            'flex'  => 1,
                            'size'  => 'sm',
                            'color' => '#333333',
                            'wrap'  => true,
                        ]
                    ]
                ]
            ];

            $message = [
                'type'     => 'flex',
                'altText'  => $altText,
                'contents' => $flexContent,
            ];

            // 加入引用功能
            if ($isQuote && isset($msg->getMessage()['quoteToken']))
            {
                $message['quoteToken'] = $msg->getMessage()['quoteToken'];
            }

            // 只有最後一個泡泡需要附上 QuickReply
            if (!empty($quickReply) && $cnt == $k + 1)
            {
                $message['quickReply'] = $this->quickReply($quickReply);
            }

            $messages[] = $message;
        }

        $body = [
            'replyToken' => $msg->getReplyToken(),
            'messages'   => $messages,
        ];

        $this->client->request(
            'POST',
            ($this->address . '/reply'),
            [
                'headers' => $this->headers,
                'body'    => json_encode($body)
            ]
        );
    }
}