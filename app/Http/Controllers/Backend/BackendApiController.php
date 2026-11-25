<?php

namespace App\Http\Controllers\Backend;

use Illuminate\Http\Request;
use Illuminate\Routing\Controller as BaseController;

abstract class BackendApiController extends BaseController
{
    /**
     * 驗證後台管理員授權碼 (X-Admin-Token Header)。
     */
    protected function checkToken(Request $request): void
    {
        $serverToken = (string) config('services.line.admin_secret', '');
        $clientToken = (string) $request->header('X-Admin-Token', '');

        if ($serverToken === '' || ! hash_equals($serverToken, $clientToken)) {
            abort(403, '密碼錯誤，無權限操作');
        }
    }
}
