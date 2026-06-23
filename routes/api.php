<?php

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

use App\Http\Controllers\Api\AuthController;

// 訪客路由 (加入 API Rate Limiting 以防止暴力破解攻擊)
Route::middleware('throttle:api')->group(function () {
    Route::post('/register', [AuthController::class, 'register']);
    Route::post('/login', [AuthController::class, 'login']);
    
    // 信箱驗證路由 (套用 signed 與節流，限制 1 分鐘最多 6 次)
    Route::get('/email/verify/{id}/{hash}', [AuthController::class, 'verifyEmail'])
        ->middleware(['signed', 'throttle:6,1'])
        ->name('verification.verify');

    // 忘記密碼與重設密碼路由 (套用節流防護)
    Route::post('/forgot-password', [AuthController::class, 'forgotPassword'])
        ->middleware('throttle:6,1')
        ->name('password.email');
    Route::post('/reset-password', [AuthController::class, 'resetPassword'])
        ->middleware('throttle:6,1')
        ->name('password.update');
});

// 認證路由 (需通過 Sanctum 驗證且同樣受 Rate Limiting 保護)
Route::middleware(['auth:sanctum', 'throttle:api'])->group(function () {
    Route::post('/logout', [AuthController::class, 'logout']);
    Route::get('/user', [AuthController::class, 'me']);

    // 重新發送驗證信 (限制 1 分鐘最多 6 次)
    Route::post('/email/verification-notification', [AuthController::class, 'resendVerificationNotification'])
        ->middleware('throttle:6,1')
        ->name('verification.send');

    // 搶票系統路由
    Route::post('/tickets/init', [\App\Http\Controllers\Api\TicketController::class, 'initInventory']);
    Route::post('/tickets/{id}/grab', [\App\Http\Controllers\Api\TicketController::class, 'grab'])
        ->middleware('throttle.redis');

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
