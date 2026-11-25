<?php

namespace App\Http\Controllers\Backend;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller as BaseController;

class AuthApiController extends BaseController
{
    /**
     * 驗證管理員授權碼是否正確。
     */
    public function verify(Request $request): JsonResponse
    {
        $serverToken = (string) config('services.line.admin_secret', '');
        $clientToken = (string) $request->header('X-Admin-Token', '');

        if ($serverToken === '' || ! hash_equals($serverToken, $clientToken)) {
            return response()->json(['message' => '密碼錯誤，無權限操作'], 401);
        }

        return response()->json(['message' => '驗證成功']);
    }
}
