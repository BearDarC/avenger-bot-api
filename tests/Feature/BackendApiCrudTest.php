<?php

namespace Tests\Feature;

use App\Models\BossLevelModel;
use App\Models\BossListModel;
use App\Models\HeroImageModel;
use App\Models\HeroLevelModel;
use App\Models\HeroListModel;
use App\Models\TypoListenGroupModel;
use App\Models\TypoListModel;
use App\Models\TypoLogModel;
use App\Models\UserListModel;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class BackendApiCrudTest extends TestCase
{
    use RefreshDatabase;

    private string $adminToken = 'test-admin-secret';

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'services.line.admin_secret' => $this->adminToken,
            'services.line.photo_path' => 'UploadPhoto',
        ]);
    }

    private function adminHeaders(): array
    {
        return ['X-Admin-Token' => $this->adminToken];
    }

    public function test_admin_auth_verify_endpoint(): void
    {
        $this->postJson('/api/auth/verify')
            ->assertStatus(401)
            ->assertJson(['message' => '密碼錯誤，無權限操作']);

        $this->postJson('/api/auth/verify', [], ['X-Admin-Token' => 'wrong-token'])
            ->assertStatus(401);

        $this->postJson('/api/auth/verify', [], $this->adminHeaders())
            ->assertStatus(200)
            ->assertJson(['message' => '驗證成功']);
    }

    public function test_hero_crud_and_image_management(): void
    {
        Storage::fake('local');

        // 未帶授權碼不可新增、查詢單筆、修改或刪除
        $this->postJson('/api/heroes', ['name' => '鋼鐵人'])->assertStatus(403);

        // 欄位驗證
        $this->postJson('/api/heroes', ['name' => ''], $this->adminHeaders())
            ->assertStatus(422);

        // Create
        $this->postJson('/api/heroes', ['name' => '鋼鐵人'], $this->adminHeaders())
            ->assertStatus(200)
            ->assertJson(['message' => 'Added successfully']);

        $this->assertDatabaseHas('bot_hero_list', ['name' => '鋼鐵人']);
        $hero = HeroListModel::where('name', '鋼鐵人')->firstOrFail();

        // Duplicate create
        $this->postJson('/api/heroes', ['name' => '鋼鐵人'], $this->adminHeaders())
            ->assertStatus(200)
            ->assertJson(['message' => 'Hero already exists']);

        // List
        $this->getJson('/api/heroes')
            ->assertStatus(200)
            ->assertJsonCount(1)
            ->assertJsonFragment(['id' => $hero->id, 'name' => '鋼鐵人']);

        // Upload Image
        $fakeImage = UploadedFile::fake()->create('ironman.jpg', 10, 'image/jpeg');
        $uploadResponse = $this->post('/api/heroes/uploadImage/'.$hero->id, [
            'image' => $fakeImage,
        ], $this->adminHeaders());

        $uploadResponse->assertStatus(200)
            ->assertJson(['message' => '圖片上傳成功']);

        $md5 = $uploadResponse->json('md5');
        $this->assertNotEmpty($md5);
        Storage::disk('local')->assertExists('UploadPhoto/'.$md5.'.jpg');

        $heroImage = HeroImageModel::where('hero_id', $hero->id)->firstOrFail();

        // Show with gallery_images
        $this->getJson('/api/heroes/'.$hero->id, $this->adminHeaders())
            ->assertStatus(200)
            ->assertJson([
                'id' => $hero->id,
                'name' => '鋼鐵人',
                'image_url' => '/UploadPhoto/'.$md5.'.jpg',
            ])
            ->assertJsonCount(1, 'gallery_images');

        // Delete Image
        $this->deleteJson('/api/heroes/deleteImage/'.$heroImage->id, [], $this->adminHeaders())
            ->assertStatus(200)
            ->assertJson(['message' => '圖片已刪除']);

        Storage::disk('local')->assertMissing('UploadPhoto/'.$md5.'.jpg');
        $this->assertDatabaseMissing('bot_hero_image', ['id' => $heroImage->id]);

        // Update
        $this->putJson('/api/heroes/'.$hero->id, ['name' => '美國隊長'], $this->adminHeaders())
            ->assertStatus(200)
            ->assertJson(['message' => 'Updated successfully']);

        $this->assertDatabaseHas('bot_hero_list', ['id' => $hero->id, 'name' => '美國隊長']);

        // Delete
        $this->deleteJson('/api/heroes/'.$hero->id, [], $this->adminHeaders())
            ->assertStatus(200)
            ->assertJson(['message' => 'Deleted successfully']);

        $this->assertDatabaseMissing('bot_hero_list', ['id' => $hero->id]);
        $this->getJson('/api/heroes/'.$hero->id, $this->adminHeaders())->assertStatus(404);
    }

    public function test_boss_crud_lifecycle(): void
    {
        $this->postJson('/api/bosses', ['name' => '薩諾斯'])->assertStatus(403);

        // Create
        $this->postJson('/api/bosses', ['name' => '薩諾斯'], $this->adminHeaders())
            ->assertStatus(200)
            ->assertJson(['message' => 'Added successfully']);

        $boss = BossListModel::where('name', '薩諾斯')->firstOrFail();

        // Index & Show
        $this->getJson('/api/bosses')
            ->assertStatus(200)
            ->assertJsonFragment(['id' => $boss->id, 'name' => '薩諾斯']);

        $this->getJson('/api/bosses/'.$boss->id, $this->adminHeaders())
            ->assertStatus(200)
            ->assertJson(['id' => $boss->id, 'name' => '薩諾斯']);

        // Update
        $this->putJson('/api/bosses/'.$boss->id, ['name' => '奧創'], $this->adminHeaders())
            ->assertStatus(200)
            ->assertJson(['message' => 'Updated successfully']);

        $this->assertDatabaseHas('bot_boss_list', ['id' => $boss->id, 'name' => '奧創']);

        // Delete
        $this->deleteJson('/api/bosses/'.$boss->id, [], $this->adminHeaders())
            ->assertStatus(200)
            ->assertJson(['message' => 'Deleted successfully']);

        $this->assertDatabaseMissing('bot_boss_list', ['id' => $boss->id]);
        $this->getJson('/api/bosses/'.$boss->id, $this->adminHeaders())->assertStatus(404);
    }

    public function test_hero_and_boss_levels_batch_update(): void
    {
        $heroLevel = HeroLevelModel::create([
            'health' => 100,
            'exp' => 50,
            'attack' => 20,
            'defense' => 10,
        ]);

        $bossLevel = BossLevelModel::create([
            'health' => 500,
            'exp' => 100,
            'attack' => 40,
            'defense' => 15,
        ]);

        $this->getJson('/api/heroes/levels')
            ->assertStatus(200)
            ->assertJsonFragment(['id' => $heroLevel->id, 'health' => 100]);

        $this->postJson('/api/heroes/levels', [
            'levels' => [[
                'level' => $heroLevel->id,
                'hp' => 250,
                'exp' => 120,
                'atk' => 35,
                'def' => 18,
            ]],
        ], $this->adminHeaders())
            ->assertStatus(200)
            ->assertJson(['message' => 'Hero levels updated successfully']);

        $this->assertDatabaseHas('bot_hero_level', [
            'id' => $heroLevel->id,
            'health' => 250,
            'exp' => 120,
            'attack' => 35,
            'defense' => 18,
        ]);

        $this->getJson('/api/bosses/levels')
            ->assertStatus(200)
            ->assertJsonFragment(['id' => $bossLevel->id, 'health' => 500]);

        $this->postJson('/api/bosses/levels', [
            'levels' => [[
                'level' => $bossLevel->id,
                'hp' => 900,
                'exp' => 300,
                'atk' => 65,
                'def' => 25,
            ]],
        ], $this->adminHeaders())
            ->assertStatus(200)
            ->assertJson(['message' => 'Boss levels updated successfully']);

        $this->assertDatabaseHas('bot_boss_level', [
            'id' => $bossLevel->id,
            'health' => 900,
            'exp' => 300,
            'attack' => 65,
            'defense' => 25,
        ]);
    }

    public function test_typo_analytics_endpoints(): void
    {
        $this->getJson('/api/typos/groups')->assertStatus(403);

        $channelId = 'C_group_001';
        TypoListenGroupModel::create([
            'channel_id' => $channelId,
            'name' => '復仇者測試群',
            'is_active' => true,
        ]);

        $user = UserListModel::create([
            'userId' => 'U_player_1',
            'name' => '彼得帕克',
            'status' => 'CHOICE',
            'platform' => 'line',
        ]);

        $typo = TypoListModel::create([
            'wrong' => '覺的',
            'correct' => '覺得',
            'is_ai' => false,
        ]);

        TypoLogModel::create([
            'user_id' => $user->id,
            'typo_id' => $typo->id,
            'wrong_text' => '我覺的可以',
            'channel_id' => $channelId,
        ]);

        $this->getJson('/api/typos/groups', $this->adminHeaders())
            ->assertStatus(200)
            ->assertJsonFragment(['channel_id' => $channelId]);

        $this->getJson('/api/typos/stats?channel_id='.$channelId, $this->adminHeaders())
            ->assertStatus(200)
            ->assertJsonPath('summary.total_typos', 1)
            ->assertJsonPath('typo_ranking.0.wrong', '覺的')
            ->assertJsonPath('user_ranking.0.name', '彼得帕克');

        $this->getJson('/api/typos/user-stats?channel_id='.$channelId.'&user_id='.$user->id, $this->adminHeaders())
            ->assertStatus(200)
            ->assertJsonPath('user_name', '彼得帕克')
            ->assertJsonPath('typos.0.correct', '覺得');

        $this->getJson('/api/typos/typo-users?channel_id='.$channelId.'&typo_id='.$typo->id, $this->adminHeaders())
            ->assertStatus(200)
            ->assertJsonPath('wrong', '覺的')
            ->assertJsonPath('users.0.name', '彼得帕克');
    }
}
