<?php

namespace App\Http\Middleware;

use Auth;
use Closure;

class ClientUser
{
    public function handle($request, Closure $next)
    {
        if (!Auth::guard('sanctum')->check()) {
            return response()->json([
                'code' => 'TOKEN_INVALID',
                'message' => '登录已失效，请重新登录',
                'data' => [],
                'request_id' => $request->header('X-Request-Id'),
            ], 401);
        }

        return $next($request);
    }
}
