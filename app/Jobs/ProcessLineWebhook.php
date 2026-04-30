<?php

namespace App\Jobs;

use App\Http\Entity\Avenger\LineEventsRequestEntity;
use App\Http\Service\Avenger\WelcomeService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;

class ProcessLineWebhook implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    protected $eventData;

    public function __construct($eventData)
    {
        $this->eventData = $eventData;
    }

    public function handle()
    {
        try
        {
            $lineEventsRequestEntity = new LineEventsRequestEntity();
            $lineEventsRequestData   = $lineEventsRequestEntity->fromArray($this->eventData);

            $welcomeService = new WelcomeService();
            $welcomeService->welcome($lineEventsRequestData);
        }
        catch (\Exception $e)
        {
            Log::error('Line Webhook Job 處理失敗: ' . $e->getMessage());
        }
    }
}