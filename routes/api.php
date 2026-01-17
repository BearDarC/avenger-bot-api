<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\LineBotApiController;
use App\Http\Controllers\Front\HeroApiController;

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

Route::apiResource('heroes', HeroApiController::class);
Route::post('/heroes/uploadImage/{id}', [HeroApiController::class, 'uploadImage']);