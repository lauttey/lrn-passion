<?php
/**
 * The order pop-up used by the staff board and order history: progress, the next step, cancel, receipt,
 * a chat button and the order's contents. scripts/order-popup.js opens it and loads it from the page
 * itself with ?popup=<order id> (handled by order_popup_serve()).
 */
require_once ROOT_PATH . '/components/board.php';

/** The pop-up's contents for one order. */
function order_popup_body(array $o, int $unread = 0): string
{
    $code = $o['status_code'];
    $live = in_array($code, ['PLACED', 'PREPARING', 'READY'], true);
    $collect = $live ? cash_to_collect($o) : 0;
    ob_start();
    ?>
    <section class="track-card drawer-track">
        <div class="track-head">
            <div>
                <h2><?= e($o['status_label']) ?></h2>
                <p><?= e(channel_label($o['order_channel'])) ?> · <?= e(type_label($o['order_type'])) ?> · placed <?= e(fmt_datetime($o['placed_at'] ?? $o['created_at'])) ?>
                    <?= $live && order_start_at($o) <= now() ? ' · ' . e(human_minutes(ticket_minutes($o))) . ' ago' : '' ?></p>
            </div>
            <?= order_badge($o) ?>
        </div>
        <?php if ($live && order_start_at($o) !== ($o['placed_at'] ?? $o['created_at'])): ?>
            <p class="notice" style="margin-bottom:12px"><?= icon('clock') ?><span>Placed while the café was closed. Start it when you open: <strong><?= e(when_text(order_start_at($o))) ?></strong>.</span></p>
        <?php endif; ?>
        <?php if ($code === 'AWAITING_PAYMENT'): ?>
            <p class="notice notice-warn"><?= icon('clock') ?><span>Waiting for PayMongo. The order moves to Order placed once the payment is confirmed.</span></p>
        <?php else: ?>
            <?= journey_html($o['journey']) ?>
        <?php endif; ?>
        <?php if ($code === 'CANCELLED'): ?>
            <p class="notice notice-bad" style="margin-top:12px"><?= icon('alert') ?><span><?= e($o['cancel_reason'] ?: 'Cancelled') ?><?= $o['cancelled_by'] ? ' · ' . e(user_name((int) $o['cancelled_by'])) : '' ?></span></p>
        <?php endif; ?>
        <div class="track-actions">
            <?php if (has_role('STAFF') && ($label = next_step_label($o))): ?>
                <button type="button" class="btn btn-primary" data-advance="<?= (int) $o['order_id'] ?>" data-number="<?= e($o['order_number']) ?>" data-step="<?= e($label) ?>"<?= $code === 'READY' && $collect > 0 ? ' data-collect="' . e(money($collect)) . '"' : '' ?><?= $code === 'PREPARING' && $o['order_type'] === 'DELIVERY' ? ' data-runner="1"' : '' ?>><?= e($label) ?><?= icon('arrow-right') ?></button>
            <?php endif; ?>
            <?php if (has_role('STAFF') && in_array($code, ['AWAITING_PAYMENT', 'PLACED', 'PREPARING'], true)): ?>
                <button type="button" class="btn btn-danger" data-cancel="<?= (int) $o['order_id'] ?>" data-number="<?= e($o['order_number']) ?>" data-paid="<?= $o['payment_status'] === 'PAID' ? 1 : 0 ?>">Cancel order</button>
            <?php endif; ?>
            <?php if ($o['customer_id']): ?>
                <?= chat_button($o, $unread, 'btn', true, 'STAFF') ?>
            <?php endif; ?>
            <a class="btn btn-ghost" href="tel:<?= e(preg_replace('/\s+/', '', $o['contact_number'])) ?>"><?= icon('phone') ?>Call <?= e($o['customer_first_name']) ?></a>
            <?php if ($code !== 'AWAITING_PAYMENT'): ?><?= receipt_buttons($o, true) ?><?php endif; ?>
        </div>
        <?php if ($collect > 0): ?>
            <p class="notice notice-warn" style="margin-top:12px"><?= icon('cash') ?><span><?= $o['order_type'] === 'DELIVERY' ? 'The runner collects ' : 'Collect ' ?><strong><?= money($collect) ?></strong> in cash when the order is handed over.</span></p>
        <?php endif; ?>
    </section>
    <dl class="kv drawer-meta">
        <dt>Customer</dt><dd><?= e(trim($o['customer_first_name'] . ' ' . $o['customer_last_name'])) ?> · <?= e($o['contact_number']) ?></dd>
        <?php if ($o['customer']): ?><dt>Account</dt><dd><?= e($o['customer']['email']) ?></dd><?php endif; ?>
        <?php if ($o['taken_by']): ?><dt>Rung up by</dt><dd><?= e(user_name((int) $o['taken_by'])) ?> (POS)</dd><?php endif; ?>
    </dl>
    <?php
    $order = $o;
    $detail_for = 'staff';
    require ROOT_PATH . '/components/order-detail.php';
    return (string) ob_get_clean();
}

/** Answers ?popup=<id> with JSON and stops; does nothing on other requests. */
function order_popup_serve(array $me): void
{
    if (!isset($_GET['popup'])) {
        return;
    }
    $o = order_full((int) $_GET['popup']);
    if (!$o) {
        json_out(['ok' => false, 'error' => 'That order was not found.'], 404);
    }
    $unread = unread_map((int) $me['user_id'], 'STAFF')[(int) $o['order_id']] ?? 0;
    json_out(['ok' => true, 'number' => $o['order_number'], 'status' => $o['status_code'], 'html' => order_popup_body($o, $unread)]);
}

/** The empty pop-up; scripts/order-popup.js fills it. */
function order_popup_markup(): string
{
    return '<dialog class="dialog dialog-wide order-pop" id="order-pop" aria-labelledby="order-pop-title">'
        . '<div class="order-pop-head"><h2 id="order-pop-title" tabindex="-1">Order</h2>'
        . '<button type="button" class="icon-btn" data-pop-close aria-label="Close the order">' . icon('x') . '</button></div>'
        . '<div class="order-pop-body" data-pop-body></div></dialog>';
}
