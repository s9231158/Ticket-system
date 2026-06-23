<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Jobs\ProcessTicketOrder;
use App\Models\Ticket;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Redis;
use Illuminate\Support\Facades\Validator;

class TicketController extends Controller
{
    /**
     * 初始化票券庫存與 Redis 緩存
     *
     * @param  \Illuminate\Http\Request  $request
     * @return \Illuminate\Http\JsonResponse
     */
    public function initInventory(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'ticket_id' => ['required', 'integer', 'exists:tickets,id'],
            'stock' => ['required', 'integer', 'min:0'],
        ]);

        if ($validator->fails()) {
            return response()->json([
                'status' => 'error',
                'message' => 'Validation failed',
                'errors' => $validator->errors()
            ], 422);
        }

        $ticketId = $request->ticket_id;
        $stock = $request->stock;

        // 1. 更新資料庫庫存
        $ticket = Ticket::find($ticketId);
        $ticket->update([
            'total_stock' => $stock,
            'remaining_stock' => $stock
        ]);

        // 2. 更新 Redis 庫存緩存
        $stockKey = "ticket:stock:{$ticketId}";
        Redis::set($stockKey, $stock);

        // 3. 清空該票券已搶購的使用者清單 (Redis Set)
        $grabbedKey = "ticket:grabbed:{$ticketId}";
        Redis::del($grabbedKey);

        return response()->json([
            'status' => 'success',
            'message' => 'Inventory initialized successfully.',
            'data' => [
                'ticket_id' => $ticketId,
                'stock' => $stock
            ]
        ], 200);
    }

    /**
     * 呼叫搶票 API (Redis+Lua 一級快速扣庫存)
     *
     * @param  \Illuminate\Http\Request  $request
     * @param  int  $id
     * @return \Illuminate\Http\JsonResponse
     */
    public function grab(Request $request, $id)
    {
        $userId = $request->user()->id;

        // 定義 Lua 腳本以保證檢查重複、剩餘庫存與扣減之原子性 (Atomicity)
        $luaScript = <<<LUA
            local stockKey = KEYS[1]
            local grabbedKey = KEYS[2]
            local userId = ARGV[1]

            -- 1. 檢查使用者是否已存在已搶購集合中 (防重複搶票)
            local isGrabbed = redis.call('sismember', grabbedKey, userId)
            if isGrabbed == 1 then
                return -1
            end

            -- 2. 檢查目前庫存是否大於 0
            local currentStock = redis.call('get', stockKey)
            if not currentStock or tonumber(currentStock) <= 0 then
                return 0
            end

            -- 3. 原子性扣減 Redis 庫存，並將使用者加入已搶購集合中
            redis.call('decr', stockKey)
            redis.call('sadd', grabbedKey, userId)
            return 1
LUA;

        // 執行 Lua 腳本
        $result = Redis::eval(
            $luaScript,
            2,
            "ticket:stock:{$id}",
            "ticket:grabbed:{$id}",
            $userId
        );

        if ($result === -1) {
            return response()->json([
                'status' => 'error',
                'message' => 'You have already grabbed a ticket for this event.'
            ], 400);
        }

        if ($result === 0) {
            return response()->json([
                'status' => 'error',
                'message' => 'Tickets are sold out.'
            ], 400);
        }

        // 4. 成功扣到 Redis 庫存，拋出非同步 Job 到 Redis Queue，排隊處理資料庫寫入
        ProcessTicketOrder::dispatch($userId, (int)$id);

        return response()->json([
            'status' => 'processing',
            'message' => 'Request is being processed. Please wait for notification.'
        ], 202);
    }
}
