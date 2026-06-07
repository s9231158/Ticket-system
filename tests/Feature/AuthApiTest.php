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
}
