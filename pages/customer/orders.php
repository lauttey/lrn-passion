<?php
/**
 * Customer: My orders. Each order is a card (ongoing ones show their progress, finished ones a Rate button).
 * A card opens the order: progress, items, delivery, payment and its receipt. The chat button on a card (or on the
 * order) opens that order's chat with the café in a pop-up.
 */
require dirname(__DIR__, 2) . '/includes/bootstrap.php';
$me = require_page('customer.orders');
$id = (int) ($_GET['id'] ?? 0);
$images = [];
foreach (catalog(true) as $p) {
    $images[(int) $p['product_id']] = url(product_image($p));
}

$active = 'customer.orders';
$show_cart = false;
$page_js = ['scripts/chat.js', 'scripts/pages/orders.js'];

if ($id) {
    $order = order_full($id);
    if (!$order || (int) $order['customer_id'] !== (int) $me['user_id']) {
        flash('That order was not found.', 'error');
        redirect('pages/customer/orders.php');
    }
    $code = $order['status_code'];
    $page_title = $order['order_number'];
    $page_subtitle = '<a href="' . e(url('pages/customer/orders.php')) . '">My orders</a> · ' . e(type_label($order['order_type'])) . ' · placed ' . e(fmt_datetime($order['placed_at'] ?? $order['created_at']));
    $page_data = ['order' => ['id' => (int) $order['order_id'], 'number' => $order['order_number'], 'status' => $code]];
    $headline = [
        'AWAITING_PAYMENT' => ['Waiting for your payment', $order['payment_status'] === 'FAILED' ? 'The last payment didn\'t go through. Try again, or cancel the order.' : 'Finish paying with PayMongo and the order is placed right away.'],
        'PLACED' => ['Order placed', order_start_at($order) > now()
            ? 'Passion is closed now. The scholars will start on it when they open, ' . when_text(order_start_at($order)) . '. You can still cancel it.'
            : 'The scholars will start on it in a few minutes. You can still cancel it.'],
        'PREPARING' => ['Being prepared', $order['frozen_pieces'] ? 'Part of it is baked from frozen, so it takes a little longer.' : 'The scholars are preparing your order now.'],
        'READY' => [ready_label($order['order_type']), $order['order_type'] === 'DELIVERY' ? 'A runner is on the way' . (!empty($order['delivery']['runner_id']) ? ': ' . user_name((int) $order['delivery']['runner_id']) : '') . '.' : 'It\'s waiting at the counter.'],
        'COMPLETED' => ['Complete', 'Enjoy! How was it? Rating is optional and helps the scholars.'],
        'RATED' => ['Complete and rated', 'Thank you for rating this order.'],
        'CANCELLED' => ['Cancelled', $order['cancel_reason'] ?: 'This order was cancelled.'],
    ][$code];
    require ROOT_PATH . '/components/app-start.php';
    ?>
    <div class="odetail odetail-single">
        <div class="odetail-main">
            <section class="track-card">
                <div class="track-head">
                    <div><h2><?= e($headline[0]) ?></h2><p><?= e($headline[1]) ?></p></div>
                    <?= order_badge($order) ?>
                </div>
                <?php if ($code !== 'AWAITING_PAYMENT'): ?><?= journey_html($order['journey']) ?><?php endif; ?>
                <?php if ($code === 'RATED' && $order['rating']): ?>
                    <div class="notice" style="margin-top:16px"><?= stars_html((int) $order['rating']['rating']) ?><span><?= e($order['rating']['comment'] ?: 'No comment') ?></span></div>
                <?php endif; ?>
                <div class="track-actions">
                    <?php if ($code === 'AWAITING_PAYMENT'): ?><button class="btn btn-primary" data-retry-pay="<?= (int) $order['order_id'] ?>"><?= icon('card') ?>Pay <?= money($order['total_amount']) ?> with PayMongo</button><?php endif; ?>
                    <?php if ($code === 'COMPLETED'): ?><button class="btn btn-primary" data-rate="<?= (int) $order['order_id'] ?>" data-number="<?= e($order['order_number']) ?>"><?= icon('star') ?>Rate this order</button><?php endif; ?>
                    <?php if (in_array($code, ['AWAITING_PAYMENT', 'PLACED'], true)): ?><button class="btn btn-danger" data-cancel="<?= (int) $order['order_id'] ?>" data-number="<?= e($order['order_number']) ?>">Cancel order</button><?php endif; ?>
                    <?php if ($code !== 'AWAITING_PAYMENT'): ?><?= chat_button($order, unread_map((int) $me['user_id'], 'CUSTOMER')[(int) $order['order_id']] ?? 0, 'btn btn-chat') ?><?php endif; ?>
                    <?= receipt_buttons($order) ?>
                    <a class="btn btn-ghost" href="<?= e(page_url('customer.order') . '?reorder=' . (int) $order['order_id']) ?>"><?= icon('refresh') ?>Order again</a>
                </div>
            </section>
            <?php $detail_for = 'customer';
            require ROOT_PATH . '/components/order-detail.php'; ?>
        </div>
    </div>
    <?php
    require ROOT_PATH . '/components/app-end.php';
    exit;
}

$mine = customer_orders((int) $me['user_id']);
$page_title = 'My orders';
$page_subtitle = count($mine['ongoing']) ? count($mine['ongoing']) . ' on the way · tap an order to follow it, or the chat button to chat with Passion staff' : 'Tap an order to see it and get its receipt, or the chat button to chat with Passion staff';
require ROOT_PATH . '/components/app-start.php';

function order_card(array $o, array $images, bool $live): string
{
    $thumbs = '';
    foreach (array_slice($o['items'], 0, 4) as $it) {
        $thumbs .= '<span><img src="' . e($images[(int) $it['product_id']] ?? '') . '" alt=""></span>';
    }
    $href = url('pages/customer/orders.php?id=' . $o['order_id']);
    $h = '<a class="ocard' . ($live ? ' ocard-live' : '') . '" href="' . e($href) . '">';
    $h .= '<div class="ocard-top"><div><div class="ocard-no">' . e($o['order_number']) . '</div><div class="ocard-when">' . e(fmt_datetime($o['placed_at'] ?? $o['created_at'])) . ' · ' . e(type_label($o['order_type'])) . '</div></div>' . order_badge($o) . '</div>';
    if ($live && $o['status_code'] !== 'AWAITING_PAYMENT') {
        $h .= journey_html($o['journey'], 'mini');
    }
    if ($o['status_code'] === 'READY' && $o['order_type'] === 'DELIVERY' && $o['runner_name']) {
        $h .= '<p class="ocard-runner">' . icon('truck') . 'On its way with ' . e(first_word($o['runner_name'])) . '</p>';
    }
    $h .= '<div class="ocard-thumbs">' . $thumbs . '</div><p class="ocard-items">' . e(items_summary($o['items'], 3)) . '</p>';
    $h .= '<div class="ocard-foot"><span class="ocard-total">' . money($o['total_amount']) . '</span>';
    if ($o['status_code'] !== 'AWAITING_PAYMENT') {
        $h .= chat_button($o, (int) $o['unread'], 'ocard-chat', false);
    }
    if (!$live && $o['status_code'] !== 'AWAITING_PAYMENT') {
        // same items back in the cart (the card itself is a link, so this is a button the page script follows)
        $h .= '<button type="button" class="btn btn-sm btn-ghost reorder-btn" data-reorder="' . e(page_url('customer.order') . '?reorder=' . (int) $o['order_id']) . '" title="Put the same items in your cart">' . icon('refresh') . 'Order again</button>';
    }
    if ($o['status_code'] === 'COMPLETED') {
        $h .= '<button type="button" class="btn btn-sm btn-primary rate-btn" data-rate="' . (int) $o['order_id'] . '" data-number="' . e($o['order_number']) . '">' . icon('star') . 'Rate</button>';
    } elseif ($o['status_code'] === 'RATED' && $o['rating']) {
        $h .= stars_html((int) $o['rating']['rating']);
    } elseif ($o['status_code'] === 'AWAITING_PAYMENT') {
        $h .= '<span class="small" style="color:var(--warn);font-weight:700">Finish paying</span>';
    }
    return $h . '</div></a>';
}
?>
<div data-orders-root<?= $mine['ongoing'] ? ' data-live-orders' : '' ?>>
    <?php if (!$mine['ongoing'] && !$mine['past']): ?>
        <?= empty_state('No orders yet', 'Your orders show up here with their progress, and you can chat with the café about each one.', '<a class="btn btn-primary" href="' . e(page_url('customer.order')) . '">Start an order</a>', 'receipt') ?>
    <?php endif; ?>
    <?php if ($mine['ongoing']): ?>
    <div class="orders-alerts" data-alerts-prompt data-alerts-big hidden></div>
    <section class="sec">
        <div class="sec-head"><h2>On the way</h2></div>
        <div class="ocards">
            <?php foreach ($mine['ongoing'] as $o): ?><?= order_card($o, $images, true) ?><?php endforeach; ?>
        </div>
    </section>
    <?php endif; ?>
    <?php if ($mine['past']):
        // collapsed while something is on the way (so the live orders stay on top); the newest few show, the rest behind a button
        $toRate = count(array_filter($mine['past'], fn ($o) => $o['status_code'] === 'COMPLETED'));
        $first = 6; ?>
    <details class="sec past-orders"<?= $mine['ongoing'] ? '' : ' open' ?>>
        <summary class="sec-head past-head"><span class="past-chevron"><?= icon('chevron-down') ?></span><h2>Past orders</h2>
            <p><?= count($mine['past']) ?> order<?= count($mine['past']) === 1 ? '' : 's' ?><?= $toRate ? ' · ' . $toRate . ' to rate' : '' ?></p></summary>
        <div class="ocards">
            <?php foreach ($mine['past'] as $i => $o): ?><?= $i === $first ? '</div><div class="ocards past-more" data-past-more hidden>' : '' ?><?= order_card($o, $images, false) ?><?php endforeach; ?>
        </div>
        <?php if (count($mine['past']) > $first): ?>
        <p class="past-more-row"><button type="button" class="btn" data-show-past><?= icon('chevron-down') ?>Show <?= count($mine['past']) - $first ?> older order<?= count($mine['past']) - $first === 1 ? '' : 's' ?></button></p>
        <?php endif; ?>
    </details>
    <?php endif; ?>
</div>
<?php require ROOT_PATH . '/components/app-end.php'; ?>
