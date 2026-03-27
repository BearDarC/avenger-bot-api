<?php

namespace App\Http\Service\Avenger;

use GuzzleHttp\Exception\GuzzleException;

class WelcomeService
{
    /**
     * @throws GuzzleException
     */
    public function welcome($lineEventsRequestData): void
    {
        $type = $lineEventsRequestData->getType();
        switch ($type)
        {
            case 'message':
                $this->messageTypeTextOrImage($lineEventsRequestData);
                break;
            case 'join':
            case 'leave':
            case 'follow':
            case 'unfollow':
                $this->commandJoinOrFollow($lineEventsRequestData);
                break;
        }
    }

    /**
     * @throws GuzzleException
     */
    public function messageTypeTextOrImage($lineEventsRequestData): void
    {
        $messageType = $lineEventsRequestData->getMessage()['type'];

        $commandService = new CommandService();
        switch ($messageType)
        {
            case 'text':
                $commandService->commandText($lineEventsRequestData);
                break;
            case 'image':
                $commandService->commandAddImage($lineEventsRequestData);
                break;
        }
    }

    public function commandJoinOrFollow($lineEventsRequestData): void
    {
        $commandService = new CommandService();
        $commandService->goJoinOrFollow($lineEventsRequestData);
    }
}