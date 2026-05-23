<?php

use App\Http\Controllers\Backend\BossLevelApiController;
use App\Http\Controllers\Backend\heroLevelApiController;
use Illuminate\Support\Facades\Route;
use App\Http\Controllers\LineBotApiController;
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


Route::post('/line', [LineBotApiController::class, 'webhook']);
Route::get('/info', [LineBotApiController::class, 'info']);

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