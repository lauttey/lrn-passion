<?php
/**
 * Staff and admin: Order history. Every finished order (complete, rated or cancelled) from online orders and
 * the POS, newest first and grouped by day, one card each. Clicking a card opens the full order in the same
 * pop-up as the Orders board (receipt, chat, progress).
 *   ?range=today|yesterday|7d|30d|month|all|custom (&from=&to= for custom) ?source=ONLINE|POS ?status=DONE|CANCELLED
 *   ?type=DELIVERY|PICKUP|DINE_IN ?q=search ?page=2 ?id=123 (open that order)
 */
require dirname(__DIR__, 2) . '/includes/bootstrap.php';
$me = require_page('staff.history');
require ROOT_PATH . '/components/order-popup.php';

order_popup_serve($me);

const HISTORY_PER_PAGE = 30;
$ranges = ['today' => 'Today', 'yesterday' => 'Yesterday', '7d' => 'Last 7 days', '30d' => 'Last 30 days', 'month' => 'This month', 'all' => 'All time', 'custom' => 'Pick dates'];
$range = array_key_exists($_GET['range'] ?? '', $ranges) ? $_GET['range'] : '7d';
$isDate = fn ($v) => is_string($v) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $v) ? $v : '';
$today = today();
[$from, $to] = match ($range) {
    'today' => [$today, $today],
    'yesterday' => [date('Y-m-d', strtotime('-1 day')), date('Y-m-d', strtotime('-1 day'))],
    '7d' => [date('Y-m-d', strtotime('-6 days')), $today],
    '30d' => [date('Y-m-d', strtotime('-29 days')), $today],
    'month' => [date('Y-m-01'), $today],
    'all' => ['', ''],
    'custom' => [$isDate($_GET['from'] ?? ''), $isDate($_GET['to'] ?? '')],
};
if ($from && $to && $from > $to) {
    [$from, $to] = [$to, $from];
}
$f = [
    'from' => $from, 'to' => $to,
    'source' => in_array($_GET['source'] ?? '', ['ONLINE', 'POS'], true) ? $_GET['source'] : '',
    'status' => in_array($_GET['status'] ?? '', ['DONE', 'CANCELLED'], true) ? $_GET['status'] : '',
    'type' => in_array($_GET['type'] ?? '', ['DELIVERY', 'PICKUP', 'DINE_IN'], true) ? $_GET['type'] : '',
    'q' => trim((string) ($_GET['q'] ?? '')),
];
$h = order_history($f);
$total = count($h['orders']);
$pages = max(1, (int) ceil($total / HISTORY_PER_PAGE));
$page = min($pages, max(1, (int) ($_GET['page'] ?? 1)));
$shown = array_slice($h['orders'], ($page - 1) * HISTORY_PER_PAGE, HISTORY_PER_PAGE);
$byDay = [];
foreach ($shown as $o) {
    $byDay[$o['day']][] = $o;
}

/** This page's address with some filters changed. */
function history_url(array $change): string
{
    $q = array_merge(array_diff_key($_GET, ['id' => 1, 'page' => 1]), $change);
    $q = array_filter($q, fn ($v) => $v !== '' && $v !== null);
    return url('pages/staff/history.php') . ($q ? '?' . http_build_query($q) : '');
}

function day_heading(string $day): string
{
    if ($day === today()) {
        return 'Today, ' . date('M j', strtotime($day));
    }
    if ($day === date('Y-m-d', strtotime('-1 day'))) {
        return 'Yesterday, ' . date('M j', strtotime($day));
    }
    return date('l, M j, Y', strtotime($day));
}

function history_card(array $o): string
{
    $pos = $o['order_channel'] !== 'ONLINE';
    $who = trim($o['customer_first_name'] . ' ' . $o['customer_last_name']);
    $source = $pos ? 'POS' . ($o['taken_by'] ? ' · ' . user_name((int) $o['taken_by']) : '') : 'Online';
    $h = '<article class="hcard hcard-' . strtolower($o['status_code']) . '" tabindex="0" role="button" data-open="' . (int) $o['order_id'] . '"'
        . ' aria-label="Open ' . e($o['order_number'] . ', ' . $o['status_label'] . ', ' . $who . ', ' . money($o['total_amount'])) . '">';
    $h .= '<div class="hcard-top"><span class="hcard-no">' . e($o['order_number']) . '</span>' . order_badge($o) . '</div>';
    $h .= '<p class="hcard-meta">' . icon(type_icon($o['order_type'])) . '<span>' . e(type_label($o['order_type'])) . ' · ' . e($source) . '</span></p>';
    $h .= '<p class="hcard-who"><span>' . e($who) . '</span><time datetime="' . e($o['placed_at'] ?? $o['created_at']) . '">' . e(fmt_time($o['placed_at'] ?? $o['created_at'])) . '</time></p>';
    $h .= '<p class="hcard-items">' . e(items_summary($o['items'], 2)) . '</p>';
    $h .= '<div class="hcard-foot"><span>' . e(method_label($o['payment'])) . ($o['payment_status'] === 'REFUNDED' ? ' · refunded' : '') . '</span>'
        . '<strong' . ($o['status_code'] === 'CANCELLED' ? ' class="is-void"' : '') . '>' . money($o['total_amount']) . '</strong></div>';
    return $h . '</article>';
}

$active = 'staff.history';
$page_title = 'Order history';
$page_subtitle = $total
    ? number_format($total) . ' finished order' . ($total === 1 ? '' : 's') . ' · ' . money($h['sales']) . ' in sales' . ($h['cancelled'] ? ' · ' . $h['cancelled'] . ' cancelled' : '')
    : 'Finished orders from online and the POS';
$page_js = ['scripts/chat.js', 'scripts/order-popup.js', 'scripts/pages/history.js'];
$page_data = ['open' => (int) ($_GET['id'] ?? 0), 'self' => url('pages/staff/history.php')];
$page_class = 'page-history';
require ROOT_PATH . '/components/app-start.php';
?>
<form class="history-filters" method="get" action="<?= e(url('pages/staff/history.php')) ?>" data-history-filters>
    <div class="search-box"><?= icon('search') ?><input class="input" type="search" name="q" value="<?= e($f['q']) ?>" placeholder="Order number, name or phone" aria-label="Find an order"></div>
    <select class="select" name="range" aria-label="Dates" data-range>
        <?php foreach ($ranges as $k => $l): ?><option value="<?= $k ?>"<?= $range === $k ? ' selected' : '' ?>><?= e($l) ?></option><?php endforeach; ?>
    </select>
    <span class="history-dates" data-custom-dates<?= $range === 'custom' ? '' : ' hidden' ?>>
        <input class="input" type="date" name="from" value="<?= e($from) ?>" max="<?= e($today) ?>" aria-label="From">
        <span class="muted">to</span>
        <input class="input" type="date" name="to" value="<?= e($to) ?>" max="<?= e($today) ?>" aria-label="To">
    </span>
    <select class="select" name="source" aria-label="Where the order came from">
        <option value="">Online and POS</option>
        <option value="ONLINE"<?= $f['source'] === 'ONLINE' ? ' selected' : '' ?>>Online only</option>
        <option value="POS"<?= $f['source'] === 'POS' ? ' selected' : '' ?>>POS only</option>
    </select>
    <select class="select" name="type" aria-label="Order type">
        <option value="">Every order type</option>
        <?php foreach (['DELIVERY', 'PICKUP', 'DINE_IN'] as $t): ?><option value="<?= $t ?>"<?= $f['type'] === $t ? ' selected' : '' ?>><?= e(type_label($t)) ?></option><?php endforeach; ?>
    </select>
    <select class="select" name="status" aria-label="Outcome">
        <option value="">Complete and cancelled</option>
        <option value="DONE"<?= $f['status'] === 'DONE' ? ' selected' : '' ?>>Complete only</option>
        <option value="CANCELLED"<?= $f['status'] === 'CANCELLED' ? ' selected' : '' ?>>Cancelled only</option>
    </select>
    <button class="btn" type="submit" data-apply>Show</button>
    <?php if ($f['q'] || $f['source'] || $f['type'] || $f['status'] || $range !== '7d'): ?>
    <a class="btn btn-ghost" href="<?= e(url('pages/staff/history.php')) ?>">Clear filters</a>
    <?php endif; ?>
    <?php if ($total): ?>
    <a class="btn btn-ghost history-export" href="<?= e(url('api/export.php') . '?' . http_build_query(['what' => 'history'] + array_filter(array_diff_key($_GET, ['id' => 1, 'page' => 1]), fn ($v) => $v !== ''))) ?>" title="Download these <?= number_format($total) ?> orders for Excel or Google Sheets"><?= icon('download') ?>Export CSV</a>
    <?php endif; ?>
</form>

<?php if (!$total): ?>
<div class="panel"><?= empty_state('No finished orders here', "Orders show up here once they're complete or cancelled. Try a longer date range or clear the filters.",
    $range !== 'all' ? '<a class="btn" href="' . e(history_url(['range' => 'all', 'from' => '', 'to' => ''])) . '">Show all time</a>' : '', 'history') ?></div>
<?php else: ?>
<?php foreach ($byDay as $day => $list):
    $dayAll = array_filter($h['orders'], fn ($o) => $o['day'] === $day);
    $daySales = array_sum(array_map(fn ($o) => $o['status_code'] === 'CANCELLED' ? 0 : (float) $o['total_amount'], $dayAll)); ?>
<section class="history-day" aria-label="<?= e(day_heading($day)) ?>">
    <header class="history-day-head">
        <h2><?= e(day_heading($day)) ?></h2>
        <span class="muted small"><?= count($dayAll) ?> order<?= count($dayAll) === 1 ? '' : 's' ?> · <?= money($daySales) ?></span>
    </header>
    <div class="history-grid">
        <?php foreach ($list as $o): ?><?= history_card($o) ?><?php endforeach; ?>
    </div>
</section>
<?php endforeach; ?>
<?php if ($pages > 1): ?>
<nav class="history-pager" aria-label="Pages">
    <?php if ($page > 1): ?><a class="btn" href="<?= e(history_url(['page' => $page - 1])) ?>"><?= icon('chevron-left') ?>Newer</a><?php else: ?><span></span><?php endif; ?>
    <span class="muted small">Page <?= $page ?> of <?= $pages ?> · orders <?= ($page - 1) * HISTORY_PER_PAGE + 1 ?>–<?= min($total, $page * HISTORY_PER_PAGE) ?> of <?= number_format($total) ?></span>
    <?php if ($page < $pages): ?><a class="btn" href="<?= e(history_url(['page' => $page + 1])) ?>">Older<?= icon('chevron-right') ?></a><?php else: ?><span></span><?php endif; ?>
</nav>
<?php endif; ?>
<?php endif; ?>

<?= order_popup_markup() ?>
<?php require ROOT_PATH . '/components/app-end.php'; ?>
