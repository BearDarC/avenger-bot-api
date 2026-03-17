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
        $this->client    = new Client();
        $this->headers   = [
            'Content-Type'  => 'application/json',
            'Authorization' => 'Bearer ' . env('LINEBOT_CHARLIE_CHANNEL_ACCESS_TOKEN'),
        ];
        $this->address      = env('LINEBOT_ADDRESS');
        $this->photoAddress = env('LINEBOT_CONTENT_ADDRESS');
        $this->photoPath    = env('APP_PHOTO_PATH');
    }

    public function replyTextMsg($msg, $text, $quickReply)
    {
        $quoteToken = $msg->getMessage()['quoteToken'] ?? '';

        $body['replyToken'] = $msg->getReplyToken();
        if (!is_array($text)) $text = [$text];
        $cnt = count($text);
        foreach ($text as $k => $v)
        {
            $body['messages'][$k] = [
                'type' => 'text',
                'text' => $v,
            ];

            if ($quoteToken) $body['messages'][$k]['quoteToken'] = $quoteToken;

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
        $data = [];
        foreach ($issue as $k => $v)
        {
            $tmp = [];
            foreach ($v as $k1 => $v1)
            {
                $tmp[] = [
                    'type'     => 'box',
                    'layout'   => 'baseline',
                    'spacing'  => 'xs',
                    'contents' => [
                        [
                            'type' => 'text',
                            'text' => $k1,
                        ],
                        [
                            'type' => 'text',
                            'text' => $v1,
                        ],
                    ],
                ];
            }
            $data[] = [
                'type'   => 'bubble',
                'header' => [
                    'type'            => 'box',
                    'layout'          => 'horizontal',
                    'height'          => '60px',
                    'backgroundColor' => '#FF9224',
                    'alignItems'      => 'center',
                    'contents'        => [
                        [
                            'type'   => 'text',
                            'text'   => $k == '?' ? '基本指令說明' : '打王指令說明',
                            'weight' => 'bold',
                            'size'   => 'md',
                            'color'  => '#ffffff',
                        ],
                    ],
                ],
                'body'   => [
                    'type'     => 'box',
                    'layout'   => 'vertical',
                    'contents' => [
                        [
                            'type'     => 'box',
                            'layout'   => 'vertical',
                            'margin'   => 'xs',
                            'spacing'  => 'xs',
                            'contents' => $tmp,
                        ],
                    ],
                ],
                'footer' => [
                    'type'     => 'box',
                    'layout'   => 'vertical',
                    'spacing'  => 'xs',
                    'contents' => [
                        [
                            'type'   => 'button',
                            'style'  => 'primary',
                            'height' => 'xs',
                            'color'  => '#FFBB77',
                            'action' => [
                                'type'  => 'message',
                                'label' => $k == '?' ? '抽' : $k,
                                'text'  => $k == '?' ? '抽' : $k,
                            ],
                        ],
                    ],
                ],
            ];
        }
        $body['replyToken'] = $msg->getReplyToken();
        $body['messages']   = [
            [
                'type'     => 'flex',
                'altText'  => '指令說明',
                'contents' => [
                    'type'     => 'carousel',
                    'contents' => $data,
                ],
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

    public function getImageContent($msg_id)
    {
        $result = $this->client->request(
            'GET',
            ($this->photoAddress . '/' . $msg_id . '/content'),
            ['headers' => $this->headers]
        );

        if ($result->getStatusCode() == 200) return $result->getBody();
    }
}