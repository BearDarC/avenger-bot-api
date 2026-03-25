<?php

namespace App\Http\Service\Avenger;

use App\Models\Backend\TypoListModel;
use App\Models\Backend\TypoReplyModel;
use App\Models\Front\HeroModel;
use App\Models\Avenger\UserListModel;
use App\Models\Avenger\UserSelectHeroModel;
use App\Models\Avenger\HeroImageModel;
use App\Models\Avenger\UserBossAbilityModel;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class CommandService
{
    public $messageJoinOrFollow =
        '📜歡迎加入 - 復仇者聯盟' . "\r\n" .
        '📜請問喜歡哪位英雄' . "\r\n" .
        '📜請輸入他的號碼吧' . "\r\n" .
        '📜他將為您準備服務' . "\r\n" .
        '📜請輸入 \'選角 英雄編號\'' . "\r\n" .
        '📜選完後可用 \'?\' 查詢指令' . "\r\n";
    public $issue = [
        '?'    => [
            '🧾查英雄編號:' => '秀角',
            '🧾加英雄名單:' => '加角 英雄名字',
            '🧾換英雄服務:' => '選角 英雄編號',
            '🧾加英雄圖片:' => '加圖 英雄編號',
            '🧾抽英雄圖片:' => '抽 or 抽 英雄編號',
        ],
        '打王' => [
            '⚠開啟Boss戰:'    => '打王',
            '⚠Hero/Boss資訊:' => '資訊',
            '⚠打王指令:'      => '參照以下',
            '攻擊'            => '治療',
            '防禦'            => '大招',
        ],
    ];
    public $unchoice = [
        '⚠請選擇英雄，不然沒人可以服務您哦！',
        '⚠想要我服務您嗎，但我沒有這個服務！',
        '⚠系統將要準備關機了，請快點選擇！',
        '⚠你還不選啊，世界要末日了！',
    ];

    public $quickReply_1 = [
        '?'    => '❓',
        '打王' => '⚠',
        '忘記' => '❌',
        '秀角' => '🧾',
        '抽'   => '🗳',
    ];
    public $quickReply_2 = [
        '?'    => '❓',
        '抽'   => '🗳',
        '打王' => '⚠',
        '資訊' => '📜',
        '攻擊' => '🔪',
        '治療' => '💉',
        '防禦' => '🛡',
        '大招' => '💥',
    ];

    private $hero = [];

    public function __construct()
    {
        //英雄列表
        $tmp = HeroModel::all();
        foreach ($tmp as $v)
        {
            $this->hero[] = $v->id . '. ' . $v->name;
        }
        $this->hero = implode("\r\n", $this->hero);
    }


    public function getChannel($channel)
    {
        //使用者 or 群組
        switch ($channel['type'])
        {
            case 'user':
                $channel = $channel['userId'];
                break;
            case 'group':
                $channel = $channel['groupId'];
                break;
        }
        return $channel;
    }

    public function getHero($channel)
    {
        //英雄喊話
        $user_id   = UserListModel::where('userId', $channel)->value('id');
        $hero_id   = UserSelectHeroModel::where('user_id', $user_id)->value('hero_id');
        $hero_name = HeroModel::where('id', $hero_id)->value('name');
        return $hero_name ? ($hero_name . ':' . "\r\n") : '';
    }

    public function goJoinOrFollow($lineEventsRequestData)
    {
        //加機器人 or 刪機器人
        $type    = $lineEventsRequestData->getType();
        $channel = $this->getChannel($lineEventsRequestData->getSource());

        switch ($type)
        {
            case 'join':
            case 'follow':
                UserListModel::create([
                    'userId' => $channel,
                    'status' => 'UNCHOICE',
                ]);

                $text = $this->messageJoinOrFollow . $this->hero;
                $this->sendTextMsg($lineEventsRequestData, $text, $this->quickReply_1);
                break;
            case 'leave':
            case 'unfollow':
                $id = UserListModel::where('userId', $channel)->value('id');
                UserListModel::where('id', $id)->delete();
                UserSelectHeroModel::where('user_id', $id)->delete();
                break;
        }
    }

    public function commandText($lineEventsRequestData)
    {
        $channel      = $this->getChannel($lineEventsRequestData->getSource());
        $text         = $this->getHero($channel);
        $userMessage  = $lineEventsRequestData->getMessage()['text'];
        $messageArrry = explode(' ', $userMessage);

        $command = $messageArrry[0] ?? '';
        $content = $messageArrry[1] ?? '';

        if ($command == '錯字')
        {
            $typo        = explode('->', $content);
            $wrongText   = $typo[0];
            $correctText = $typo[1];
            $this->addTypoList($wrongText, $correctText);
            return;
        }

        $checkUserId = $lineEventsRequestData->getSource()['userId'];
        if ($checkUserId == 'U2795d85e0b067d443d2646d857a5cbc8')
        {
            $finalMessages = $this->commandCheckTextTypo($userMessage);

            $this->sendTextMsg($lineEventsRequestData, $finalMessages, [], true);
            return;
        }

        $status = UserListModel::where('userId', $channel)->value('status');
        if (($status == 'UNCHOICE' && $command == '選角') || $status)
        {
            $user_id = UserListModel::where('userId', $channel)->value('id');
            if (!in_array($status, ['UNCHOICE', 'ADDING']))
            {
                UserListModel::where('id', $user_id)->update(['status' => $status]);
                HeroImageModel::where('user_id', $user_id)->where('status', 'ADDING')->delete();
            }

            $battleService = new BattleService();

            switch ($command)
            {
                case '?':
                    $this->sendFlexMsg($lineEventsRequestData, $this->issue);
                    break;
                case '抽':
                    $data = HeroImageModel::query();
                    if (count($messageArrry) == 2 && is_numeric($command)) $data->where('hero_id', $content);
                    $url = $data->pluck('image', 'id')->toArray();
                    if (count($messageArrry) == 2 && is_numeric($command) && !$url)
                    {
                        $text .= '請輸入正確編號~';
                        $this->sendTextMsg($lineEventsRequestData, $text, $this->quickReply_1);
                        return;
                    }
                    if (count($messageArrry) > 2) return;
                    $key = array_rand($url);
                    $url = $url[$key];
                    UserSelectHeroModel::where('user_id', $user_id)->update(['image_id' => $key]);
                    $this->sendImgMsg($lineEventsRequestData, $url, $this->quickReply_1);
                    break;
                case '忘記':
                    if ($content) return;
                    $image_id = UserSelectHeroModel::where('user_id', $user_id)->value('image_id');
                    $img      = HeroImageModel::select('hero_id', 'image')->where('id', $image_id)->first();
                    $name     = HeroModel::where('id', $img->hero_id)->value('name');
                    $text     .= (strpos($text, $name, 0) === false) ? '他是誰... 我忘了~' : '我絕對不會忘記...自己的~';
                    HeroImageModel::where('id', $image_id)->delete();
                    Storage::delete($img->image . '.jpg');
                    $this->sendTextMsg($lineEventsRequestData, $text, $this->quickReply_1);
                    break;
                case '秀角':
                    $text .= $this->hero;
                    $this->sendTextMsg($lineEventsRequestData, $text, $this->quickReply_1);
                    break;
                case '加角':
                    if (!$content)
                    {
                        $text .= '請輸入英雄名字~';
                    }
                    else
                    {
                        $tmp  = HeroModel::where('name', $content)->first();
                        $text .= ($content . ($tmp ? '已在清單中~' : '已新增清單~'));
                        if (!$tmp) HeroModel::create(['name' => $content]);
                    }
                    $this->sendTextMsg($lineEventsRequestData, $text, $this->quickReply_1);
                    break;
                case '選角':
                    if (!$content)
                    {
                        $text .= '請輸入英雄編號~';
                    }
                    else
                    {
                        $name = HeroModel::where('id', $content)->value('name');
                        if (!$name)
                        {
                            $text .= '請輸入正確編號~';
                        }
                        else
                        {
                            $heroSelect = UserSelectHeroModel::where('user_id', $user_id)->first();
                            if (!$heroSelect)
                            {
                                UserSelectHeroModel::create(['user_id' => $user_id, 'hero_id' => $content]);
                            }
                            else
                            {
                                $heroSelect->update(['hero_id' => $content]);
                                UserBossAbilityModel::where('user_id', $user_id)->update(['hero_id' => $content]);
                            }
                            UserListModel::where('id', $user_id)->update(['status' => 'CHOICE']);
                            $text .= ($name . '即將為你服務~');
                        }
                    }
                    $this->sendTextMsg($lineEventsRequestData, $text, $this->quickReply_1);
                    break;
                case '加圖':
                    if (!$content)
                    {
                        $text .= '請輸入英雄編號~';
                    }
                    else
                    {
                        $name = HeroModel::where('id', $content)->value('name');
                        if ($status == 'ADDING')
                        {
                            HeroImageModel::where('user_id', $user_id)
                                ->where('status', 'ADDING')
                                ->update(['hero_id' => $content]);
                        }
                        else
                        {
                            UserListModel::where('id', $user_id)
                                ->update(['status' => 'ADDING']);
                            HeroImageModel::create([
                                'hero_id' => $content,
                                'user_id' => $user_id,
                                'status'  => 'ADDING',
                            ]);
                        }
                        $text .= ('請上傳' . $name . '圖~');
                    }
                    $this->sendTextMsg($lineEventsRequestData, $text, $this->quickReply_1);
                    break;
                case '打王':
                    if ($content) return;
                    $text = $battleService->startBattle($user_id, $text);
                    $this->sendTextMsg($lineEventsRequestData, $text, $this->quickReply_2);
                    break;
                case '資訊':
                    if ($content) return;
                    $text = $battleService->getInfo($user_id, $text);
                    $this->sendTextMsg($lineEventsRequestData, $text, $this->quickReply_2);
                    break;
                case '攻擊':
                case '治療':
                case '防禦':
                case '大招':
                    if ($content) return;
                    $text = $battleService->executeAction($command, $user_id, $text);
                    $this->sendTextMsg($lineEventsRequestData, $text, $this->quickReply_2);
                    break;
            }
        }
    }

    public function commandAddImage($lineEventsRequestData)
    {
        $channel        = $this->getChannel($lineEventsRequestData->getSource());
        $text           = $this->getHero($channel);
        $messageService = new MessageService();
        $content        = $messageService->getImageContent($lineEventsRequestData->getMessage()['id']);
        $user           = UserListModel::where('userId', $channel)->first();
        if ($user->status == 'ADDING')
        {
            $uuid = uniqid();
            Storage::put('/UploadPhoto/' . $uuid . '.jpg', $content);
            $md5   = md5_file(storage_path('app/UploadPhoto/') . $uuid . '.jpg');
            $exist = HeroImageModel::where('image', $md5)->count();
            if (!$exist)
            {
                Storage::move('/UploadPhoto/' . $uuid . '.jpg', '/UploadPhoto/' . $md5 . '.jpg');
                HeroImageModel::where('user_id', $user->id)
                    ->where('status', 'ADDING')
                    ->update(['image' => $md5, 'status' => 'ADDED']);
                UserListModel::where('id', $user->id)
                    ->update(['status' => 'CHOICE']);
                $hero_id = HeroImageModel::where('image', $md5)->value('hero_id');
                $name    = HeroModel::where('id', $hero_id)->value('name');
                $text    .= '圖已上傳~';
            }
            else
            {
                $text .= '圖已存在~';
            }
            Storage::delete('/UploadPhoto/' . $uuid . '.jpg');
            $this->sendTextMsg($lineEventsRequestData, $text, $this->quickReply_1);
        }
    }

    public function commandCheckTextTypo($userMessage)
    {
        $typoReplyMap   = TypoReplyModel::all();
        $typoMap        = TypoListModel::pluck('correct', 'wrong')->all();
        $messagesToSend = [];
        foreach ($typoMap as $wrong => $correct)
        {
            if (Str::contains($userMessage, $wrong))
            {
                $randomReply      = $typoReplyMap->random()->reply;
                $messagesToSend[] = "$randomReply $correct";
            }
        }

        return array_slice($messagesToSend, 0, 5);
    }

    public function addTypoList($wrongText, $correctText): void
    {
        $check = TypoListModel::getTypoByWrongText($wrongText);
        if (!$check)
        {
            TypoListModel::addTypo($wrongText, $correctText);
        }
    }

    public function sendTextMsg($msg, $text, $quickReply = [], $isQuote = false)
    {
        $messageService = new MessageService();
        $messageService->replyTextMsg($msg, $text, $quickReply, $isQuote);
    }

    public function sendImgMsg($msg, $url, $quickReply)
    {
        $messageService = new MessageService();
        $messageService->replyImgMsg($msg, $url, $quickReply);
    }

    public function sendFlexMsg($msg, $issue)
    {
        $messageService = new MessageService();
        $messageService->replyFlexMsg($msg, $issue);
    }
}