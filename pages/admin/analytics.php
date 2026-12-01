<?php
/**
 * Admin: Analytics for the last 7, 30 or 90 days. Sales and orders compared with the period before,
 * daily revenue, busy hours, best sellers, how orders come in and go out, payments, ratings, waste
 * and the scholars' average grades. Cancelled orders are left out of sales.
 */
require dirname(__DIR__, 2) . '/includes/bootstrap.php';
$me = require_page('admin.analytics');

$days = in_array((int) ($_GET['days'] ?? 30), [7, 30, 90], true) ? (int) ($_GET['days'] ?? 30) : 30;
$a = analytics($days);

/** Change against the period before, as a small up/down line (arrow and words, not color alone). */
function delta(float $now, float $before, string $what): string
{
    if ($before <= 0) {
        return '<span class="kpi-delta">No data for the ' . e($what) . ' before</span>';
    }
    $pct = ($now - $before) / $before * 100;
    $up = $pct >= 0;
    return '<span class="kpi-delta ' . ($up ? 'up' : 'down') . '">' . ($up ? '▲ ' : '▼ ') . number_format(abs($pct), 1) . '% vs the ' . e($what) . ' before</span>';
}

/** Horizontal bars, one series. $rows: [label, value, text shown, tooltip]. */
function hbars(array $rows, ?float $max = null): string
{
    if (!$rows) {
        return '<p class="muted small">Nothing in this period yet.</p>';
    }
    $max ??= max(array_map(fn ($r) => (float) $r[1], $rows)) ?: 1;
    $h = '<div class="hbars">';
    foreach ($rows as [$label, $value, $text, $tip]) {
        $h .= '<div class="hbar" title="' . e($tip) . '"><span class="hbar-label">' . e($label) . '</span>'
            . '<span class="hbar-track"><span class="hbar-fill" style="width:' . round(max(0, (float) $value) / $max * 100, 1) . '%"></span></span>'
            . '<span class="hbar-val">' . e($text) . '</span></div>';
    }
    return $h . '</div>';
}

$share = fn ($v, $total) => $total > 0 ? round($v / $total * 100) . '%' : '0%';
$series = array_map(fn ($d) => ['label' => date($days > 30 ? 'M j' : 'j', strtotime($d['date'])), 'tip' => date('D, M j', strtotime($d['date'])),
    'value' => round($d['revenue']), 'note' => $d['orders'] . ' order' . ($d['orders'] === 1 ? '' : 's')], $a['series']);
$hours = [];
foreach ($a['by_hour'] as $h => $n) {
    $hours[] = ['label' => date('ga', strtotime("$h:00")), 'tip' => date('g A', strtotime("$h:00")) . '–' . date('g A', strtotime(($h + 1) . ':00')), 'value' => $n];
}
$busiest = $a['by_hour'] ? array_search(max($a['by_hour']), $a['by_hour'], true) : null;
$channelTotal = array_sum($a['by_channel']);
$typeTotal = array_sum($a['by_type']);
$methodTotal = array_sum($a['by_method']);
$made = $a['sold_pieces'] + $a['waste_pieces'];

$active = 'admin.analytics';
$page_title = 'Analytics';
$page_subtitle = e(fmt_date($a['start'], 'M j')) . ' – ' . e(fmt_date($a['end'], 'M j, Y')) . ' · cancelled orders are not counted as sales';
$range = '<nav class="segmented range-picker" aria-label="Period">'
    . implode('', array_map(fn ($d) => '<a class="seg-link' . ($d === $days ? ' is-on' : '') . '" href="' . e(url('pages/admin/analytics.php?days=' . $d)) . '"' . ($d === $days ? ' aria-current="page"' : '') . '>Last ' . $d . ' days</a>', [7, 30, 90]))
    . '</nav>';
$page_js = ['scripts/charts.js'];
require ROOT_PATH . '/components/app-start.php';
?>
<div class="toolbar" style="margin-bottom:14px"><?= $range ?></div>
<div class="kpis">
    <div class="kpi"><div class="kpi-label">Sales</div><div class="kpi-value"><?= money_short(round($a['revenue'])) ?></div><?= delta($a['revenue'], $a['prev_revenue'], $days . ' days') ?></div>
    <div class="kpi"><div class="kpi-label">Orders</div><div class="kpi-value"><?= number_format($a['orders']) ?></div><?= delta($a['orders'], $a['prev_orders'], $days . ' days') ?></div>
    <div class="kpi"><div class="kpi-label">Average order</div><div class="kpi-value"><?= money_short(round($a['aov'])) ?></div><span class="kpi-delta"><?= number_format($a['items']) ?> items sold</span></div>
    <div class="kpi"><div class="kpi-label">Prep time</div><div class="kpi-value"><?= $a['median_prep'] !== null ? (int) $a['median_prep'] . ' min' : '—' ?></div><span class="kpi-delta">median, placed to ready</span></div>
    <div class="kpi"><div class="kpi-label">Rating</div><div class="kpi-value"><?= $a['avg_rating'] !== null ? number_format($a['avg_rating'], 2) . ' ★' : '—' ?></div><span class="kpi-delta"><?= (int) $a['ratings'] ?> rated orders</span></div>
    <div class="kpi"><div class="kpi-label">Waste</div><div class="kpi-value"><?= number_format($a['waste_pieces']) ?> pcs</div><span class="kpi-delta"><?= $made ? number_format($a['waste_pieces'] / $made * 100, 1) : '0' ?>% of baked pieces · <?= (int) $a['cancelled'] ?> cancelled orders</span></div>
</div>

<div class="charts">
    <section class="chart-card wide">
        <h2>Sales per day</h2>
        <p class="chart-sub">Total of orders placed each day. Hover a day for its orders; today is darker.</p>
        <div class="chart" data-columns='<?= e(json_encode(['data' => $series, 'money' => true, 'highlight' => count($series) - 1, 'label' => 'Sales per day', 'height' => 240])) ?>'></div>
    </section>
    <section class="chart-card">
        <h2>Busiest hours</h2>
        <p class="chart-sub">Orders placed by hour of the day<?= $busiest !== null ? ' · busiest at ' . e(date('g A', strtotime("$busiest:00"))) : '' ?></p>
        <div class="chart" data-columns='<?= e(json_encode(['data' => $hours, 'highlight' => $busiest !== null ? array_search($busiest, array_keys($a['by_hour']), true) : null, 'label' => 'Orders by hour'])) ?>'></div>
    </section>
    <section class="chart-card">
        <h2>Best sellers</h2>
        <p class="chart-sub">Sales by product</p>
        <?= hbars(array_map(fn ($p) => [$p['name'], $p['revenue'], money_short(round($p['revenue'])), $p['qty'] . ' sold · ' . money($p['revenue'])], $a['top_products'])) ?>
    </section>
    <section class="chart-card third">
        <h2>How orders come in</h2>
        <p class="chart-sub">Sales by channel</p>
        <?= hbars([
            ['Online', $a['by_channel']['ONLINE'], $share($a['by_channel']['ONLINE'], $channelTotal), money($a['by_channel']['ONLINE'])],
            ['Walk-in (POS)', $a['by_channel']['WALK_IN'], $share($a['by_channel']['WALK_IN'], $channelTotal), money($a['by_channel']['WALK_IN'])],
            ['Phone (POS)', $a['by_channel']['PHONE'], $share($a['by_channel']['PHONE'], $channelTotal), money($a['by_channel']['PHONE'])],
        ], $channelTotal ?: 1) ?>
    </section>
    <section class="chart-card third">
        <h2>How customers get it</h2>
        <p class="chart-sub">Orders by type · deliveries: <?= (int) $a['by_area']['LRN'] ?> inside La Rose Noire, <?= (int) $a['by_area']['MAP'] ?> in Pampanga</p>
        <?= hbars([
            ['Dine in', $a['by_type']['DINE_IN'], $share($a['by_type']['DINE_IN'], $typeTotal), $a['by_type']['DINE_IN'] . ' orders'],
            ['Pick up', $a['by_type']['PICKUP'], $share($a['by_type']['PICKUP'], $typeTotal), $a['by_type']['PICKUP'] . ' orders'],
            ['Delivery', $a['by_type']['DELIVERY'], $share($a['by_type']['DELIVERY'], $typeTotal), $a['by_type']['DELIVERY'] . ' orders'],
        ], $typeTotal ?: 1) ?>
    </section>
    <section class="chart-card third">
        <h2>Payments</h2>
        <p class="chart-sub">Orders by how they were paid</p>
        <?= hbars([
            ['Cash', $a['by_method']['CASH'], $share($a['by_method']['CASH'], $methodTotal), $a['by_method']['CASH'] . ' orders'],
            ['PayMongo', $a['by_method']['PAYMONGO'], $share($a['by_method']['PAYMONGO'], $methodTotal), $a['by_method']['PAYMONGO'] . ' orders'],
        ], $methodTotal ?: 1) ?>
    </section>
    <section class="chart-card">
        <h2>Ratings</h2>
        <p class="chart-sub">Customers rate completed orders (optional)</p>
        <?= hbars(array_map(fn ($s) => [$s . ' star' . ($s > 1 ? 's' : ''), $a['stars'][$s], (string) $a['stars'][$s], $a['stars'][$s] . ' orders'], [5, 4, 3, 2, 1])) ?>
    </section>
    <section class="chart-card">
        <h2>Waste</h2>
        <p class="chart-sub">Pieces written off as expired or wasted, by product</p>
        <?= hbars(array_map(fn ($w) => [$w['name'], $w['qty'], $w['qty'] . ' pcs', $w['qty'] . ' pieces'], $a['waste'])) ?>
    </section>
    <section class="chart-card wide">
        <h2>Scholar grades</h2>
        <p class="chart-sub">Average daily grade per scholar in this period, out of 100 · <a href="<?= e(page_url('admin.schedule')) ?>">grade shifts</a></p>
        <?= hbars(array_map(fn ($g) => [$g['name'], $g['avg'], number_format($g['avg'], 1), $g['n'] . ' graded shifts'], $a['grades']), 100) ?>
    </section>
</div>
<?php require ROOT_PATH . '/components/app-end.php'; ?>
