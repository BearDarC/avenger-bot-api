<?php

use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;

/*
|--------------------------------------------------------------------------
| Web Routes
|--------------------------------------------------------------------------
|
| Here is where you can register web routes for your application. These
| routes are loaded by the RouteServiceProvider within a group which
| contains the "web" middleware group. Now create something great!
|
*/

// 獨立的圖片處理邏輯
$servePhoto = function ($filename) {
    // 實體檔案永遠存放在 Laravel 內部的 storage/app/UploadPhoto/
    $physicalPath = 'UploadPhoto/' . $filename;

    // 相容舊版 LINE Bot：如果請求的檔名沒有 .jpg，自動補上
    if (!str_ends_with(strtolower($filename), '.jpg'))
    {
        $physicalPath .= '.jpg';
    }

    // 檢查實體檔案是否存在
    if (!Storage::exists($physicalPath))
    {
        abort(404, '圖片不存在');
    }

    // 使用 Storage::response 讓瀏覽器直接「顯示」圖片
    return Storage::response($physicalPath);
};

// 🌟 圖片顯示路由：無前綴版本 (Vue 前端預設呼叫的 /UploadPhoto/...)
Route::get('/UploadPhoto/{filename}', $servePhoto);

// 🌟 圖片顯示路由：帶前綴版本 (防呆捕捉如 /AvengerBot/UploadPhoto/...)
Route::get('/{prefix}/UploadPhoto/{filename}', function ($prefix, $filename) use ($servePhoto) {
    return $servePhoto($filename);
})->where('prefix', '.*');


// ----------------------------------------------------
// 將所有未匹配的路由全面交給 Vue SPA 處理
Route::fallback(function () {
    return view('backend-spa');
});