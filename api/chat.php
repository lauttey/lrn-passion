<?php
/**
 * Per-order chat between the customer and any number of staff (text only).
 * list: messages after an id; send: add a message; status: order status and unread count; read: mark the thread read.
 */
require __DIR__ . '/_api.php';

api_run(function (array $in) {
    $me = current_user();
    if (!$me) {
        json_out(['ok' => false, 'error' => 'Your session ended. Sign in again.'], 401);
    }
    $orderId = (int) ($in['order_id'] ?? 0);
    $order = row_by('orders', 'order_id', $orderId);
    if (!$order || !chat_side($me, $order)) {
        fail('That order was not found.');
    }
    switch ($in['action'] ?? '') {
        case 'list':
            $msgs = order_messages($orderId, (int) ($in['after'] ?? 0));
            if ($msgs && !empty($in['mark_read'])) {
                chat_mark_read($me, $orderId);
            }
            return ['messages' => $msgs, 'status' => status_label($order), 'status_code' => status_code((int) $order['status_id'])];
        case 'send':
            $r = chat_send($me, $orderId, (string) ($in['body'] ?? ''));
            return $r + ['messages' => order_messages($orderId, (int) ($in['after'] ?? 0))];
        case 'status':
            // order status and how many messages this user hasn't read yet (for the chat button)
            $side = (int) ($order['customer_id'] ?? 0) === (int) $me['user_id'] ? 'CUSTOMER' : 'STAFF';
            return ['status' => status_label($order), 'status_code' => status_code((int) $order['status_id']),
                'unread' => unread_map((int) $me['user_id'], $side)[$orderId] ?? 0];
        case 'read':
            chat_mark_read($me, $orderId);
            return [];
    }
    fail('Unknown action.');
});
