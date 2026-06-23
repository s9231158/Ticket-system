<?php

namespace App\Jobs;

use App\Events\TicketGrabbed;
use App\Models\Order;
use App\Models\Ticket;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\DB;

class ProcessTicketOrder implements ShouldQueue
{
    use Queueable, InteractsWithQueue, SerializesModels;

    protected $userId;
    protected $ticketId;

    /**
     * Create a new job instance.
     */
    public function __construct(int $userId, int $ticketId)
    {
        $this->userId = $userId;
        $this->ticketId = $ticketId;
    }

    /**
     * Execute the job.
     */
    public function handle(): void
    {
        DB::transaction(function () {
            // 1. 重複防護：檢查該使用者是否已對此票券建立了成功訂單
            $exists = Order::where('user_id', $this->userId)
                ->where('ticket_id', $this->ticketId)
                ->where('status', 'success')
                ->exists();

            if ($exists) {
                return;
            }

            // 2. 悲觀鎖定：取得最新資料庫庫存並進行行級鎖定
            $ticket = Ticket::lockForUpdate()->find($this->ticketId);

            if ($ticket && $ticket->remaining_stock > 0) {
                // 3. 扣減庫存
                $ticket->decrement('remaining_stock');

                // 4. 建立訂單
                $order = Order::create([
                    'user_id' => $this->userId,
                    'ticket_id' => $this->ticketId,
                    'order_no' => 'TK' . now()->format('YmdHis') . str_pad((string)random_int(0, 9999), 4, '0', STR_PAD_LEFT),
                    'price' => $ticket->price,
                    'status' => 'success',
                ]);

                // 5. 廣播搶票成功事件
                event(new TicketGrabbed($this->userId, $this->ticketId, 'success', $order));
            } else {
                // 庫存不足，建立失敗訂單
                $order = Order::create([
                    'user_id' => $this->userId,
                    'ticket_id' => $this->ticketId,
                    'order_no' => 'TK' . now()->format('YmdHis') . str_pad((string)random_int(0, 9999), 4, '0', STR_PAD_LEFT),
                    'price' => $ticket ? $ticket->price : 0.00,
                    'status' => 'failed',
                ]);

                // 廣播搶票失敗事件
                event(new TicketGrabbed($this->userId, $this->ticketId, 'failed', $order));
            }
        });
    }
}
