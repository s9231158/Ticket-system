# Laravel API 會員認證與授權系統

本專案是一個基於 Laravel 13 的後端會員系統，提供完整的身份認證 (Authentication)、角色授權控制 (Authorization)、安全信箱驗證與安全密碼重設功能。

---

## 主要功能與實作方法

### 1. 身份認證 (Authentication)
* **實作方法**：使用 **Laravel Sanctum** 作為 API Token 認證。
* **API 端點**：
  * `POST /api/register`：會員註冊。
  * `POST /api/login`：會員登入。
  * `POST /api/logout`：會員登出（廢除當前請求的 API Token）。
  * `GET /api/user`：取得目前登入的使用者資訊。
* **安全防護**：
  * **密碼強度**：註冊密碼至少需達到 12 位元（使用 `Password::min(12)` 驗證）。
  * **防列舉攻擊 (Account Enumeration)**：登入驗證失敗時，不論是帳號不存在還是密碼錯誤，皆回傳相同且模糊的錯誤訊息 (`Invalid email or password`)，以避免攻擊者探測現有帳號。

### 2. 權限與授權控制 (Authorization)
* **角色層級**：一般會員 (`member`)、VIP (`vip`) 與管理員 (`admin`)。
* **實作方法**：
  * **資料庫結構**：於 `users` 資料表加入 `role` 欄位（預設為 `'member'`）。
  * **防提權漏洞 (Privilege Escalation)**：`role` 欄位刻意排除在 User 模型的 `$fillable` (Mass Assignment) 之外，禁止透過外部參數直接寫入或竄改角色。
  * **自訂中介軟體 (Middleware)**：實作 `CheckRole` 中介軟體，並在 `bootstrap/app.php` 中註冊別名為 `role`。支援傳入單一或多個角色進行過濾。若使用者角色不符，API 將直接攔截並回傳 `403 Forbidden` 的 JSON 格式回應。
  * **受保護路由**：
    * `GET /api/admin/dashboard`：套用 `role:admin`，限管理員存取。
    * `GET /api/vip/content`：套用 `role:vip,admin`，限 VIP 與管理員存取。

### 3. 信箱安全簽章驗證 (Email Verification)
* **實作方法**：
  * **模型實作**：`User` 模型實作 `MustVerifyEmail` 介面。
  * **自動發送**：註冊成功時觸發 `Registered` 事件，系統會自動發送驗證通知信。
  * **客製化連結**：在 `AppServiceProvider` 中使用 `VerifyEmail::createUrlUsing()` 重新定義驗證 URL 格式，使其指向我們後端的 API 端點，而非預設網頁。
  * **安全簽章 URL**：使用 `URL::temporarySignedRoute()` 產生存期 60 分鐘的臨時安全簽章。
* **API 端點**：
  * `GET /api/email/verify/{id}/{hash}`：信箱驗證。套用 `signed` 中介軟體以驗證 URL 簽章是否被竄改或過期。
  * `POST /api/email/verification-notification`：供未驗證用戶手動重新發送驗證信。

### 4. 忘記密碼與密碼重設 (Password Reset)
* **實作方法**：
  * **連結客製化**：在 `AppServiceProvider` 中使用 `ResetPassword::createUrlUsing()` 自訂重設連結格式，使其帶有 `token` 與 `email` 參數指向前端的重設密碼頁面（可透過 `.env` 中的 `FRONTEND_URL` 修改主機網址）。
  * **密碼變更與安全機制**：
    * 重設密碼同樣要求強度限制（最少 12 位元）。
    * 重設成功後，**自動廢除該使用者所有的 API Token**，將其於所有裝置強行登出（Force Logout），以防止在帳號遭竊時，已被竊取的 Token 繼續保持登入狀態。
* **API 端點**：
  * `POST /api/forgot-password`：忘記密碼，發送重設密碼通知。
  * `POST /api/reset-password`：提交新密碼進行重設。

### 5. API 速率限制 (Rate Limiting / Throttling)
* **實作方法**：
  * 於 `AppServiceProvider` 中註冊 `api` 節流器，限制每分鐘最多 60 次請求。
  * 針對敏感操作（如信箱驗證、重新發送驗證信、忘記密碼、重設密碼），額外套用 `throttle:6,1` 中介軟體，限制每分鐘最多 6 次嘗試，以強化抗暴力破解及防範發信被濫用之能力。

---

## 測試與驗證

本專案附帶完整的 Feature 測試案例，涵蓋了註冊、登入、登出、角色存取權限、信箱簽章驗證、以及密碼重設安全機制等所有場景。

* **測試檔案**：[AuthApiTest.php](file:///home/s9231158/laravel-13/tests/Feature/AuthApiTest.php)
* **執行測試指令**：
  ```bash
  ./vendor/bin/sail artisan test
  ```
* **測試通過結果**：
  * 測試案例總數：22
  * 斷言數量：71
  * 結果：全部通過 (Passed)

---

## 開發環境配置

本專案使用 Laravel Sail 建立 Docker 開發環境。
1. **本機啟動服務**：
   ```bash
   ./vendor/bin/sail up -d
   ```
2. **執行資料庫遷移**：
   ```bash
   ./vendor/bin/sail php artisan migrate
   ```
3. **查看發出的驗證信/重設信**：
   專案在開發環境中使用 Mailpit。您可以開啟瀏覽器訪問 `http://localhost:8025` 以在 Mailpit 的收件匣中即時預覽與測試寄出的所有通知信件。
