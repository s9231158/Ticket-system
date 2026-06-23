<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Redis;
use Symfony\Component\HttpFoundation\Response;

class ThrottleWithRedis
{
    /**
     * 處理傳入的請求。
     *
     * @param  \Illuminate\Http\Request  $request
     * @param  \Closure(\Illuminate\Http\Request): (\Symfony\Component\HttpFoundation\Response)  $next
     * @return \Symfony\Component\HttpFoundation\Response
     */
    public function handle(Request $request, Closure $next): Response
    {
        $userId = $request->user()?->id ?: $request->ip();
        $key = 'throttle:ticket_grab:' . $userId;

        // 在 Redis 中累加請求次數
        $hits = Redis::incr($key);

        // 如果是首次請求，設定該 Key 的存活時間為 1 秒
        if ($hits === 1) {
            Redis::expire($key, 1);
        }

        // 若在一秒之內請求次數大於 1 次，即視為刷票請求，回傳 429 狀態碼
        if ($hits > 1) {
            return response()->json([
                'status' => 'error',
                'message' => 'Too Many Requests. Please wait a moment.'
            ], 429);
        }

        return $next($request);
    }
}
