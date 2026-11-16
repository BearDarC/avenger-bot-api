<?php

use App\Http\Controllers\Backend\BossLevelApiController;
use App\Http\Controllers\Backend\heroLevelApiController;
use App\Http\Controllers\BotWebhookController;
use Illuminate\Support\Facades\Route;
use App\Http\Controllers\Backend\HeroApiController;
use App\Http\Controllers\Backend\BossApiController;

/*
|--------------------------------------------------------------------------
| API Routes
|--------------------------------------------------------------------------
|
| Here is where you can register API routes for your application. These
| routes are loaded by the RouteServiceProvider within a group which
| is assigned the "api" middleware group. Enjoy building your API!
|
*/

//Route::middleware('auth:sanctum')->get('/user', function (Request $request) {
//    return $request->user();
//});


Route::post('/line', [BotWebhookController::class, 'line']);
Route::post('/telegram', [BotWebhookController::class, 'telegram']);
Route::get('/info', [BotWebhookController::class, 'info']);

// 驗證管理員授權碼是否正確
Route::post('/auth/verify', function (\Illuminate\Http\Request $request) {
    $serverToken = env('LINEBOT_ADMIN_SECRET');
    $clientToken = $request->header('X-Admin-Token');
    if ($clientToken !== $serverToken)
    {
        return response()->json(['message' => '密碼錯誤，無權限操作'], 401);
    }
    return response()->json(['message' => '驗證成功']);
});

// 🌟 自訂路由必須放在 apiResource 的上方，避免被 {id} 變數攔截
Route::post('/heroes/uploadImage/{id}', [HeroApiController::class, 'uploadImage']);
Route::delete('/heroes/deleteImage/{id}', [HeroApiController::class, 'deleteImage']);

Route::post('heroes/levels', [HeroLevelApiController::class, 'update']);
// 加上 ->except(['store']) 避免預設的 store 覆蓋掉上面的自訂路由
Route::apiResource('heroes/levels', HeroLevelApiController::class)->except(['store']);
Route::apiResource('heroes', HeroApiController::class);

Route::post('bosses/levels', [BossLevelApiController::class, 'update']);
// 加上 ->except(['store']) 避免預設的 store 覆蓋掉上面的自訂路由
Route::apiResource('bosses/levels', BossLevelApiController::class)->except(['store']);
Route::apiResource('bosses', BossApiController::class);

use App\Http\Controllers\Backend\TypoApiController;
Route::get('typos/groups', [TypoApiController::class, 'getGroups']);
Route::get('typos/stats', [TypoApiController::class, 'getStats']);
Route::get('typos/user-stats', [TypoApiController::class, 'getUserStats']);
Route::get('typos/typo-users', [TypoApiController::class, 'getTypoUsers']);