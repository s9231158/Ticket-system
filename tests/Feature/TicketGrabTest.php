<?php

namespace Tests\Feature;

use App\Jobs\ProcessTicketOrder;
use App\Models\Ticket;
use App\Models\User;
use App\Models\Order;
use App\Events\TicketGrabbed;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Redis;
use Tests\TestCase;

class TicketGrabTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        // 清除 Redis 測試鍵
        Redis::flushall();
    }

    /**
     * 測試 Redis 限流防刷。
     */
    public function test_api_rate_limiting_prevents_spamming(): void
    {
        $user = User::factory()->create();
        $ticket = Ticket::create([
            'title' => 'Concert Ticket',
            'total_stock' => 10,
            'remaining_stock' => 10,
            'price' => 100.00
        ]);

        // 初始化庫存
        $this->actingAs($user)->postJson('/api/tickets/init', [
            'ticket_id' => $ticket->id,
            'stock' => 10
        ]);

        // 第一個請求應順利通過 (202)
        $response1 = $this->actingAs($user)->postJson("/api/tickets/{$ticket->id}/grab");
        $response1->assertStatus(202);

        // 一秒內重複請求應被限流 (429)
        $response2 = $this->actingAs($user)->postJson("/api/tickets/{$ticket->id}/grab");
        $response2->assertStatus(429)
            ->assertJson([
                'status' => 'error',
                'message' => 'Too Many Requests. Please wait a moment.'
            ]);
    }

    /**
     * 測試 Lua 極速扣減 Redis 庫存。
     */
    public function test_lua_atomically_deducts_inventory(): void
    {
        Queue::fake();

        $user = User::factory()->create();
        $ticket = Ticket::create([
            'title' => 'Concert Ticket',
            'total_stock' => 1,
            'remaining_stock' => 1,
            'price' => 100.00
        ]);

        // 初始化 Redis 庫存為 1
        $this->actingAs($user)->postJson('/api/tickets/init', [
            'ticket_id' => $ticket->id,
            'stock' => 1
        ]);

        // 成功扣減
        $response = $this->actingAs($user)->postJson("/api/tickets/{$ticket->id}/grab");
        $response->assertStatus(202)
            ->assertJson([
                'status' => 'processing',
            ]);

        Queue::assertPushed(ProcessTicketOrder::class);

        // 清除限流緩存以利重複測試
        Redis::del('throttle:ticket_grab:' . $user->id);

        // 重重複搶票應回傳錯誤
        $response = $this->actingAs($user)->postJson("/api/tickets/{$ticket->id}/grab");
        $response->assertStatus(400)
            ->assertJson([
                'status' => 'error',
                'message' => 'You have already grabbed a ticket for this event.'
            ]);

        // 建立另一個使用者來搶票，此時 Redis 庫存已被扣為 0
        $user2 = User::factory()->create();
        $response = $this->actingAs($user2)->postJson("/api/tickets/{$ticket->id}/grab");
        $response->assertStatus(400)
            ->assertJson([
                'status' => 'error',
                'message' => 'Tickets are sold out.'
            ]);
    }

    /**
     * 測試非同步 Job 與悲觀鎖防止資料庫超賣。
     */
    public function test_job_processes_order_with_pessimistic_lock(): void
    {
        Event::fake();

        $ticket = Ticket::create([
            'title' => 'Concert Ticket',
            'total_stock' => 5,
            'remaining_stock' => 5,
            'price' => 100.00
        ]);

        // 建立 6 個使用者
        $users = User::factory()->count(6)->create();

        // 模擬 6 個排隊的非同步 Job (但實際庫存只有 5)
        foreach ($users as $user) {
            $job = new ProcessTicketOrder($user->id, $ticket->id);
            $job->handle();
        }

        // 驗證剩餘庫存為 0 (不可為負數)
        $this->assertEquals(0, $ticket->fresh()->remaining_stock);

        // 驗證建立成功的訂單剛好為 5 筆
        $successOrdersCount = Order::where('ticket_id', $ticket->id)->where('status', 'success')->count();
        $this->assertEquals(5, $successOrdersCount);

        // 驗證建立失敗的訂單剛好為 1 筆
        $failedOrdersCount = Order::where('ticket_id', $ticket->id)->where('status', 'failed')->count();
        $this->assertEquals(1, $failedOrdersCount);

        // 驗證有發送廣播事件
        Event::assertDispatched(TicketGrabbed::class);
    }
}
