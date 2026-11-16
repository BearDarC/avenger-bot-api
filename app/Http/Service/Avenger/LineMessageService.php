<?php

namespace App\Http\Service\Avenger;

use GuzzleHttp\Client;
use GuzzleHttp\Exception\GuzzleException;
use Illuminate\Support\Facades\Log;

class LineMessageService implements MessageSenderInterface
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
     * 取得 LINE 使用者或群組的顯示名稱
     */
    public function getProfile(string $id, ?string $sourceId = null): ?string
    {
        try
        {
            if (str_starts_with($id, 'U'))
            {
                // 取得個人名稱
                $endpoint = 'https://api.line.me/v2/bot/profile/' . $id;

                if ($sourceId)
                {
                    if (str_starts_with($sourceId, 'C'))
                    {
                        $endpoint = 'https://api.line.me/v2/bot/group/' . $sourceId . '/member/' . $id;
                    }
                    elseif (str_starts_with($sourceId, 'R'))
                    {
                        $endpoint = 'https://api.line.me/v2/bot/room/' . $sourceId . '/member/' . $id;
                    }
                }

                $response = $this->client->request(
                    'GET',
                    $endpoint,
                    ['headers' => $this->headers]
                );
                if ($response->getStatusCode() == 200)
                {
                    return json_decode($response->getBody()->getContents(), true)['displayName'] ?? null;
                }
            }
            elseif (str_starts_with($id, 'C'))
            {
                // 取得群組名稱
                $response = $this->client->request(
                    'GET',
                    'https://api.line.me/v2/bot/group/' . $id . '/summary',
                    ['headers' => $this->headers]
                );
                if ($response->getStatusCode() == 200)
                {
                    return json_decode($response->getBody()->getContents(), true)['groupName'] ?? null;
                }
            }
        }
        catch (\Exception $e)
        {
            Log::channel('line')->warning('無法取得 LINE 名稱: ' . $id . ' - ' . $e->getMessage());
        }

        return null;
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

            if ($isQuote) {
                $quoteToken = is_string($isQuote) ? $isQuote : ($msg->getMessage()['quoteToken'] ?? '');
                if (!empty($quoteToken)) {
                    $body['messages'][$k]['quoteToken'] = $quoteToken;
                }
            }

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
        $title      = ($category === '?') ? '基本指令' : '打王指令';
        $subtitle   = 'Commands Info';
        $themeColor = ($category === '?') ? '#009688' : '#FF9800'; // Teal & Orange 主題色

        $commandRows = [];
        // 統一使用可點擊的清單風格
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
                        'type'  => 'text',
                        'text'  => '請點擊上方指令即可操作',
                        'align' => 'center',
                        'size'  => 'sm',
                        'color' => '#888888',
                        'wrap'  => true,
                    ],
                ],
            ],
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
        if ($characterData['health_max'] <= 0 || $characterData['health_current'] <= 0) {
            $healthPercentage = 0;
        } elseif ($characterData['health_current'] >= $characterData['health_max']) {
            $healthPercentage = 100;
        } else {
            $healthPercentage = max(1, min(99, (int) floor(($characterData['health_current'] / $characterData['health_max']) * 100)));
        }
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
        $log = str_replace(
            ['發動攻擊 ', '爆氣攻擊 ', '咆哮攻擊 '],
            ["發動攻擊\n", "爆氣攻擊\n", "咆哮攻擊\n"],
            $log
        );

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
    public function replyToastFlexMsg($msg, $text, array $quickReply, string $themeColor, bool $isQuote = false, string $altText = '系統通知', ?string $quoteText = null): void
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

        // LINE API 限制：Flex Message 不支援 quoteToken。
        // 解決方案：如果需要引用，先在訊息陣列最前方加入一則帶有 quoteToken 的純文字訊息。
        if ($isQuote && isset($msg->getMessage()['quoteToken']))
        {
            // 如果有提供獨立的引用文字就使用它，否則使用 altText 加上箭頭作為備用
            $textForQuote = $quoteText ?? $altText;
            $messages[]   = [
                'type'       => 'text',
                'text'       => $textForQuote,
                'quoteToken' => $msg->getMessage()['quoteToken']
            ];
        }

        $cnt = count($text);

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

    /**
     * 回覆 Buttons Template Message
     * @param mixed $lineEventsRequestData
     * @param string $altText 替代文字 (用於手機通知欄)
     * @param string|null $title 標題
     * @param string $text 訊息文字
     * @param array $actions 按鈕
     * @param bool $isQuote 是否引用
     * @param string|null $thumbnailImageUrl 縮圖 URL
     * @throws GuzzleException
     */
    public function replyButtonsTemplateMsg($lineEventsRequestData, string $altText, ?string $title, string $text, array $actions = [], bool $isQuote = false, ?string $thumbnailImageUrl = null): void
    {
        // 按鈕樣板訊息規定至少要有一個按鈕，如果外部沒傳入，就給一個預設的「了解」按鈕
        if (empty($actions))
        {
            $actions = [
                [
                    'type'  => 'message',
                    'label' => '了解',
                    'text'  => '了解',
                ],
            ];
        }

        $template = [
            'type'    => 'buttons',
            'text'    => mb_substr($text, 0, 160), // API 限制：內文最多 160 字
            'actions' => $actions,
        ];

        if ($title) $template['title'] = mb_substr($title, 0, 40); // API 限制：標題最多 40 字
        if ($thumbnailImageUrl) $template['thumbnailImageUrl'] = $thumbnailImageUrl;

        $message = [
            'type'     => 'template',
            'altText'  => $altText,
            'template' => $template,
        ];

        $messagesToSend = [];

        // LINE API 限制：Template Message 也不支援 quoteToken。
        // 同樣採用複合式回覆：先回覆純文字以觸發引用，再緊接著顯示樣板卡片。
        if ($isQuote && isset($lineEventsRequestData->getMessage()['quoteToken']))
        {
            $messagesToSend[] = [
                'type'       => 'text',
                'text'       => '👉 ' . $altText,
                'quoteToken' => $lineEventsRequestData->getMessage()['quoteToken']
            ];
        }

        $messagesToSend[] = $message;

        $body = [
            'replyToken' => $lineEventsRequestData->getReplyToken(),
            'messages'   => $messagesToSend,
        ];

        $this->client->request('POST', ($this->address . '/reply'), [
            'headers' => $this->headers,
            'body'    => json_encode($body)
        ]);
    }

    /**
     * 回覆錯字排行榜 Flex Message
     * @throws GuzzleException
     */
    public function replyTypoLeaderboardFlexMsg($msg, $leaders, string $timeLabel = '本週'): void
    {
        $themeColor = '#FF9800'; // 橘色主題
        $rows       = [];

        $medals = ['🥇', '🥈', '🥉', '4️⃣', '5️⃣'];

        foreach ($leaders as $index => $leader)
        {
            $medal = $medals[$index] ?? '🏅';
            $name  = $leader->user->name ?? '未知英雄';
            $count = $leader->total;

            $rows[] = [
                'type'     => 'box',
                'layout'   => 'baseline',
                'spacing'  => 'sm',
                'contents' => [
                    [
                        'type' => 'text',
                        'text' => $medal,
                        'flex' => 1,
                        'size' => 'md',
                    ],
                    [
                        'type'   => 'text',
                        'text'   => $name,
                        'flex'   => 5,
                        'size'   => 'md',
                        'weight' => 'bold',
                        'color'  => '#333333',
                    ],
                    [
                        'type'   => 'text',
                        'text'   => $count . ' 次',
                        'flex'   => 3,
                        'size'   => 'sm',
                        'color'  => '#E53935',
                        'align'  => 'end',
                        'weight' => 'bold',
                    ]
                ]
            ];
        }

        if (empty($rows))
        {
            $rows[] = [
                'type'  => 'text',
                'text'  => "{$timeLabel}還沒有人打錯字哦！繼續保持！",
                'size'  => 'sm',
                'color' => '#888888',
                'align' => 'center'
            ];
        }

        $flexContent = $this->buildStatsBubble("🏆 {$timeLabel}錯字排行榜", "Top 5 Typo Kings ({$timeLabel})", $themeColor, $rows);

        $message = [
            'type'     => 'flex',
            'altText'  => '錯字排行榜',
            'contents' => $flexContent,
        ];

        $this->client->request('POST', ($this->address . '/reply'), [
            'headers' => $this->headers,
            'body'    => json_encode(['replyToken' => $msg->getReplyToken(), 'messages' => [$message]])
        ]);
    }

    /**
     * 回覆個人錯字統計 Flex Message
     * @throws GuzzleException
     */
    public function replyPersonalTypoFlexMsg($msg, $userName, $typos, string $timeLabel = '本週'): void
    {
        $themeColor = '#009688'; // 藍綠色主題
        $rows       = [];

        foreach ($typos as $typo)
        {
            $wrongText   = $typo->typo->wrong ?? '未知錯字';
            $correctText = $typo->typo->correct ?? '?';
            $count       = $typo->total;

            $rows[] = [
                'type'     => 'box',
                'layout'   => 'baseline',
                'spacing'  => 'sm',
                'contents' => [
                    [
                        'type'  => 'text',
                        'text'  => '• ' . $wrongText,
                        'flex'  => 5,
                        'size'  => 'md',
                        'color' => '#333333',
                    ],
                    [
                        'type'  => 'text',
                        'text'  => '👉 ' . $correctText,
                        'flex'  => 4,
                        'size'  => 'sm',
                        'color' => '#00B900',
                    ],
                    [
                        'type'   => 'text',
                        'text'   => $count . ' 次',
                        'flex'   => 2,
                        'size'   => 'sm',
                        'color'  => '#E53935',
                        'align'  => 'end',
                        'weight' => 'bold',
                    ]
                ]
            ];
        }

        if (empty($rows))
        {
            $rows[] = [
                'type'  => 'text',
                'text'  => "太完美了！你{$timeLabel}沒有任何錯字紀錄！",
                'size'  => 'sm',
                'color' => '#888888',
                'align' => 'center'
            ];
        }

        $flexContent = $this->buildStatsBubble("{$userName} {$timeLabel}錯字紀錄", "Personal Typo Stats ({$timeLabel})", $themeColor, $rows);

        $message = [
            'type'     => 'flex',
            'altText'  => "{$userName} 的錯字紀錄",
            'contents' => $flexContent,
        ];

        $this->client->request('POST', ($this->address . '/reply'), [
            'headers' => $this->headers,
            'body'    => json_encode(['replyToken' => $msg->getReplyToken(), 'messages' => [$message]])
        ]);
    }

    /**
     * 回覆熱門易錯字排行榜 Flex Message
     * @throws GuzzleException
     */
    public function replyTopTyposFlexMsg($msg, $typos, string $timeLabel = '本週'): void
    {
        $themeColor = '#9C27B0'; // 紫色主題 (與其他排行榜區分)
        $rows       = [];

        $medals = ['🥇', '🥈', '🥉', '4️⃣', '5️⃣'];

        foreach ($typos as $index => $typo)
        {
            $medal       = $medals[$index] ?? '🏅';
            $wrongText   = $typo->typo->wrong ?? '未知錯字';
            $correctText = $typo->typo->correct ?? '?';
            $count       = $typo->total;

            $rows[] = [
                'type'     => 'box',
                'layout'   => 'baseline',
                'spacing'  => 'sm',
                'contents' => [
                    [
                        'type' => 'text',
                        'text' => $medal,
                        'flex' => 1,
                        'size' => 'md',
                    ],
                    [
                        'type'   => 'text',
                        'text'   => $wrongText . ' 👉 ' . $correctText,
                        'flex'   => 6,
                        'size'   => 'sm',
                        'weight' => 'bold',
                        'color'  => '#333333',
                    ],
                    [
                        'type'   => 'text',
                        'text'   => $count . ' 次',
                        'flex'   => 2,
                        'size'   => 'sm',
                        'color'  => '#E53935',
                        'align'  => 'end',
                        'weight' => 'bold',
                    ]
                ]
            ];
        }

        if (empty($rows))
        {
            $rows[] = [
                'type'  => 'text',
                'text'  => "{$timeLabel}還沒有任何錯字紀錄！",
                'size'  => 'sm',
                'color' => '#888888',
                'align' => 'center'
            ];
        }

        $flexContent = $this->buildStatsBubble("🔥 {$timeLabel}熱門易錯字", "Top 5 Typos ({$timeLabel})", $themeColor, $rows);

        $message = [
            'type'     => 'flex',
            'altText'  => '熱門易錯字排行',
            'contents' => $flexContent,
        ];

        $this->client->request('POST', ($this->address . '/reply'), [
            'headers' => $this->headers,
            'body'    => json_encode(['replyToken' => $msg->getReplyToken(), 'messages' => [$message]])
        ]);
    }

    /**
     * 共用的統計卡片產生器
     */
    private function buildStatsBubble(string $title, string $subtitle, string $themeColor, array $rows): array
    {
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
                        'size'   => 'lg',
                        'color'  => '#ffffff',
                    ],
                    [
                        'type'  => 'text',
                        'text'  => $subtitle,
                        'size'  => 'xs',
                        'color' => '#ffffffcc'
                    ]
                ],
            ],
            'body'   => [
                'type'       => 'box',
                'layout'     => 'vertical',
                'spacing'    => 'md',
                'paddingAll' => '20px',
                'contents'   => $rows,
            ]
        ];
    }
}