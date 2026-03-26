<?php

namespace App\Http\Service\Avenger;

use GuzzleHttp\Client;

class MessageService
{
    private $client;
    private $headers;
    private $address;
    private $photoPath;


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

    public function replyTextMsg($msg, $text, $quickReply, $isQuote)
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

    public function replyImgMsg($msg, $url, $quickReply)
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

        \Log::info(json_encode($body));

        $this->client->request(
            'POST',
            ($this->address . '/reply'),
            [
                'headers' => $this->headers,
                'body'    => json_encode($body)
            ]
        );
    }

    public function quickReply($msg)
    {
        $result = [];
        foreach ($msg as $k => $v)
        {
            $result[] = [
                'type'   => 'action',
                'action' => [
                    'type'  => 'message',
                    'text'  => $k,
                    'label' => $v . ($k == '?' ? '' : ($k == '打王' ? '召喚Boss' : $k)),
                ],
            ];
        }

        return ['items' => $result];
    }

    public function replyFlexMsg($msg, $issue)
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
        foreach ($commands as $label => $text)
        {
            // 智慧判斷：如果左邊的字不包含 ':'，代表這行是「兩個指令並排」(例如：攻擊 / 治療)
            $isCommandPair = !str_contains($label, ':');

            if ($isCommandPair)
            {
                $commandRows[] = [
                    'type'     => 'box',
                    'layout'   => 'horizontal',
                    'spacing'  => 'lg',
                    'contents' => [
                        $this->buildCommandTag($label, $themeColor, 1),
                        $this->buildCommandTag($text, $themeColor, 1),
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
                        $this->buildCommandTag($text, $themeColor, 1),
                    ],
                ];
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

    public function getImageContent($msg_id)
    {
        $result = $this->client->request(
            'GET',
            ($this->photoAddress . '/' . $msg_id . '/content'),
            ['headers' => $this->headers]
        );

        if ($result->getStatusCode() == 200) return $result->getBody();
    }

    public function replyInfoFlexMsg($msg, $infoData, $quickReply)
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

    public function replyBattleLogFlexMsg($msg, array $logs, $quickReply)
    {
        $logContents = [];
        foreach ($logs as $index => $log)
        {
            $logContents[] = [
                'type'     => 'box',
                'layout'   => 'horizontal',
                'spacing'  => 'md',
                'margin'   => $index === 0 ? 'none' : 'lg',
                'contents' => [
                    [
                        // 戰鬥紀錄左側的紅色裝飾小直條
                        'type'            => 'box',
                        'layout'          => 'vertical',
                        'width'           => '4px',
                        'backgroundColor' => '#E53935',
                        'cornerRadius'    => '2px',
                        'contents'        => [['type' => 'filler']]
                    ],
                    [
                        'type'  => 'text',
                        'text'  => $log,
                        'flex'  => 1,
                        'size'  => 'sm',
                        'color' => '#333333',
                        'wrap'  => true,
                    ]
                ]
            ];
        }

        $flexContent = [
            'type'   => 'bubble',
            'header' => [
                'type'            => 'box',
                'layout'          => 'vertical',
                'backgroundColor' => '#E53935', // 戰鬥紅主題色
                'paddingAll'      => '20px',
                'contents'        => [
                    [
                        'type'   => 'text',
                        'text'   => '戰鬥紀錄',
                        'weight' => 'bold',
                        'size'   => 'xl',
                        'color'  => '#ffffff',
                    ],
                    [
                        'type'  => 'text',
                        'text'  => 'Battle Log',
                        'size'  => 'sm',
                        'color' => '#ffffffcc'
                    ]
                ],
            ],
            'body'   => [
                'type'       => 'box',
                'layout'     => 'vertical',
                'paddingAll' => '20px',
                'contents'   => $logContents,
            ]
        ];

        $message = [
            'type'       => 'flex',
            'altText'    => '戰鬥紀錄',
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
}