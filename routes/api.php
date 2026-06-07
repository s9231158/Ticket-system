<?php

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

use App\Http\Controllers\Api\AuthController;

// 訪客路由 (加入 API Rate Limiting 以防止暴力破解攻擊)
Route::middleware('throttle:api')->group(function () {
    Route::post('/register', [AuthController::class, 'register']);
    Route::post('/login', [AuthController::class, 'login']);
});

// 認證路由 (需通過 Sanctum 驗證且同樣受 Rate Limiting 保護)
Route::middleware(['auth:sanctum', 'throttle:api'])->group(function () {
    Route::post('/logout', [AuthController::class, 'logout']);
    Route::get('/user', [AuthController::class, 'me']);

    // 管理員專屬路由
    Route::middleware('role:admin')->get('/admin/dashboard', function (Request $request) {
        return response()->json([
            'status' => 'success',
            'message' => 'Welcome to the admin dashboard.',
            'data' => [
                'user' => $request->user()
            ]
        ]);
    });

    // VIP 與管理員路由
    Route::middleware('role:vip,admin')->get('/vip/content', function (Request $request) {
        return response()->json([
            'status' => 'success',
            'message' => 'Welcome to the exclusive VIP content room.',
            'data' => [
                'user' => $request->user()
            ]
        ]);
    });
});
