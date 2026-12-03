<?php
/**
 * Staff: the live order board. Orders move Order placed → Preparing → Ready / Out for delivery → Done.
 * A ticket shows its number, how long it has waited (green, amber, red), the customer and items, a chat button and
 * one big Next step button; clicking it opens the whole order in a pop-up
 * (components/order-popup.php). Each column scrolls on its own. The page checks for changes every few
 * seconds and redraws only the board.
 *   ?id=123             open that order's pop-up on load
 *   ?partial=board      JSON: the board HTML (used by the refresh)
 *   ?popup=123          JSON: the pop-up HTML for one order
 * Layouts (Board / List / Table / Tiles) are kept per browser (cookie passion_layout_staff-orders). A new order
 * plays a chime, flashes the tab title and shows a desktop notification when allowed (scripts/pages/board.js).
 */
require dirname(__DIR__, 2) . '/includes/bootstrap.php';
$me = require_page('staff.orders');
require ROOT_PATH . '/components/order-popup.php';

order_popup_serve($me);

$layout = chosen_layout('staff-orders', BOARD_LAYOUTS, 'board');
if (isset($_GET['partial'])) {
    $queue = staff_queue((int) $me['user_id']);
    json_out(['ok' => true, 'html' => render_board($queue, $layout), 'placed' => count($queue['PLACED']), 'awaiting' => count(awaiting_orders()), 'version' => queue_version()]);
}
$queue = staff_queue((int) $me['user_id']);
$awaiting = awaiting_orders();
$active = 'staff.orders';
$page_title = 'Orders';
$page_subtitle = '<span class="live-dot" data-live>Live</span> · ' . count($queue['PLACED']) . ' new, ' . count($queue['PREPARING']) . ' preparing, ' . count($queue['READY']) . ' ready';
$page_actions = '<a class="btn" href="' . e(page_url('staff.pos')) . '">' . icon('register') . '<span class="btn-label">New POS order</span></a>';
$page_js = ['scripts/chat.js', 'scripts/order-popup.js', 'scripts/pages/board.js'];
$page_data = ['version' => queue_version(), 'open' => (int) ($_GET['id'] ?? 0), 'self' => url('pages/staff/orders.php'),
    'runners' => delivery_runners(), 'me' => (int) $me['user_id']];
$page_class = 'page-board';
require ROOT_PATH . '/components/app-start.php';
?>
<div class="board-tools">
    <div class="segmented" role="radiogroup" aria-label="Show orders">
        <?php foreach (['' => 'All', 'DELIVERY' => 'Delivery', 'PICKUP' => 'Pick up', 'DINE_IN' => 'Dine in'] as $v => $l): ?>
        <label><input type="radio" name="board-type" value="<?= e($v) ?>"<?= $v === '' ? ' checked' : '' ?>><span><?= $v ? icon(type_icon($v)) : '' ?><?= e($l) ?></span></label>
        <?php endforeach; ?>
    </div>
    <div class="search-box"><?= icon('search') ?><input class="input" type="search" placeholder="Order number or name" data-board-search aria-label="Find an order"></div>
    <?php if ($awaiting): ?>
    <details class="dropdown await-drop">
        <summary class="btn btn-sm"><?= icon('clock') ?><?= count($awaiting) ?> waiting for PayMongo</summary>
        <div class="dropdown-panel await-panel">
            <p class="small muted">Orders appear on the board once PayMongo confirms the payment.</p>
            <?php foreach ($awaiting as $a): ?>
            <div class="await-row">
                <div class="grow"><strong><?= e($a['order_number']) ?></strong> · <?= e($a['customer_first_name'] . ' ' . $a['customer_last_name']) ?>
                    <small><?= e(channel_label($a['order_channel'])) ?> · <?= money($a['total_amount']) ?> · <?= e(rel_time($a['created_at'])) ?><?= $a['payment_status'] === 'FAILED' ? ' · last try failed' : '' ?></small></div>
                <button type="button" class="btn btn-sm" data-open="<?= (int) $a['order_id'] ?>">Open</button>
            </div>
            <?php endforeach; ?>
        </div>
    </details>
    <?php endif; ?>
    <span class="grow"></span>
    <button type="button" class="btn btn-sm btn-ghost sound-toggle" data-sound-toggle aria-pressed="true" title="Play a sound and flash the tab when a new order comes in"><?= icon('bell') ?><span>Sound on</span></button>
    <?= layout_switcher('staff-orders', BOARD_LAYOUTS, $layout) ?>
    <span class="small muted" data-updated>Updated <?= e(date('g:i A')) ?></span>
</div>

<div class="board-switch segmented" role="radiogroup" aria-label="Column">
    <?php foreach (['PLACED' => 'New', 'PREPARING' => 'Preparing', 'READY' => 'Ready', 'DONE' => 'Done'] as $k => $l): ?>
    <label><input type="radio" name="board-col" value="<?= $k ?>"<?= $k === 'PLACED' ? ' checked' : '' ?>><span><?= e($l) ?> <b data-col-count="<?= $k ?>"><?= count($queue[$k]) ?></b></span></label>
    <?php endforeach; ?>
</div>

<div data-board-wrap data-show="PLACED" data-layout-target="staff-orders" data-layout="<?= e($layout) ?>"><?= render_board($queue, $layout) ?></div>

<?= order_popup_markup() ?>
<?php require ROOT_PATH . '/components/app-end.php'; ?>
