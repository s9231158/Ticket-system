<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class CheckRole
{
    /**
     * 處理傳入的請求。
     *
     * @param  \Illuminate\Http\Request  $request
     * @param  \Closure(\Illuminate\Http\Request): (\Symfony\Component\HttpFoundation\Response)  $next
     * @param  string  ...$roles
     * @return \Symfony\Component\HttpFoundation\Response
     */
    public function handle(Request $request, Closure $next, string ...$roles): Response
    {
        $user = $request->user();

        // 確保使用者已登入，且具備其中一個角色
        if (!$user || !$user->hasRole($roles)) {
            return response()->json([
                'status' => 'error',
                'message' => 'Forbidden: You do not have the required permissions.'
            ], 403);
        }

        return $next($request);
    }
}
