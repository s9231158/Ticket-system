<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class AuthApiTest extends TestCase
{
    use RefreshDatabase;

    /**
     * 測試使用者可成功註冊。
     */
    public function test_user_can_register_successfully(): void
    {
        $response = $this->postJson('/api/register', [
            'name' => 'John Doe',
            'email' => 'john@example.com',
            'password' => 'SecurePassword123!',
            'password_confirmation' => 'SecurePassword123!',
        ]);

        $response->assertStatus(201)
            ->assertJsonStructure([
                'status',
                'message',
                'data' => [
                    'user' => ['id', 'name', 'email', 'created_at', 'updated_at'],
                    'token',
                    'token_type'
                ]
            ]);

        $this->assertDatabaseHas('users', [
            'email' => 'john@example.com',
            'name' => 'John Doe',
        ]);
    }

    /**
     * 測試註冊時密碼若少於 12 個字元會失敗（遵循安全規範 12+ 字元）。
     */
    public function test_registration_fails_if_password_is_too_short(): void
    {
        $response = $this->postJson('/api/register', [
            'name' => 'John Doe',
            'email' => 'john@example.com',
            'password' => 'Short1!',
            'password_confirmation' => 'Short1!',
        ]);

        $response->assertStatus(422)
            ->assertJsonValidationErrors(['password']);
    }

    /**
     * 測試使用者可成功登入。
     */
    public function test_user_can_login_successfully(): void
    {
        $user = User::create([
            'name' => 'Jane Doe',
            'email' => 'jane@example.com',
            'password' => Hash::make('MySecurePassword123!'),
        ]);

        $response = $this->postJson('/api/login', [
            'email' => 'jane@example.com',
            'password' => 'MySecurePassword123!',
        ]);

        $response->assertStatus(200)
            ->assertJsonStructure([
                'status',
                'message',
                'data' => [
                    'user',
                    'token',
                    'token_type'
                ]
            ]);
    }

    /**
     * 測試登入失敗時回傳 401 錯誤。
     */
    public function test_login_fails_with_invalid_credentials(): void
    {
        $user = User::create([
            'name' => 'Jane Doe',
            'email' => 'jane@example.com',
            'password' => Hash::make('MySecurePassword123!'),
        ]);

        $response = $this->postJson('/api/login', [
            'email' => 'jane@example.com',
            'password' => 'WrongPassword!',
        ]);

        $response->assertStatus(401)
            ->assertJson([
                'status' => 'error',
                'message' => 'Invalid email or password'
            ]);
    }

    /**
     * 測試未認證使用者訪問受保護路由會被拒絕。
     */
    public function test_unauthenticated_user_cannot_access_protected_routes(): void
    {
        $response = $this->getJson('/api/user');

        $response->assertStatus(401);
    }

    /**
     * 測試已認證使用者可獲取自身資訊。
     */
    public function test_authenticated_user_can_access_own_profile(): void
    {
        $user = User::create([
            'name' => 'Jane Doe',
            'email' => 'jane@example.com',
            'password' => Hash::make('MySecurePassword123!'),
        ]);

        $token = $user->createToken('test_token')->plainTextToken;

        $response = $this->withHeaders([
            'Authorization' => 'Bearer ' . $token,
        ])->getJson('/api/user');

        $response->assertStatus(200)
            ->assertJson([
                'status' => 'success',
                'data' => [
                    'email' => 'jane@example.com',
                ]
            ]);
    }

    /**
     * 測試登出 API 可廢除 Token。
     */
    public function test_user_can_logout_successfully(): void
    {
        $user = User::create([
            'name' => 'Jane Doe',
            'email' => 'jane@example.com',
            'password' => Hash::make('MySecurePassword123!'),
        ]);

        $token = $user->createToken('test_token')->plainTextToken;

        $response = $this->withHeaders([
            'Authorization' => 'Bearer ' . $token,
        ])->postJson('/api/logout');

        $response->assertStatus(200)
            ->assertJson([
                'status' => 'success',
                'message' => 'Successfully logged out'
            ]);

        // 忘記快取的認證狀態，以模擬下一次全新的 Request
        \Illuminate\Support\Facades\Auth::forgetUser();

        // 驗證登出後，原本的 Token 無法再使用
        $profileResponse = $this->withHeaders([
            'Authorization' => 'Bearer ' . $token,
        ])->getJson('/api/user');

        $profileResponse->assertStatus(401);
    }

    /**
     * 測試一般會員（預設 role 為 member）無法存取管理員後台。
     */
    public function test_member_cannot_access_admin_dashboard(): void
    {
        $user = User::create([
            'name' => 'Member User',
            'email' => 'member@example.com',
            'password' => Hash::make('MySecurePassword123!'),
        ]);

        $token = $user->createToken('test_token')->plainTextToken;

        $response = $this->withHeaders([
            'Authorization' => 'Bearer ' . $token,
        ])->getJson('/api/admin/dashboard');

        $response->assertStatus(403)
            ->assertJson([
                'status' => 'error',
                'message' => 'Forbidden: You do not have the required permissions.'
            ]);
    }

    /**
     * 測試管理員（role 為 admin）可存取管理員後台。
     */
    public function test_admin_can_access_admin_dashboard(): void
    {
        $user = User::create([
            'name' => 'Admin User',
            'email' => 'admin@example.com',
            'password' => Hash::make('MySecurePassword123!'),
        ]);
        $user->role = 'admin';
        $user->save();

        $token = $user->createToken('test_token')->plainTextToken;

        $response = $this->withHeaders([
            'Authorization' => 'Bearer ' . $token,
        ])->getJson('/api/admin/dashboard');

        $response->assertStatus(200)
            ->assertJsonStructure(['status', 'message', 'data' => ['user']]);
    }

    /**
     * 測試一般會員無法存取 VIP 內容。
     */
    public function test_member_cannot_access_vip_content(): void
    {
        $user = User::create([
            'name' => 'Member User',
            'email' => 'member2@example.com',
            'password' => Hash::make('MySecurePassword123!'),
        ]);

        $token = $user->createToken('test_token')->plainTextToken;

        $response = $this->withHeaders([
            'Authorization' => 'Bearer ' . $token,
        ])->getJson('/api/vip/content');

        $response->assertStatus(403);
    }

    /**
     * 測試 VIP 使用者（role 為 vip）可存取 VIP 內容。
     */
    public function test_vip_can_access_vip_content(): void
    {
        $user = User::create([
            'name' => 'VIP User',
            'email' => 'vip@example.com',
            'password' => Hash::make('MySecurePassword123!'),
        ]);
        $user->role = 'vip';
        $user->save();

        $token = $user->createToken('test_token')->plainTextToken;

        $response = $this->withHeaders([
            'Authorization' => 'Bearer ' . $token,
        ])->getJson('/api/vip/content');

        $response->assertStatus(200)
            ->assertJsonStructure(['status', 'message', 'data' => ['user']]);
    }

    /**
     * 測試管理員亦可存取 VIP 內容。
     */
    public function test_admin_can_access_vip_content(): void
    {
        $user = User::create([
            'name' => 'Admin User',
            'email' => 'admin2@example.com',
            'password' => Hash::make('MySecurePassword123!'),
        ]);
        $user->role = 'admin';
        $user->save();

        $token = $user->createToken('test_token')->plainTextToken;

        $response = $this->withHeaders([
            'Authorization' => 'Bearer ' . $token,
        ])->getJson('/api/vip/content');

        $response->assertStatus(200);
    }

    /**
     * 測試使用者註冊後，會觸發發送驗證信通知。
     */
    public function test_user_receives_verification_email_upon_registration(): void
    {
        \Illuminate\Support\Facades\Notification::fake();

        $this->postJson('/api/register', [
            'name' => 'Verify User',
            'email' => 'verify@example.com',
            'password' => 'SecurePassword123!',
            'password_confirmation' => 'SecurePassword123!',
        ]);

        $user = User::where('email', 'verify@example.com')->first();

        \Illuminate\Support\Facades\Notification::assertSentTo(
            $user,
            \Illuminate\Auth\Notifications\VerifyEmail::class
        );
    }

    /**
     * 測試使用有效的安全簽章 URL 可成功驗證信箱。
     */
    public function test_user_can_verify_email_with_valid_signed_url(): void
    {
        $user = User::create([
            'name' => 'Verify User',
            'email' => 'verify@example.com',
            'password' => Hash::make('MySecurePassword123!'),
        ]);

        $this->assertNull($user->email_verified_at);

        // 產生安全簽章驗證連結 (我們在 AppServiceProvider 內有自訂)
        $verificationUrl = \Illuminate\Support\Facades\URL::temporarySignedRoute(
            'verification.verify',
            now()->addMinutes(60),
            [
                'id' => $user->id,
                'hash' => sha1($user->email),
            ]
        );

        $response = $this->getJson($verificationUrl);

        $response->assertStatus(200)
            ->assertJson([
                'status' => 'success',
                'message' => 'Email verified successfully'
            ]);

        $this->assertNotNull($user->fresh()->email_verified_at);
    }

    /**
     * 測試使用無效的安全簽章 URL 會被拒絕驗證。
     */
    public function test_user_cannot_verify_email_with_invalid_signature(): void
    {
        $user = User::create([
            'name' => 'Verify User',
            'email' => 'verify@example.com',
            'password' => Hash::make('MySecurePassword123!'),
        ]);

        // 手動構造一個不合法的連結 (少簽章參數或是簽章參數錯誤)
        $invalidUrl = "/api/email/verify/{$user->id}/" . sha1($user->email);

        $response = $this->getJson($invalidUrl);

        // 簽章無效應回傳 403 Forbidden 錯誤
        $response->assertStatus(403);
    }

    /**
     * 測試重新發送信箱驗證通知。
     */
    public function test_user_can_resend_verification_notification(): void
    {
        \Illuminate\Support\Facades\Notification::fake();

        $user = User::create([
            'name' => 'Verify User',
            'email' => 'verify@example.com',
            'password' => Hash::make('MySecurePassword123!'),
        ]);

        $token = $user->createToken('test_token')->plainTextToken;

        $response = $this->withHeaders([
            'Authorization' => 'Bearer ' . $token,
        ])->postJson('/api/email/verification-notification');

        $response->assertStatus(200)
            ->assertJson([
                'status' => 'success',
                'message' => 'Verification link sent successfully'
            ]);

        \Illuminate\Support\Facades\Notification::assertSentTo(
            $user,
            \Illuminate\Auth\Notifications\VerifyEmail::class
        );
    }

    /**
     * 測試使用者可請求密碼重設連結信。
     */
    public function test_user_can_request_password_reset_link(): void
    {
        \Illuminate\Support\Facades\Notification::fake();

        $user = User::create([
            'name' => 'Jane Doe',
            'email' => 'jane@example.com',
            'password' => Hash::make('MySecurePassword123!'),
        ]);

        $response = $this->postJson('/api/forgot-password', [
            'email' => 'jane@example.com',
        ]);

        $response->assertStatus(200)
            ->assertJson([
                'status' => 'success',
            ]);

        \Illuminate\Support\Facades\Notification::assertSentTo(
            $user,
            \Illuminate\Auth\Notifications\ResetPassword::class
        );
    }

    /**
     * 測試使用者可透過合法的 Token 成功重設密碼，且重設後其舊 API Token 已全數廢除。
     */
    public function test_user_can_reset_password_with_valid_token(): void
    {
        $user = User::create([
            'name' => 'Jane Doe',
            'email' => 'jane@example.com',
            'password' => Hash::make('MyOldPassword123!'),
        ]);

        // 建立一些舊的 API token，模擬登入狀態
        $oldToken1 = $user->createToken('device_1')->plainTextToken;
        $oldToken2 = $user->createToken('device_2')->plainTextToken;
        $this->assertCount(2, $user->tokens);

        // 生成重設 Token
        $token = \Illuminate\Support\Facades\Password::broker()->createToken($user);

        $response = $this->postJson('/api/reset-password', [
            'token' => $token,
            'email' => 'jane@example.com',
            'password' => 'NewSecurePassword123!',
            'password_confirmation' => 'NewSecurePassword123!',
        ]);

        $response->assertStatus(200)
            ->assertJson([
                'status' => 'success',
            ]);

        // 驗證密碼在資料庫已更新，舊密碼無法登入，但新密碼可以
        $this->assertTrue(Hash::check('NewSecurePassword123!', $user->fresh()->password));

        // 驗證安全防禦限制：該使用者所有舊 API Token 皆已被全數廢除
        $this->assertCount(0, $user->fresh()->tokens);

        // 驗證可用新密碼登入
        $loginResponse = $this->postJson('/api/login', [
            'email' => 'jane@example.com',
            'password' => 'NewSecurePassword123!',
        ]);
        $loginResponse->assertStatus(200);
    }

    /**
     * 測試使用不合法的 Token 重設密碼會被拒絕。
     */
    public function test_user_cannot_reset_password_with_invalid_token(): void
    {
        $user = User::create([
            'name' => 'Jane Doe',
            'email' => 'jane@example.com',
            'password' => Hash::make('MyOldPassword123!'),
        ]);

        $response = $this->postJson('/api/reset-password', [
            'token' => 'invalid-token',
            'email' => 'jane@example.com',
            'password' => 'NewSecurePassword123!',
            'password_confirmation' => 'NewSecurePassword123!',
        ]);

        $response->assertStatus(400)
            ->assertJson([
                'status' => 'error',
            ]);

        $this->assertTrue(Hash::check('MyOldPassword123!', $user->fresh()->password));
    }

    /**
     * 測試密碼重設時，若密碼長度不足 12 位元會驗證失敗。
     */
    public function test_user_cannot_reset_password_with_too_short_password(): void
    {
        $user = User::create([
            'name' => 'Jane Doe',
            'email' => 'jane@example.com',
            'password' => Hash::make('MyOldPassword123!'),
        ]);

        $token = \Illuminate\Support\Facades\Password::broker()->createToken($user);

        $response = $this->postJson('/api/reset-password', [
            'token' => $token,
            'email' => 'jane@example.com',
            'password' => 'Short1!',
            'password_confirmation' => 'Short1!',
        ]);

        $response->assertStatus(422)
            ->assertJsonValidationErrors(['password']);
    }
}
