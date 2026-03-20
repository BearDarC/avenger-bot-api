<?php

namespace App\Http\Service\Avenger;

use App\Models\Backend\TypoListModel;
use Illuminate\Support\Facades\DB;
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
        $tmp = DB::table('bot_hero_list')->get();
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
        $user_id   = DB::table('bot_user_list')->where('userId', $channel)->value('id');
        $hero_id   = DB::table('bot_user_select_hero')->where('user_id', $user_id)->value('hero_id');
        $hero_name = DB::table('bot_hero_list')->where('id', $hero_id)->value('name');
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
                DB::table('bot_user_list')->insert([
                    'userId' => $channel,
                    'status' => 'UNCHOICE',
                ]);

                $text = $this->messageJoinOrFollow . $this->hero;
                $this->sendTextMsg($lineEventsRequestData, $text, $this->quickReply_1);
                break;
            case 'leave':
            case 'unfollow':
                $id = DB::table('bot_user_list')->where('userId', $channel)->value('id');
                DB::table('bot_user_list')->where('id', $id)->delete();
                DB::table('bot_user_select_hero')->where('user_id', $id)->delete();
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

            $this->sendTextMsg($lineEventsRequestData, $finalMessages);
            return;
        }

        $status = DB::table('bot_user_list')->where('userId', $channel)->value('status');
        if (($status == 'UNCHOICE' && $command == '選角') || $status)
        {
            $user_id = DB::table('bot_user_list')->where('userId', $channel)->value('id');
            if (!in_array($status, ['UNCHOICE', 'ADDING']))
            {
                DB::table('bot_user_list')->where('id', $user_id)->update(['status' => $status]);
                DB::table('bot_hero_image')->where('user_id', $user_id)->where('status', 'ADDING')->delete();
            }
            switch ($command)
            {
                case '?':
                    $this->sendFlexMsg($lineEventsRequestData, $this->issue);
                    break;
                case '抽':
                    $data = DB::table('bot_hero_image');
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
                    DB::table('bot_user_select_hero')->where('user_id', $user_id)->update(['image_id' => $key]);
                    $this->sendImgMsg($lineEventsRequestData, $url, $this->quickReply_1);
                    break;
                case '忘記':
                    if ($content) return;
                    $image_id = DB::table('bot_user_select_hero')->where('user_id', $user_id)->value('image_id');
                    $img      = DB::table('bot_hero_image')->select('hero_id', 'image')->where('id', $image_id)->first();
                    $name     = DB::table('bot_hero_list')->where('id', $img->hero_id)->value('name');
                    $text     .= (strpos($text, $name, 0) === false) ? '他是誰... 我忘了~' : '我絕對不會忘記...自己的~';
                    DB::table('bot_hero_image')->where('id', $image_id)->delete();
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
                        $tmp  = DB::table('bot_hero_list')->where('name', $content)->first();
                        $text .= ($content . ($tmp ? '已在清單中~' : '已新增清單~'));
                        if (!$tmp) DB::table('bot_hero_list')->insert(['name' => $content]);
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
                        $name = DB::table('bot_hero_list')->where('id', $content)->value('name');
                        if (!$name)
                        {
                            $text .= '請輸入正確編號~';
                        }
                        else
                        {
                            $id = DB::table('bot_user_select_hero')->where('user_id', $user_id)->first();
                            $db = DB::table('bot_user_select_hero');
                            if (!$id)
                            {
                                $db->insert(['user_id' => $user_id, 'hero_id' => $content]);
                            }
                            else
                            {
                                $db->where('user_id', $user_id)->update(['hero_id' => $content]);
                                DB::table('bot_user_select_boss_ability')->where('user_id', $user_id)->update(['hero_id' => $content]);
                            }
                            DB::table('bot_user_list')->where('id', $user_id)->update(['status' => 'CHOICE']);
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
                        $name = DB::table('bot_hero_list')->where('id', $content)->value('name');
                        if ($status == 'ADDING')
                        {
                            DB::table('bot_hero_image')
                                ->where('user_id', $user_id)
                                ->where('status', 'ADDING')
                                ->update(['hero_id' => $content]);
                        }
                        else
                        {
                            DB::table('bot_user_list')
                                ->where('id', $user_id)
                                ->update(['status' => 'ADDING']);
                            DB::table('bot_hero_image')->insert([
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
                    $info_user_boss = DB::table('bot_user_select_boss_ability')->where('user_id', $user_id)->first();
                    $boss_name      = DB::table('bot_boss_list')->where('id', 1)->value('name');
                    if (!$info_user_boss)
                    {
                        $Hero_base = DB::table('bot_hero_level')->where('id', 1)->first();
                        $boss_base = DB::table('bot_boss_level')->where('id', 1)->first();
                        DB::table('bot_user_select_boss_ability')->insert([
                            'user_id'         => $user_id,
                            'hero_id'         => \DB::table('bot_user_select_hero')->where('user_id', $user_id)->value('hero_id'),
                            'boss_id'         => 1,
                            'hero_level_id'   => 1,
                            'hero_health'     => $Hero_base->health,
                            'hero_exp'        => 0,
                            'boss_level_id'   => 1,
                            'boss_health'     => $boss_base->health,
                            'boss_exp'        => $boss_base->exp,
                            'boss_kill_count' => 0,
                            'hero_action'     => '',
                            'boss_action'     => 'DAZE',
                        ]);
                        DB::table('bot_user_list')->where('id', $user_id)->update(['status' => 'BATTLE']);
                        $info_user_boss = DB::table('bot_user_select_boss_ability')->where('user_id', $user_id)->first();
                        $text           = [
                            $text . '邪惡來臨！',
                            'Boss: ' . $boss_name . "\r\n" . 'Level: ' . 1 . "\r\n" . 'Health: ' . $boss_base->health . '/' . $boss_base->health . "\r\n" . 'Rage: ' . $info_user_boss->boss_rage,
                        ];
                    }
                    else
                    {
                        if ($info_user_boss->boss_action == 'DEATH' && $info_user_boss->boss_health == 0)
                        {
                            $boss_base = DB::table('bot_boss_level')->where('id', ($info_user_boss->boss_level_id + 1))->first();
                            DB::table('bot_user_select_boss_ability')->where('user_id', $user_id)->update([
                                'boss_level_id'   => $boss_base->id,
                                'boss_health'     => $boss_base->health,
                                'boss_exp'        => $boss_base->exp,
                                'boss_kill_count' => $info_user_boss->boss_kill_count + 1,
                                'boss_action'     => 'DAZE',
                            ]);

                            $text = [
                                $text . '邪惡來臨！',
                                'Boss: ' . $boss_name . "\r\n" . 'Level: ' . $boss_base->id . "\r\n" . 'Health: ' . $boss_base->health . '/' . $boss_base->health . "\r\n" . 'Rage: ' . $info_user_boss->boss_rage,
                            ];
                        }
                        else
                        {
                            $text .= '邪惡已降臨！';
                        }
                    }
                    $this->sendTextMsg($lineEventsRequestData, $text, $this->quickReply_2);
                    break;
                case '資訊':
                    if ($content) return;
                    $info_user_boss = DB::table('bot_user_select_boss_ability')->where('user_id', $user_id)->first();
                    $boss_name      = DB::table('bot_boss_list')->where('id', 1)->value('name');
                    if ($info_user_boss)
                    {
                        $base_hero = DB::table('bot_hero_level')->where('id', $info_user_boss->hero_level_id)->value('health');
                        $base_boss = DB::table('bot_boss_level')->where('id', $info_user_boss->boss_level_id)->value('health');
                        $text      .=
                            ('Boss: ' . $boss_name . "\r\n" . 'Level: ' . $info_user_boss->boss_level_id . "\r\n" . 'Health: ' . $info_user_boss->boss_health . '/' . $base_boss . "\r\n" . 'Rage: ' . $info_user_boss->boss_rage) . "\r\n" . "\r\n" .
                            ('Hero: ' . (explode(':', $text)[0]) . "\r\n" . 'Level: ' . $info_user_boss->hero_level_id . "\r\n" . 'Health: ' . $info_user_boss->hero_health . '/' . $base_hero . "\r\n" . 'Rage: ' . $info_user_boss->hero_rage
                            ) . "\r\n";
                    }
                    else
                    {
                        $text .= '請先開始戰鬥';
                    }
                    $this->sendTextMsg($lineEventsRequestData, $text, $this->quickReply_2);
                    break;
                case '攻擊':
                case '治療':
                case '防禦':
                case '大招':
                    if ($content) return;
                    $boss_action = DB::table('bot_user_select_boss_ability')->where('user_id', $user_id)->value('boss_action');
                    if ($boss_action && ($boss_action != 'DEATH'))
                    {
                        //BATTLE準備
                        DB::table('bot_user_list')->where('id', $user_id)->update(['status' => 'BATTLE']);
                        $info_user_boss = DB::table('bot_user_select_boss_ability')->where('user_id', $user_id)->first();
                        $hero_base      = DB::table('bot_hero_level')->where('id', $info_user_boss->hero_level_id)->first();
                        $boss_base      = DB::table('bot_boss_level')->where('id', $info_user_boss->boss_level_id)->first();
                        $hero_name      = explode(':', $text)[0];
                        $boss_name      = DB::table('bot_boss_list')->where('id', 1)->value('name');

                        //格檔 閃避 破防 爆擊 1%機率
                        $one_percent                           = range(1, 100);
                        $one_percent                           = array_fill_keys($one_percent, 0);
                        $one_percent[array_rand($one_percent)] = 1;

                        $a = $one_percent[array_rand($one_percent)];
                        $b = $one_percent[array_rand($one_percent)];
                        $c = $one_percent[array_rand($one_percent)];
                        $d = 100 - $a - $b - $c;

                        //HERO/BOSS 格檔 閃避 破防 1%機率
                        $boss_passive = ['BLOCK', 'DODAG', 'IGNORE', 'DAZE'];
                        $bp_rand      = [$a, $b, $c, $d];
                        $bp_step      = [];
                        foreach ($boss_passive as $k => $v)
                        {
                            $tmp     = array_fill_keys(range(0, $bp_rand[$k]), $v);
                            $bp_step = array_merge($bp_step, $tmp);
                        }
                        $boss_passive = $bp_step[array_rand($bp_step)];

                        //英雄行動
                        $hero_act_dmg       = 0;
                        $hero_act_health    = 0;
                        $hero_act_rage      = 0;
                        $hero_update_health = 0;
                        $hero_action        = '';
                        $boss_act_rage      = 0;
                        $tmp_damage         = $hero_base->attack + rand(0, 5); //英雄傷害
                        $text               = [];
                        switch ($command)
                        {
                            case '攻擊':
                                switch ($boss_passive)
                                { //BOSS判定
                                    case 'BLOCK': //(英雄傷害 * 爆擊機率判定) - (BOSS防禦 * 判定BOSS格擋成功減傷)
                                        $hero_act_dmg = floor(($tmp_damage * ($one_percent[array_rand($one_percent)] ? 1.5 : 1)) - ($boss_base->defense * (1 + (rand(10, 30) / 100))));
                                        break;
                                    case 'DODAG': //閃躲直接閃避傷害
                                        $hero_act_dmg = $tmp_damage * 0;
                                        break;
                                    case 'IGNORE': //(英雄傷害 * 爆擊機率判定) - (BOSS防禦 * 判定BOSS破防成功無視防禦)
                                        $hero_act_dmg = floor(($tmp_damage * ($one_percent[array_rand($one_percent)] ? 1.5 : 1)) - ($boss_base->defense * 0));
                                        break;
                                    case 'DAZE':  //(英雄傷害 * 爆擊機率判定) - BOSS防禦
                                        $hero_act_dmg = floor(($tmp_damage * ($one_percent[array_rand($one_percent)] ? 1.5 : 1)) - $boss_base->defense);
                                        break;
                                }
                                $text[]        = ($hero_name . '發動攻擊 ' . $boss_name) . ($hero_act_dmg ? ('受到' . $hero_act_dmg . '點傷害') : '閃避攻擊');
                                $hero_act_rage = $hero_act_dmg ? $info_user_boss->hero_rage + rand(0, 10) : $info_user_boss->hero_rage;
                                $boss_act_rage = $hero_act_dmg ? $info_user_boss->boss_rage + rand(1, 10) : $info_user_boss->boss_rage;
                                $hero_action   = 'ATTACK';
                                break;
                            case '大招':
                                if ($info_user_boss->hero_rage == 100)
                                {
                                    $tmp_damage = floor($tmp_damage * (rand(15, 20) / 10));
                                    switch ($boss_passive)
                                    { //BOSS判定
                                        case 'BLOCK': //(英雄傷害 * 爆擊機率判定) - (BOSS防禦 * 判定BOSS格擋成功減傷)
                                            $hero_act_dmg = floor(($tmp_damage * ($one_percent[array_rand($one_percent)] ? 1.5 : 1)) - ($boss_base->defense * (1 + (rand(10, 30) / 100))));
                                            break;
                                        case 'DODAG': //閃躲直接閃避傷害
                                            $hero_act_dmg = $tmp_damage * 0;
                                            break;
                                        case 'IGNORE': //(英雄傷害 * 爆擊機率判定) - (BOSS防禦 * 判定BOSS破防成功無視防禦)
                                            $hero_act_dmg = floor(($tmp_damage * ($one_percent[array_rand($one_percent)] ? 1.5 : 1)) - ($boss_base->defense * 0));
                                            break;
                                        case 'DAZE':  //(英雄傷害 * 爆擊機率判定) - BOSS防禦
                                            $hero_act_dmg = floor(($tmp_damage * ($one_percent[array_rand($one_percent)] ? 1.5 : 1)) - $boss_base->defense);
                                            break;
                                    }

                                    $text[]        = $hero_name . '爆氣嘶吼~ 啊~~~';
                                    $text[]        = $hero_name . '爆氣攻擊 ' . ($boss_name . ($hero_act_dmg ? ('受到' . $hero_act_dmg . '點傷害') : '閃避攻擊'));
                                    $hero_act_rage = 1;
                                    $boss_act_rage = $hero_act_dmg ? $info_user_boss->boss_rage + rand(1, 10) : $info_user_boss->boss_rage;
                                }
                                else
                                {
                                    $text[] = '怒氣不足！';
                                }
                                $hero_action = 'ATTACK';
                                break;
                            case '治療': //英雄治療 英雄目前血量 + ((攻擊力 * 爆擊機率判定) / 2)
                                $tmp_health      = floor(($tmp_damage * ($one_percent[array_rand($one_percent)] ? 1.5 : 1)) / 2);
                                $hero_act_health = $info_user_boss->hero_health + $tmp_health;

                                //治療後血量 大於基本上限血量，只補到上限
                                $hero_update_health = ($hero_act_health && $hero_act_health >= $hero_base->health) ? $hero_base->health : $hero_act_health;

                                $text[]      = ($hero_name . '治療' . $tmp_health . '點生命');
                                $hero_action = 'HEALTH';
                                break;
                            case '防禦': //英雄防禦
                                $text[]      = $hero_name . '防禦';
                                $hero_action = 'DEFENSE';
                                //英雄大招
                                break;
                        }
                        //目前英雄能力
                        $hero_exp           = $info_user_boss->hero_exp; //經驗值
                        $hero_update_health = $hero_update_health ?: $info_user_boss->hero_health; //血量
                        $hero_update_exp    = $hero_act_dmg ? $hero_exp + 1 : $hero_exp;       //經驗值
                        $hero_update_rage   = $hero_act_rage ?: $info_user_boss->hero_rage; //怒氣
                        $boss_update_health = $info_user_boss->boss_health - $hero_act_dmg;//BOSS血量
                        $boss_update_rage   = $boss_act_rage ?: $info_user_boss->boss_rage; //怒氣

                        $hero_update_rage = ($hero_update_rage >= 100) ? 100 : $hero_update_rage;
                        $boss_update_rage = ($boss_update_rage >= 100) ? 100 : $boss_update_rage;

                        $update = [
                            'hero_level_id' => $info_user_boss->hero_level_id,        //目前英雄等級
                            'hero_health'   => $hero_update_health,                   //目前英雄血量
                            'hero_exp'      => $hero_update_exp,                      //目前英雄經驗
                            'hero_rage'     => $hero_update_rage,                     //目前英雄怒氣
                            'boss_health'   => $boss_update_health,                   //BOSS目前血量
                            'boss_rage'     => $boss_update_rage,                     //BOSS目前血量
                            'hero_action'   => $hero_action,                          //英雄行動指令
                            'boss_action'   => $info_user_boss->boss_action ?: 'DAZE', //BOSS目前動作
                        ];

                        if ($boss_update_health <= 0)
                        { //BOSS死亡 英雄將BOSS經驗吸收 BOSS狀態為死亡 血量為0
                            $hero_exp              = $hero_update_exp + $boss_base->exp;
                            $update['hero_exp']    = $hero_exp;
                            $update['boss_health'] = 0;
                            $update['boss_rage']   = 0;
                            $update['boss_action'] = 'DEATH';
                            $text[]                = $boss_name . '死亡了';

                            //BOSS死亡後判定有無升級
                            if ($hero_exp >= $hero_base->exp)
                            {
                                $levelup                 = \DB::table('bot_hero_level')->where('id', $hero_base->id + 1)->first();
                                $update['hero_level_id'] = $levelup->id;
                                $update['hero_health']   = $levelup->health;
                                $text[]                  = '發出神聖的光芒';
                                $text[]                  = $hero_name . '升級了';
                            }

                            DB::table('bot_user_select_boss_ability')->where('user_id', $user_id)->update($update);
                        }
                        else
                        {
                            $hero_update_rage = ($hero_update_rage >= 100) ? 100 : $hero_update_rage;
                            $boss_update_rage = ($boss_update_rage >= 100) ? 100 : $boss_update_rage;

                            //英雄行動後判定有無升級
                            if ($hero_exp >= $hero_base->exp)
                            {
                                $levelup                 = DB::table('bot_hero_level')->where('id', $hero_base->id + 1)->first();
                                $update['hero_level_id'] = $levelup->id;
                                $update['hero_health']   = $levelup->health;
                                DB::table('bot_user_select_boss_ability')->where('user_id', $user_id)->update($update);
                                $text[] = '發出神聖的光芒';
                                $text[] = $hero_name . '升級了';
                            }

                            //BOSS行動
                            //BOSS將近100次判定 攻擊 治療 防禦 發呆
                            $boss_actions = ['ATTACK', 'HEALTH', 'DEFENSE', 'DAZE'];
                            $func_a       = rand(1, 100);
                            $func_b       = rand(1, 100 - $func_a);
                            $func_c       = rand(1, 100 - $func_b);
                            $func_d       = 100 - $func_a - $func_b - $func_c;

                            $weights = [$func_a, $func_b, $func_c, $func_d];
                            shuffle($weights);
                            shuffle($boss_actions);
                            $action_map = array_combine($boss_actions, $weights);

                            $rand_num    = rand(1, 100);
                            $current_sum = 0;
                            $boss_action = 'DAZE'; // 預設
                            foreach ($action_map as $action => $weight)
                            {
                                $current_sum += $weight;
                                if ($rand_num <= $current_sum)
                                {
                                    $boss_action = $action;
                                    break;
                                }
                            }

                            $boss_act_dmg    = 0;
                            $boss_act_health = 0;
                            $tmp_damage      = floor($boss_base->attack / 5) + rand(0, 5); //BOSS傷害
                            switch ($boss_action)
                            { //BOSS動作
                                case 'ATTACK': //BOSS傷害 * 爆擊機率判定 如英雄防禦減傷 則判定 格檔 閃避 破防
                                    $rage = ($boss_update_rage == 100) ? 1 : 0;
                                    if ($rage) $tmp_damage = ($hero_update_health <= 10) ? $hero_update_health : floor($hero_update_health / 2);
                                    $boss_base_dmg = $tmp_damage * ($one_percent[array_rand($one_percent)] ? 1.5 : 1);
                                    $boss_act_dmg  =
                                        (
                                        ($hero_action == 'DEFENSE') ?
                                            (
                                            ($boss_base_dmg - floor(($hero_base->defense * (1 + (rand(10, 30) / 100))))) <= 0 ?
                                                0 :
                                                ($boss_base_dmg - floor(($hero_base->defense * (1 + (rand(10, 30) / 100)))))
                                            ) :
                                            (
                                            $one_percent[array_rand($one_percent)] ?
                                                0 :
                                                ($boss_base_dmg - $hero_base->defense <= 0 ? 0 : $boss_base_dmg - $hero_base->defense)
                                            )
                                        );

                                    $str = '發動攻擊 ';
                                    if ($rage)
                                    {
                                        $text[] = $boss_name . '手指一彈';
                                        $text[] = '六顆無限寶石產生變化';
                                        $str    = '咆哮攻擊 ';
                                    }
                                    $text[] = $boss_name . $str . ($hero_name . ($boss_act_dmg ? ('受到' . $boss_act_dmg . '點傷害') : array_rand(['格擋' => 0, '閃避' => 0]) . '攻擊'));

                                    $boss_update_rage = ($rage) ? 1 : ($boss_act_dmg ? $boss_update_rage + rand(0, 10) : $boss_update_rage);
                                    $hero_update_rage = $boss_act_dmg ? $hero_update_rage + rand(1, 10) : $hero_update_rage;
                                    $boss_action      = 'ATTACK';
                                    break;
                                case 'DEFENSE':
                                    $text[]      = $boss_name . '防禦';
                                    $boss_action = 'DEFENSE';
                                    break;
                                case 'HEALTH': //BOSS目前血量 + ((BOSS傷害 * 爆擊機率判定) / 2)
                                    $tmp_health      = floor($tmp_damage * ($one_percent[array_rand($one_percent)] ? 1.5 : 1));
                                    $boss_act_health = $boss_update_health + $tmp_health;

                                    //治療後血量 大於基本上限血量，只補到上限
                                    $boss_update_health = ($boss_act_health && $boss_act_health >= $boss_base->health) ? $boss_base->health : $boss_act_health;

                                    $text[]      = ($boss_name . '治療' . $tmp_health . '點生命');
                                    $boss_action = 'HEALTH';
                                    break;
                                case 'DAZE': // BOSS發呆
                                    $text[]      = $boss_name . '發呆了';
                                    $boss_action = 'DAZE';
                                    break;
                            }
                            $hero_update_health    = $hero_update_health - $boss_act_dmg;
                            $update['hero_health'] = $hero_update_health; //英雄當前血量 - BOSS傷害
                            $update['hero_rage']   = ($hero_update_rage >= 100) ? 100 : $hero_update_rage;
                            $update['boss_health'] = $boss_update_health ?: $boss_base->health;
                            $update['boss_rage']   = ($boss_update_rage >= 100) ? 100 : $boss_update_rage;
                            $update['boss_action'] = $boss_action;
                            if ($hero_update_health <= 0)
                            { //英雄死亡
                                $update['hero_health']      = $hero_base->health; //英雄等級血量補滿
                                $update['hero_rage']        = 0;
                                $update['hero_death_count'] = $info_user_boss->hero_death_count++;
                                $update['hero_exp']         = floor($hero_exp / 2); //經驗值損失一半
                                $text[]                     = $hero_name . '死亡了';
                                $text[]                     = '聚光燈照下，' . $hero_name . '登場';
                            }
                            DB::table('bot_user_select_boss_ability')->where('user_id', $user_id)->update($update);
                        }
                    }
                    else
                    {
                        $text .= 'BOSS不在，請召喚';
                    }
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
        $user           = DB::table('bot_user_list')->where('userId', $channel)->first();
        if ($user->status == 'ADDING')
        {
            $uuid = uniqid();
            Storage::put('/UploadPhoto/' . $uuid . '.jpg', $content);
            $md5   = md5_file(storage_path('app/UploadPhoto/') . $uuid . '.jpg');
            $exist = DB::table('bot_hero_image')->where('image', $md5)->count();
            if (!$exist)
            {
                Storage::move('/UploadPhoto/' . $uuid . '.jpg', '/UploadPhoto/' . $md5 . '.jpg');
                DB::table('bot_hero_image')
                    ->where('user_id', $user->id)
                    ->where('status', 'ADDING')
                    ->update(['image' => $md5, 'status' => 'ADDED']);
                DB::table('bot_user_list')
                    ->where('id', $user->id)
                    ->update(['status' => 'CHOICE']);
                $hero_id = DB::table('bot_hero_image')->where('image', $md5)->value('hero_id');
                $name    = DB::table('bot_hero_list')->where('id', $hero_id)->value('name');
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
        $typoReplyMap   = DB::table('typo_reply')->get();
        $typoMap        = DB::table('typo_list')->pluck('correct', 'wrong')->all();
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
        if(!$check)
        {
            TypoListModel::addTypo($wrongText, $correctText);
        }
    }

    public function sendTextMsg($msg, $text, $quickReply = [])
    {
        $messageService = new MessageService();
        $messageService->replyTextMsg($msg, $text, $quickReply);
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