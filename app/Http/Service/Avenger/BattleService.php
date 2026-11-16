<?php

namespace App\Http\Service\Avenger;

use App\Models\UserBossAbilityModel;
use App\Models\BossListModel;
use App\Models\BossLevelModel;
use App\Models\HeroLevelModel;
use App\Models\UserListModel;
use App\Models\UserSelectHeroModel;

class BattleService
{
    public function startBattle(int $userId, string $heroText): array
    {
        $info_user_boss = UserBossAbilityModel::findByUserId($userId); // This already contains the boss_id if a battle exists
        $text           = $heroText;

        if (!$info_user_boss)
        {
            // A new battle begins, summon a random boss
            $randomBoss = BossListModel::inRandomOrder()->first();
            if (!$randomBoss)
            {
                return ['沒有可以召喚的BOSS！'];
            }

            $Hero_base = HeroLevelModel::find(1); // Heroes always start at level 1
            $boss_base = BossLevelModel::find(1); // Bosses always start at level 1
            $hero_id   = UserSelectHeroModel::getHeroIdByUserId($userId);

            UserBossAbilityModel::create([
                'user_id'         => $userId,
                'hero_id'         => $hero_id,
                'boss_id'         => $randomBoss->id,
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
            UserListModel::updateUserStatus($userId, 'BATTLE');
            $text = [$text . '邪惡來臨！'];
        }
        else
        {
            // A battle is in progress, get the boss name from the existing record
            $boss_name = BossListModel::find($info_user_boss->boss_id)?->name;
            if ($info_user_boss->boss_action == 'DEATH' && $info_user_boss->boss_health == 0)
            {
                // 尋找下一等級的 Boss 資料
                $nextLevelBoss = BossLevelModel::find($info_user_boss->boss_level_id + 1);

                // 如果沒有下一級了 (代表已經滿等)，就維持當前的最高等級
                $boss_base = $nextLevelBoss ?: BossLevelModel::find($info_user_boss->boss_level_id);

                $info_user_boss->update([
                    'boss_level_id'   => $boss_base->id,
                    'boss_health'     => $boss_base->health,
                    'boss_exp'        => $boss_base->exp,
                    'boss_kill_count' => $info_user_boss->boss_kill_count + 1,
                    'boss_action'     => 'DAZE',
                    'boss_rage'       => 0, // Reset rage for the new boss
                ]);

                $text = [$text . '邪惡來臨！'];
            }
            else
            {
                $text = [$text . '邪惡已降臨！'];
            }
        }
        return $text;
    }

    public function getInfo(int $userId, string $heroText): ?array
    {
        $info_user_boss = UserBossAbilityModel::findByUserId($userId);

        if (!$info_user_boss)
        {
            return null;
        }

        // Get the correct boss name from the user's battle record
        $boss_name = BossListModel::find($info_user_boss->boss_id)?->name;
        $hero_name = explode(':', $heroText)[0];

        return [
            'hero' => [
                'name'           => $hero_name,
                'level'          => $info_user_boss->hero_level_id,
                'health_current' => $info_user_boss->hero_health,
                'health_max'     => $info_user_boss->heroLevel->health,
                'rage_current'   => $info_user_boss->hero_rage,
            ],
            'boss' => [
                'name'           => $boss_name,
                'level'          => $info_user_boss->boss_level_id,
                'health_current' => $info_user_boss->boss_health,
                'health_max'     => $info_user_boss->bossLevel->health,
                'rage_current'   => $info_user_boss->boss_rage,
                'is_enraged'     => $info_user_boss->bossLevel->health > 0
                    && ($info_user_boss->boss_health / $info_user_boss->bossLevel->health) < 0.35,
            ]
        ];
    }

    public function executeAction(string $command, int $userId, string $heroText): array|string
    {
        // Eager Loading：連同 heroLevel 和 bossLevel 關聯一起抓出來
        $info_user_boss = UserBossAbilityModel::findByUserId($userId);
        if ($info_user_boss && $info_user_boss->boss_action !== 'DEATH')
        {
            // BATTLE準備
            UserListModel::updateUserStatus($userId, 'BATTLE');
            $hero_base = $info_user_boss->heroLevel;
            $boss_base = $info_user_boss->bossLevel;
            $hero_name = explode(':', $heroText)[0];
            // Get the correct boss name from the user's battle record
            $boss_name = BossListModel::find($info_user_boss->boss_id)?->name;

            // 每次攻擊隨機生成被動觸發機率 (權重總和為 100)
            // 你可以透過調整 rand() 的範圍來控制技能出現的上下限
            $blockWeight  = rand(1, 15); // 格擋機率 1% ~ 15% 浮動
            $dodagWeight  = rand(1, 15); // 閃避機率 1% ~ 15% 浮動
            $ignoreWeight = rand(1, 15); // 破防機率 1% ~ 15% 浮動
            $dazeWeight   = 100 - $blockWeight - $dodagWeight - $ignoreWeight;

            $passiveWeights = [
                'BLOCK'  => $blockWeight,
                'DODAG'  => $dodagWeight,
                'IGNORE' => $ignoreWeight,
                'DAZE'   => $dazeWeight,
            ];

            $passiveRoll   = rand(1, 100);
            $currentWeight = 0;
            $boss_passive  = 'DAZE';

            foreach ($passiveWeights as $state => $weight)
            {
                $currentWeight += $weight;
                if ($passiveRoll <= $currentWeight)
                {
                    $boss_passive = $state;
                    break;
                }
            }

            // 英雄行動
            $hero_act_dmg       = 0;
            $hero_update_health = $info_user_boss->hero_health;
            $hero_action        = '';
            $hero_update_rage   = $info_user_boss->hero_rage;
            $boss_update_rage   = $info_user_boss->boss_rage;

            $isCrit        = rand(1, 100) === 1;
            $base_hero_dmg = ($hero_base->attack + rand(0, 5)) * ($isCrit ? 1.5 : 1); // 英雄傷害
            $text          = [];

            switch ($command)
            {
                case '攻擊':
                case '大招':
                    $isUltimate = ($command === '大招');
                    if ($isUltimate && $info_user_boss->hero_rage < 100)
                    {
                        $text[]      = '怒氣不足！';
                        $hero_action = 'ATTACK';
                        break;
                    }

                    $dmgMultiplier = $isUltimate ? (rand(15, 20) / 10) : 1;
                    $tmp_damage    = floor($base_hero_dmg * $dmgMultiplier);
                    $boss_def      = $boss_base->defense;

                    switch ($boss_passive)
                    {
                        case 'BLOCK':
                            $boss_def     = floor($boss_def * (1 + (rand(10, 30) / 100)));
                            $hero_act_dmg = max(0, $tmp_damage - $boss_def);
                            break;
                        case 'DODAG':
                            $hero_act_dmg = $tmp_damage * 0;
                            break;
                        case 'IGNORE':
                            $hero_act_dmg = $tmp_damage;
                            break;
                        case 'DAZE':
                        default:
                            $hero_act_dmg = max(0, $tmp_damage - $boss_def);
                            break;
                    }

                    if ($isUltimate)
                    {
                        $text[]           = $hero_name . '爆氣嘶吼~ 啊~~~';
                        $text[]           = $hero_name . '爆氣攻擊 ' . ($boss_name . ($hero_act_dmg ? ('受到' . $hero_act_dmg . '點傷害') : '閃避攻擊'));
                        $hero_update_rage = 1;
                    }
                    else
                    {
                        $text[] = ($hero_name . '發動攻擊 ' . $boss_name) . ($hero_act_dmg ? ('受到' . $hero_act_dmg . '點傷害') : '閃避攻擊');
                        if ($hero_act_dmg) $hero_update_rage += rand(0, 10);
                    }

                    if ($hero_act_dmg) $boss_update_rage += rand(1, 10);
                    $hero_action = 'ATTACK';
                    break;
                case '治療':
                    $tmp_health         = floor($base_hero_dmg / 2);
                    $hero_update_health = min($hero_base->health, $info_user_boss->hero_health + $tmp_health);

                    $text[]      = ($hero_name . '治療' . $tmp_health . '點生命');
                    $hero_action = 'HEALTH';
                    break;
                case '防禦':
                    $text[]      = $hero_name . '防禦';
                    $hero_action = 'DEFENSE';
                    break;
            }

            // 目前英雄能力
            $hero_update_exp    = $hero_act_dmg ? $info_user_boss->hero_exp + 1 : $info_user_boss->hero_exp;
            $boss_update_health = $info_user_boss->boss_health - $hero_act_dmg;

            $hero_update_rage = min(100, $hero_update_rage);
            $boss_update_rage = min(100, $boss_update_rage);

            $update = [
                'hero_level_id' => $info_user_boss->hero_level_id,
                'hero_health'   => $hero_update_health,
                'hero_exp'      => $hero_update_exp,
                'hero_rage'     => $hero_update_rage,
                'boss_health'   => $boss_update_health,
                'boss_rage'     => $boss_update_rage,
                'hero_action'   => $hero_action,
                'boss_action'   => $info_user_boss->boss_action ?: 'DAZE',
            ];

            if ($boss_update_health <= 0)
            {
                // BOSS死亡
                $update['hero_exp']    += $boss_base->exp;
                $update['boss_health'] = 0;
                $update['boss_rage']   = 0;
                $update['boss_action'] = 'DEATH';
                $text[]                = $boss_name . '死亡了';

                if ($update['hero_exp'] >= $hero_base->exp)
                {
                    $levelup                 = HeroLevelModel::find($hero_base->id + 1);
                    $update['hero_level_id'] = $levelup->id;
                    $update['hero_health']   = $levelup->health;
                    $text[]                  = '發出神聖的光芒';
                    $text[]                  = $hero_name . '升級了';
                }

            }
            else
            {
                // 英雄行動後判定有無升級
                if ($hero_update_exp >= $hero_base->exp)
                {
                    $levelup                 = HeroLevelModel::find($hero_base->id + 1);
                    $update['hero_level_id'] = $levelup->id;
                    $update['hero_health']   = $levelup->health;
                    $text[]                  = '發出神聖的光芒';
                    $text[]                  = $hero_name . '升級了';
                }

                // BOSS行動（血量低於 35% 進入狂暴狀態）
                $wasEnraged    = $boss_base->health > 0 && ($info_user_boss->boss_health / $boss_base->health) < 0.35;
                $isBossEnraged = $boss_base->health > 0 && ($boss_update_health / $boss_base->health) < 0.35;
                if (!$wasEnraged && $isBossEnraged)
                {
                    $text[] = '🔥 ' . $boss_name . '陷入狂暴狀態！攻擊力大幅提升！';
                }

                $boss_actions = $isBossEnraged
                    ? ['ATTACK', 'ATTACK', 'ATTACK', 'DEFENSE', 'HEALTH']
                    : ['ATTACK', 'HEALTH', 'DEFENSE', 'DAZE'];
                $boss_action  = $boss_actions[array_rand($boss_actions)];

                $boss_act_dmg = 0;
                $tmp_damage   = floor($boss_base->attack / 5) + rand(0, 5); // BOSS傷害
                switch ($boss_action)
                {
                    case 'ATTACK':
                        $rage = ($boss_update_rage == 100) ? 1 : 0;
                        if ($rage) $tmp_damage = ($hero_update_health <= 10) ? $hero_update_health : floor($hero_update_health / 2);
                        if ($isBossEnraged) $tmp_damage = floor($tmp_damage * 1.4);

                        $isBossCrit    = rand(1, 100) === 1;
                        $boss_base_dmg = $tmp_damage * ($isBossCrit ? 1.5 : 1);

                        $hero_def = $hero_base->defense;
                        if ($hero_action === 'DEFENSE')
                        {
                            $hero_def = floor($hero_def * (1 + (rand(10, 30) / 100)));
                        }

                        $isBossMiss   = rand(1, 100) === 1;
                        $boss_act_dmg = $isBossMiss ? 0 : max(0, $boss_base_dmg - $hero_def);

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
                    case 'HEALTH':
                        $tmp_health         = floor($tmp_damage * (rand(1, 100) === 1 ? 1.5 : 1));
                        $boss_update_health = min($boss_base->health, $boss_update_health + $tmp_health);

                        $text[]      = ($boss_name . '治療' . $tmp_health . '點生命');
                        $boss_action = 'HEALTH';
                        break;
                    case 'DAZE':
                        $text[]      = $boss_name . '發呆了';
                        $boss_action = 'DAZE';
                        break;
                }

                $hero_update_health    = max(0, $hero_update_health - $boss_act_dmg);
                $update['hero_health'] = $hero_update_health;
                $update['hero_rage']   = min(100, $hero_update_rage);
                $update['boss_health'] = $boss_update_health ?: $boss_base->health;
                $update['boss_rage']   = min(100, $boss_update_rage);
                $update['boss_action'] = $boss_action;

                if ($hero_update_health <= 0)
                {
                    // 英雄死亡
                    $update['hero_health']      = $hero_base->health;
                    $update['hero_rage']        = 0;
                    $update['hero_death_count'] = $info_user_boss->hero_death_count + 1; // 修復原本的後綴遞增潛在問題
                    $update['hero_exp']         = floor($hero_update_exp / 2);
                    $text[]                     = $hero_name . '死亡了';
                    $text[]                     = '聚光燈照下，' . $hero_name . '登場';
                }
            }

            $info_user_boss->update($update);

            return $text;
        }
        else
        {
            return $heroText . 'BOSS不在，請召喚';
        }
    }
}