<?php

namespace App\Http\Service\Avenger;

class WelcomeService
{
    public function welcome($lineEventsRequestData)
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

    public function messageTypeTextOrImage($lineEventsRequestData)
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

    public function commandJoinOrFollow($lineEventsRequestData)
    {
        $commandService = new CommandService();
        $commandService->goJoinOrFollow($lineEventsRequestData);
    }
}