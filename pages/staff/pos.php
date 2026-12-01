<?php
/**
 * Staff POS for walk-in and phone orders. Tap products to build the ticket, then Charge opens the same
 * ordering wizard customers use: customer details, dine in / pick up / delivery, then payment.
 * Availability is the same as the customer menu (from the inventory batches).
 */
require dirname(__DIR__, 2) . '/includes/bootstrap.php';
$me = require_page('staff.pos');

$products = catalog();
$cats = array_values(array_filter(categories(), function ($c) use ($products) {
    foreach ($products as $p) {
        if ((int) $p['category_id'] === (int) $c['category_id']) {
            return true;
        }
    }
    return false;
}));
$today = today();
$rung = array_filter(rows('orders'), fn ($o) => $o['order_channel'] !== 'ONLINE' && substr($o['created_at'], 0, 10) === $today && status_code((int) $o['status_id']) !== 'CANCELLED');
$mine = array_filter($rung, fn ($o) => (int) $o['taken_by'] === (int) $me['user_id']);

$active = 'staff.pos';
$page_title = 'POS';
$page_subtitle = count($rung) . ' walk-in and phone order' . (count($rung) === 1 ? '' : 's') . ' today · ' . count($mine) . ' rung up by you';
$page_actions = '<a class="btn" href="' . e(page_url('staff.orders')) . '">' . icon('clipboard') . '<span class="btn-label">Orders board</span></a>';
$page_js = ['scripts/cart.js', 'scripts/lrn-map.js', 'scripts/gmap.js', 'scripts/wizard.js', 'scripts/pages/pos.js'];
$page_data = ['menu' => menu_for_js(), 'wizard' => wizard_data($me, 'pos'), 'cartKey' => 'passion.pos.', 'cartWord' => 'ticket', 'cartQuiet' => true];
$page_class = 'page-pos';
$wizard_mode = 'pos';
require ROOT_PATH . '/components/app-start.php';
?>
<div class="pos">
    <div class="pos-menu">
        <div class="pos-bar">
            <div class="search-box"><?= icon('search') ?><input class="input" type="search" placeholder="Find a product" data-pos-search aria-label="Find a product" aria-keyshortcuts="/"></div>
            <div class="pos-cats" role="toolbar" aria-label="Categories">
                <button type="button" class="chip" aria-pressed="true" data-pos-cat="">All</button>
                <?php foreach ($cats as $c): ?>
                <button type="button" class="chip" aria-pressed="false" data-pos-cat="<?= (int) $c['category_id'] ?>"><?= e($c['category_name']) ?></button>
                <?php endforeach; ?>
            </div>
        </div>
        <div class="pgrid pos-grid">
            <?php foreach ($products as $p): ?>
                <?= product_card($p, 'pos') ?>
            <?php endforeach; ?>
        </div>
        <p class="empty" data-pos-empty hidden>No product matches. Try another word.</p>
        <p class="avail-legend pos-legend"><span class="avail avail-ok">12 ready</span> ready to sell <span class="avail avail-slow"><?= icon('snow') ?>8 frozen</span> baked to order <span class="avail avail-out">Sold out</span> can't be sold</p>
    </div>

    <aside class="ticket" id="ticket" aria-label="Ticket">
        <div class="ticket-head">
            <h2>Ticket <span class="ticket-n" data-cart-count hidden>0</span></h2>
            <button type="button" class="link-btn small" data-ticket-clear hidden>Clear</button>
            <button type="button" class="ticket-toggle icon-btn" data-ticket-toggle aria-expanded="false" aria-controls="ticket-lines" aria-label="Show the ticket"><?= icon('chevron-up') ?></button>
        </div>
        <div class="ticket-lines" id="ticket-lines" data-ticket-lines></div>
        <div class="ticket-foot">
            <div class="sum-line"><span class="muted" data-ticket-items>No items yet</span><strong class="tabular" data-ticket-subtotal>₱0.00</strong></div>
            <p class="small faint ticket-hint">Delivery fees are added in the next step.</p>
            <button type="button" class="btn btn-primary btn-lg btn-block" data-cart-open data-ticket-charge disabled>Charge</button>
        </div>
    </aside>
</div>

<?php require ROOT_PATH . '/components/order-wizard.php'; ?>
<?php require ROOT_PATH . '/components/app-end.php'; ?>
