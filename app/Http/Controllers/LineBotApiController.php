<?php

namespace App\Http\Controllers;

use App\Http\Entity\Avenger\LineEventsRequestEntity;
use App\Http\Service\Avenger\WelcomeService;
use GuzzleHttp\Exception\GuzzleException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Routing\Controller as BaseController;

class LineBotApiController extends BaseController
{
    /**
     * @throws GuzzleException
     */
    public function webhook(Request $request)
    {
        $post = $request->all();
        Log::info(json_encode($post));

        switch ($post['destination'])
        {
            case 'Uefe30de3b397426776d7881f595de10a': // OmgCharlie
                if ($post['events'])
                {
                    $lineEventsRequestEntity = new LineEventsRequestEntity();
                    $lineEventsRequestData   = $lineEventsRequestEntity->fromArray($post["events"][0]);

                    $welcomeService = new WelcomeService();
                    $welcomeService->welcome($lineEventsRequestData);
                }
                break;
        }

        return response()->json("", 200);
    }

    public function info(): void
    {
        phpinfo();
    }
}
