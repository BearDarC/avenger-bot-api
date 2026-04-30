<?php

namespace App\Http\Controllers;

use App\Jobs\ProcessLineWebhook;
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
            case 'Uefe30de3b397426776d7881f595de10a': // Avenger
                if (!empty($post['events']))
                {
                    // 將耗時任務丟進 Queue 佇列非同步處理，Controller 瞬間釋放
                    ProcessLineWebhook::dispatch($post["events"][0]);
                }
                break;
        }

        return response()->json("OK", 200);
    }

    public function info(): void
    {
        phpinfo();
    }
}
