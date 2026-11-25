<?php

use App\Http\Controllers\Backend\AuthApiController;
use App\Http\Controllers\Backend\BossApiController;
use App\Http\Controllers\Backend\BossLevelApiController;
use App\Http\Controllers\Backend\HeroApiController;
use App\Http\Controllers\Backend\HeroLevelApiController;
use App\Http\Controllers\Backend\TypoApiController;
use App\Http\Controllers\BotWebhookController;
use Illuminate\Support\Facades\Route;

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

Route::post('/line', [BotWebhookController::class, 'line']);
Route::post('/telegram', [BotWebhookController::class, 'telegram']);
Route::get('/info', [BotWebhookController::class, 'info']);

// 驗證管理員授權碼是否正確
Route::post('/auth/verify', [AuthApiController::class, 'verify']);

// 🌟 自訂路由必須放在 apiResource 的上方，避免被 {id} 變數攔截
Route::post('/heroes/uploadImage/{id}', [HeroApiController::class, 'uploadImage']);
Route::delete('/heroes/deleteImage/{id}', [HeroApiController::class, 'deleteImage']);

Route::post('heroes/levels', [HeroLevelApiController::class, 'update']);
Route::apiResource('heroes/levels', HeroLevelApiController::class)->only(['index']);
Route::apiResource('heroes', HeroApiController::class);

Route::post('bosses/levels', [BossLevelApiController::class, 'update']);
Route::apiResource('bosses/levels', BossLevelApiController::class)->only(['index']);
Route::apiResource('bosses', BossApiController::class);

Route::get('typos/groups', [TypoApiController::class, 'getGroups']);
Route::get('typos/stats', [TypoApiController::class, 'getStats']);
Route::get('typos/user-stats', [TypoApiController::class, 'getUserStats']);
Route::get('typos/typo-users', [TypoApiController::class, 'getTypoUsers']);
