<?php
/**
 * Customer Order page (the customer's landing page): featured products first, then the whole menu by category
 * with live availability. Cart opens as a pop-up from the top-right button and continues into the ordering wizard.
 */
require dirname(__DIR__, 2) . '/includes/bootstrap.php';
$me = require_page('customer.order');

$cats = categories();
$byCat = [];
$favIds = favorite_product_ids((int) $me['user_id']);
$favs = [];
$order = 0;
foreach (catalog() as $p) {
    $p['_order'] = ++$order;   // its place on the menu, so an un-starred card goes back where it was
    if (in_array((int) $p['product_id'], $favIds, true)) {
        $favs[array_search((int) $p['product_id'], $favIds, true)] = $p;   // starred: shown in Favorites, not in its category
        $byCat[(int) $p['category_id']] ??= [];
        continue;
    }
    $byCat[(int) $p['category_id']][] = $p;
}
ksort($favs);
$cats = array_values(array_filter($cats, fn ($c) => isset($byCat[(int) $c['category_id']])));
$featured = featured_products();
$live = customer_orders((int) $me['user_id'])['ongoing'];
$hour = (int) date('G');
$greet = $hour < 12 ? 'Good morning' : ($hour < 18 ? 'Good afternoon' : 'Good evening');
$hours = cafe_hours();

$active = 'customer.order';
$page_title = 'Menu';
$page_subtitle = e($greet . ', ' . $me['first_name']) . '. ' . ($hours['is_open'] ? 'Passion is open until ' . e(date('g:i A', strtotime($hours['today_close'] ?? $hours['close']))) . '.' : 'Passion is closed right now.');
$show_cart = true;
$page_js = ['scripts/cart.js', 'scripts/lrn-map.js', 'scripts/gmap.js', 'scripts/wizard.js', 'scripts/pages/order.js'];
$page_data = ['menu' => menu_for_js(), 'wizard' => wizard_data($me, 'online')];
// "Order again" from My orders: ?reorder=<order id> puts that order's items back in the cart
if (!empty($_GET['reorder'])) {
    $page_data['reorder'] = reorder_lines((int) $me['user_id'], (int) $_GET['reorder']);
}
$wizard_mode = 'online';
require ROOT_PATH . '/components/app-start.php';
?>
<?php if (!$hours['is_open']): ?>
<div class="closed-banner" role="status">
    <span class="closed-icon"><?= icon('clock') ?></span>
    <div>
        <strong>Passion is closed right now<?= $hours['today_note'] ? ' · ' . e($hours['today_note']) : '' ?></strong>
        <span><?= $hours['next_open_text'] ? 'You can still order ahead. We\'ll start on it when we open, ' . e($hours['next_open_text']) . '.' : 'Ordering opens again once the café has new opening days.' ?></span>
    </div>
</div>
<?php elseif ($hours['today']['type'] === 'HALF_DAY'): ?>
<div class="closed-banner is-half" role="status">
    <span class="closed-icon"><?= icon('clock') ?></span>
    <div>
        <strong><?= e($hours['today_note']) ?></strong>
        <span>Orders after <?= e(date('g:i A', strtotime($hours['today_close']))) ?> are prepared when we open, <?= e(when_text(next_opening(today() . ' ' . $hours['today_close'] . ':00') ?? now())) ?>.</span>
    </div>
</div>
<?php endif; ?>
<?php if ($live): $o = $live[0]; ?>
<a class="live-strip" href="<?= e(url('pages/customer/orders.php?id=' . $o['order_id'])) ?>">
    <span class="live-strip-dot"></span>
    <span class="grow"><strong><?= e($o['order_number']) ?> · <?= e($o['status_label']) ?></strong><small><?= e(items_summary($o['items'])) ?><?= count($live) > 1 ? ' · and ' . (count($live) - 1) . ' more order' . (count($live) > 2 ? 's' : '') . ' on the way' : '' ?></small></span>
    <?php if ($o['unread']): ?><span class="unread-pill"><?= icon('chat') ?><?= (int) $o['unread'] ?> new</span><?php endif; ?>
    <span class="live-strip-go">Track <?= icon('chevron-right') ?></span>
</a>
<?php endif; ?>

<nav class="catbar" aria-label="Menu sections">
    <div class="search-box"><?= icon('search') ?><input class="input" type="search" placeholder="Search the menu" data-menu-search aria-label="Search the menu"></div>
    <a class="chip chip-fav" href="#favorites" data-catlink<?= $favs ? '' : ' hidden' ?>><?= icon('star') ?>Favorites</a>
    <?php if ($featured): ?><a class="chip" href="#featured" data-catlink>Featured</a><?php endif; ?>
    <?php foreach ($cats as $c): ?>
    <a class="chip" href="#cat<?= (int) $c['category_id'] ?>" data-catlink<?= $byCat[(int) $c['category_id']] ? '' : ' hidden' ?>><?= e($c['category_name']) ?></a>
    <?php endforeach; ?>
</nav>

<section class="sec sec-fav" id="favorites" data-menu-sec data-fav-sec<?= $favs ? '' : ' hidden' ?>>
    <div class="sec-head"><h2><?= icon('star') ?>Favorites</h2><p>Your starred items. Tap the star on any item to add or remove it.</p></div>
    <div class="pgrid" data-fav-grid>
        <?php foreach ($favs as $p): ?>
            <?= product_card($p, 'order', ['fav' => true, 'order' => $p['_order']]) ?>
        <?php endforeach; ?>
    </div>
</section>

<?php if ($featured): ?>
<section class="sec" id="featured" data-menu-sec>
    <div class="sec-head"><h2>Featured</h2><p>Picked by the scholars from today's bake</p></div>
    <div class="feature-row">
        <?php foreach ($featured as $p): ?>
            <?= product_card($p, 'order', ['feature' => true, 'featured_photo' => true, 'tagline' => $p['feature']['tagline'] ?? null, 'fav' => in_array((int) $p['product_id'], $favIds, true)]) ?>
        <?php endforeach; ?>
    </div>
</section>
<?php endif; ?>

<?php foreach ($cats as $c): ?>
<section class="sec" id="cat<?= (int) $c['category_id'] ?>" data-menu-sec data-cat-sec="<?= (int) $c['category_id'] ?>"<?= $byCat[(int) $c['category_id']] ? '' : ' hidden' ?>>
    <div class="sec-head"><h2><?= e($c['category_name']) ?></h2><?php if ($c['description']): ?><p><?= e($c['description']) ?></p><?php endif; ?></div>
    <div class="pgrid">
        <?php foreach ($byCat[(int) $c['category_id']] as $p): ?>
            <?= product_card($p, 'order', ['fav' => false, 'order' => $p['_order']]) ?>
        <?php endforeach; ?>
    </div>
</section>
<?php endforeach; ?>
<p class="empty" data-search-empty hidden>Nothing on the menu matches that. Try another word.</p>

<button type="button" class="cartbar" data-cart-open data-cartbar hidden>
    <?= icon('cart') ?><span class="grow" data-cartbar-text></span><span>View cart</span>
</button>

<?php require ROOT_PATH . '/components/order-wizard.php'; ?>
<?php require ROOT_PATH . '/components/app-end.php'; ?>
