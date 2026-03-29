<?php

namespace App\Console\Commands;

use Discord\Discord;
use Discord\WebSockets\Event;
use Discord\WebSockets\Intents;
use Discord\Builders\MessageBuilder;
use Discord\Parts\Interactions\Interaction;
use Illuminate\Console\Command;
use App\Http\Entity\Avenger\DiscordRequestEntity;
use App\Http\Service\Avenger\CommandService;
use Illuminate\Support\Facades\Log;

class DiscordBotRun extends Command
{
    public static array $interactionContexts = [];

    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'discord:run';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Run the Discord bot';

    /**
     * Execute the console command.
     *
     * @return int
     */
    public function handle()
    {
        $this->info("Starting Discord Bot...");

        try
        {
            $discord = new Discord([
                'token'   => env('DISCORD_BOT_TOKEN'),
                'intents' => Intents::getDefaultIntents() | Intents::MESSAGE_CONTENT, // 加上讀取訊息內容的權限
                'logger'  => new \Monolog\Logger('DiscordPHP', [
                    new \Monolog\Handler\StreamHandler('php://stdout'),
                ]),
            ]);

            $discord->on('ready', function (Discord $discord) {
                $this->info("Bot is ready!");

                // 監聽訊息事件
                $discord->on(Event::MESSAGE_CREATE, function ($message, Discord $discord) {
                    // 忽略機器人自己發的訊息
                    if ($message->author->bot)
                    {
                        return;
                    }

                    // 如果訊息包含圖片附件，導向加圖處理邏輯
                    if ($message->attachments->count() > 0)
                    {
                        $requestEntity  = DiscordRequestEntity::fromMessage($message);
                        $commandService = new CommandService('discord', $discord);
                        $commandService->commandAddImage($requestEntity);
                        return;
                    }

                    $this->line("Received message from {$message->author->username}: {$message->content}");

                    // 將 Discord 訊息包裝成我們的 Entity，並交給 CommandService 處理
                    $requestEntity  = DiscordRequestEntity::fromMessage($message);
                    $commandService = new CommandService('discord', $discord);
                    $commandService->commandText($requestEntity);
                });

                // 全域的互動事件監聽器 (處理按鈕、選單等)
                $discord->on(Event::INTERACTION_CREATE, function (Interaction $interaction, Discord $discord) {
                    $customId = $interaction->data->custom_id;

                    // 處理下拉式選單
                    if (
                        $interaction->type === 3 && // 3 代表這是 UI 元件的互動 (MESSAGE_COMPONENT)
                        $interaction->data->component_type === 3 && // 3 代表這是下拉式選單 (SELECT_MENU)
                        str_starts_with($customId, 'hero_select_') &&
                        isset(self::$interactionContexts[$customId])
                    )
                    {
                        // 從暫存區取出對應的資料
                        $context         = self::$interactionContexts[$customId];
                        $originalMessage = $context['original_message'];

                        // 確保是同一個使用者在操作
                        if ($interaction->member->user->id !== $originalMessage->author->id)
                        {
                            $interaction->respondWithMessage(
                                MessageBuilder::new()->setContent('❌ 你不能操作不屬於你的選單！')->setEphemeral(true)
                            );
                            return;
                        }

                        // 回應互動，避免 Discord 顯示「此互動失敗」
                        $interaction->acknowledge();

                        // 取得被選擇的選項值
                        $selectedValue = $interaction->data->values[0];

                        // 重新呼叫 CommandService 來處理後續指令
                        $commandService       = new CommandService('discord', $discord);
                        $fakeMessage          = clone $originalMessage;
                        $fakeMessage->content = $selectedValue;
                        $requestEntity        = DiscordRequestEntity::fromMessage($fakeMessage);
                        $commandService->commandText($requestEntity);

                        // 清理已使用過的暫存資料，避免記憶體洩漏
                        unset(self::$interactionContexts[$customId]);
                        return;
                    }

                    // 處理按鈕點擊
                    if ($interaction->type === 3 && $interaction->data->component_type === 2) // 2 代表這是按鈕 (BUTTON)
                    {
                        // 回應互動，避免 Discord 顯示「此互動失敗」
                        $interaction->acknowledge();

                        // 取得觸發互動的使用者
                        $originalMessage         = $interaction->message;
                        $originalMessage->author = $interaction->member->user;

                        // 重新呼叫 CommandService 來處理後續指令
                        $commandService       = new CommandService('discord', $discord);
                        $fakeMessage          = clone $originalMessage;
                        $fakeMessage->content = $customId; // 指令就是按鈕的 custom_id
                        $requestEntity        = DiscordRequestEntity::fromMessage($fakeMessage);
                        $commandService->commandText($requestEntity);
                        return;
                    }
                });
            });

            $discord->run();
        }
        catch (\Exception $e)
        {
            $this->error("An error occurred: " . $e->getMessage());
            Log::error($e);
            return Command::FAILURE;
        }

        return Command::SUCCESS;
    }
}