<?php

namespace App\Http\Service\Avenger;

use App\Http\Entity\Avenger\BotRequestInterface;
use GuzzleHttp\Exception\GuzzleException;

class WelcomeService
{
    private string $platform;

    public function __construct(string $platform = 'line')
    {
        $this->platform = $platform;
    }

    /**
     * @throws GuzzleException
     */
    public function welcome(BotRequestInterface $requestData): void
    {
        $type = $requestData->getType();
        switch ($type) {
            case 'message':
                $this->messageTypeTextOrImage($requestData);
                break;
            case 'join':
            case 'leave':
            case 'follow':
            case 'unfollow':
                $this->commandJoinOrFollow($requestData);
                break;
        }
    }

    /**
     * @throws GuzzleException
     */
    public function messageTypeTextOrImage(BotRequestInterface $requestData): void
    {
        $messageType = $requestData->getMessage()['type'] ?? null;

        $commandService = new CommandService($this->platform);
        switch ($messageType) {
            case 'text':
                $commandService->commandText($requestData);
                break;
            case 'image':
                $commandService->commandAddImage($requestData);
                break;
        }
    }

    public function commandJoinOrFollow(BotRequestInterface $requestData): void
    {
        $commandService = new CommandService($this->platform);
        $commandService->goJoinOrFollow($requestData);
    }
}
