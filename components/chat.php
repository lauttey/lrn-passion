<?php
/**
 * Order chat panel (text only). One thread per order: the customer and any staff who join.
 * Expects $order, $chat_side ('CUSTOMER' | 'STAFF'). Messages load and refresh through scripts/chat.js.
 */
$__closed = chat_closed($order);
$__staff = [];
foreach (rows_where('order_messages', 'order_id', $order['order_id']) as $m) {
    if ($m['sender_side'] === 'STAFF') {
        $__staff[(int) $m['sender_id']] = user_name((int) $m['sender_id']);
    }
}
?>
<section class="chat" data-chat="<?= (int) $order['order_id'] ?>" data-me="<?= (int) current_user()['user_id'] ?>" data-side="<?= e($chat_side) ?>">
    <div class="chat-head">
        <span class="avatar"><?= icon('chat') ?></span>
        <div>
            <h2><?= $chat_side === 'CUSTOMER' ? 'Chat with Passion Staff' : 'Chat with ' . e($order['customer_first_name']) ?></h2>
            <p><?= $chat_side === 'CUSTOMER' ? 'Real people: the scholars on duty reply here' : 'Everyone on staff sees this thread' ?></p>
        </div>
        <span class="chat-faces" title="<?= e(implode(', ', $__staff)) ?>">
            <?php foreach (array_slice($__staff, 0, 3) as $n): ?><span class="avatar"><?= e(initials($n)) ?></span><?php endforeach; ?>
        </span>
    </div>
    <div class="chat-log" data-chat-log aria-live="polite"><p class="chat-empty">Loading messages…</p></div>
    <?php if ($__closed): ?>
        <p class="chat-closed">This chat is closed because the order is <?= e(strtolower($order['status_label'])) ?>.</p>
    <?php else: ?>
    <form class="chat-form" data-chat-form>
        <label class="visually-hidden" for="chat-in-<?= (int) $order['order_id'] ?>">Message</label>
        <textarea class="textarea" id="chat-in-<?= (int) $order['order_id'] ?>" rows="1" maxlength="1000" placeholder="Type a message" required></textarea>
        <button class="btn btn-primary" type="submit" aria-label="Send"><?= icon('send') ?></button>
    </form>
    <?php endif; ?>
</section>
