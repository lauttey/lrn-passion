<?php
/**
 * Signed-in layout: the navigation panel on the left, content on the right.
 * The panel lists the pages of every role the account holds; its burger button shrinks it to icons.
 *
 * Expects: $active (page key), $page_title, optional $page_subtitle (HTML), $page_actions (HTML),
 * $page_css, $page_js, $page_data, $show_cart (bool: the Cart item in the panel opens the cart here), $page_class, $topbar_extra (HTML).
 */
$me = current_user();
$codes = user_role_codes((int) $me['user_id']);
$page_css = array_merge(['styles/app.css'], $page_css ?? []);
// phones: customers get a bottom tab bar (Menu · My orders · Cart) on their own pages
$tabbar = in_array('CUSTOMER', $codes, true) && in_array($active ?? '', ['customer.order', 'customer.orders', 'customer.pay', 'account'], true)
    && (($active ?? '') !== 'account' || !array_intersect(['STAFF', 'SUPERVISOR', 'ADMIN'], $codes));
$body_class = trim('app ' . ($tabbar ? 'has-tabbar ' : '') . ($body_class ?? ''));
require ROOT_PATH . '/components/head.php';
$notes = my_notifications((int) $me['user_id']);
$unreadNotes = unread_notifications((int) $me['user_id']);
$counts = [];
if (in_array('STAFF', $codes, true)) {
    $q = staff_queue((int) $me['user_id']);
    $counts['staff.orders'] = count($q['PLACED']);
}
if ($tabbar) {
    $counts['customer.orders'] = count(array_filter(rows('orders'), fn ($o) => (int) $o['customer_id'] === (int) $me['user_id']
        && in_array(status_code((int) $o['status_id']), ['PLACED', 'PREPARING', 'READY'], true)));
}
$flashes = take_flashes();
?>
<div class="shell">
    <div class="main">
        <header class="topbar">
            <button type="button" class="icon-btn nav-burger" data-nav-open aria-label="Open the menu" aria-controls="sidenav"><?= icon('menu') ?></button>
            <div class="topbar-title">
                <h1><?= e($page_title) ?></h1>
                <?php if (!empty($page_subtitle)): ?><p class="topbar-sub"><?= $page_subtitle ?></p><?php endif; ?>
            </div>
            <div class="topbar-actions">
                <?= $page_actions ?? '' ?>
                <?php
                // customers hear about their orders as they move along (scripts/app.js polls api/account.php)
                $lastNote = 0;
                foreach (rows('notifications') as $n) {
                    if ((int) $n['user_id'] === (int) $me['user_id']) {
                        $lastNote = max($lastNote, (int) $n['notification_id']);
                    }
                }
                ?>
                <details class="dropdown notif" data-notif-last="<?= $lastNote ?>"<?= in_array('CUSTOMER', $codes, true) ? ' data-notif-watch' : '' ?>>
                    <summary class="icon-btn" aria-label="Notifications"><?= icon('bell') ?><?php if ($unreadNotes): ?><span class="count-dot"><?= $unreadNotes > 9 ? '9+' : $unreadNotes ?></span><?php endif; ?></summary>
                    <div class="dropdown-panel notif-panel">
                        <div class="spread notif-head"><strong>Notifications</strong><button type="button" class="btn btn-sm btn-ghost" data-read-all<?= $unreadNotes ? '' : ' hidden' ?>><?= icon('check') ?>Mark all as read</button></div>
                        <?php if (in_array('CUSTOMER', $codes, true)): ?>
                        <div class="notif-prefs" data-alert-prefs>
                            <label class="check"><input type="checkbox" data-alert-sound><span>Play a sound when an order changes</span></label>
                            <div data-alerts-prompt></div>
                        </div>
                        <?php endif; ?>
                        <div data-notif-list>
                        <?php if (!$notes): ?>
                            <p class="muted small notif-empty">Updates about your orders show up here.</p>
                        <?php endif; ?>
                        <?php foreach ($notes as $n):
                            $href = notification_link($n, $me); ?>
                            <a class="notif-item<?= (int) $n['is_read'] ? '' : ' is-unread' ?>" href="<?= e($href) ?>">
                                <strong><?= e($n['title']) ?></strong><span><?= e($n['message']) ?></span><small><?= e(rel_time($n['created_at'])) ?></small>
                            </a>
                        <?php endforeach; ?>
                        </div>
                    </div>
                </details>
            </div>
            <?= $topbar_extra ?? '' ?>
        </header>
        <main class="page <?= e($page_class ?? '') ?>" id="main">
