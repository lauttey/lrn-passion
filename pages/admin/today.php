<?php
/**
 * Supervisor: Today. The first page supervisors see after signing in: what needs them right now, each part linking to
 * the page where it's handled.
 *   - orders waiting, preparing and ready (Orders board, for accounts that also hold Staff)
 *   - today's sales so far (Analytics)
 *   - stock that is expired, expiring, low or sold out (Inventory)
 *   - finished shifts still to grade (Schedule & grades) and who is on today
 *   - closed days and half days coming up (Settings, for accounts that also hold Admin)
 * A link to a page this account can't open is left out (the part still shows).
 */
require dirname(__DIR__, 2) . '/includes/bootstrap.php';
$me = require_page('admin.today');
require ROOT_PATH . '/components/schedule-grid.php';

$queue = staff_queue((int) $me['user_id']);
$sales = analytics(1);
$inv = inventory_overview();
$attention = array_values(array_filter($inv, fn ($p) => (int) $p['stock']['expired'] > 0 || (int) $p['stock']['expiring'] > 0 || $p['low'] || $p['availability']['code'] === 'UNAVAILABLE'));
$rank = fn ($p) => (int) $p['stock']['expired'] > 0 ? 0 : ((int) $p['stock']['expiring'] > 0 ? 1 : ($p['availability']['code'] === 'UNAVAILABLE' ? 2 : 3));
usort($attention, fn ($a, $b) => [$rank($a), $a['product_name']] <=> [$rank($b), $b['product_name']]);
$toGrade = grading_queue();
$week = schedule_week(week_start(today()));
$onToday = 0;
foreach ($week['rows'] as $r) {
    $c = $r['cells'][today()] ?? null;
    $onToday += $c && $c['duty_type'] === 'WORK' ? 1 : 0;
}
$coming = [];
for ($i = 0; $i < 21 && count($coming) < 5; $i++) {
    $d = date('Y-m-d', strtotime("+{$i} days"));
    $day = cafe_day($d);
    if ($day['special']) {
        $coming[] = [$d, $day];
    }
}
$h = cafe_hours();
$waiting = $queue['PLACED'];
$board = can_open('staff.orders');
$calendar = can_open('admin.settings');

$active = 'admin.today';
$page_title = 'Good ' . (date('G') < 12 ? 'morning' : (date('G') < 18 ? 'afternoon' : 'evening')) . ', ' . $me['first_name'];
$page_subtitle = e(date('l, F j')) . ' · ' . ($h['is_open'] ? 'Passion is open until ' . e(date('g:i A', strtotime($h['today_close']))) : 'Passion is closed' . ($h['next_open_text'] ? ' · opens ' . e($h['next_open_text']) : ''));
$page_class = 'page-today';
$page_js = ['scripts/grade-summary.js', 'scripts/pages/schedule-admin.js'];
$page_data = ['shifts' => [], 'stations' => [], 'staff' => array_map(fn ($s) => ['id' => (int) $s['user_id'], 'name' => $s['name']], staff_members())];
require ROOT_PATH . '/components/app-start.php';
?>
<div class="today-stats">
    <<?= $board ? 'a' : 'div' ?> class="stat<?= $board ? ' stat-link' : '' ?><?= $waiting ? ' is-warn' : '' ?>"<?= $board ? ' href="' . e(page_url('staff.orders')) . '"' : '' ?>>
        <span class="stat-label"><?= icon('receipt') ?>Waiting to start</span><span class="stat-value"><?= count($waiting) ?></span>
        <span class="stat-note"><?= count($queue['PREPARING']) ?> preparing · <?= count($queue['READY']) ?> ready or out</span></<?= $board ? 'a' : 'div' ?>>
    <a class="stat stat-link" href="<?= e(page_url('admin.analytics')) ?>">
        <span class="stat-label"><?= icon('chart') ?>Sales today</span><span class="stat-value"><?= money_short($sales['revenue']) ?></span>
        <span class="stat-note"><?= (int) $sales['orders'] ?> order<?= (int) $sales['orders'] === 1 ? '' : 's' ?><?= $sales['orders'] ? ' · average ' . money_short($sales['aov']) : '' ?></span></a>
    <a class="stat stat-link<?= $attention ? ' is-warn' : '' ?>" href="<?= e(page_url('staff.inventory')) ?>">
        <span class="stat-label"><?= icon('box') ?>Stock to check</span><span class="stat-value"><?= count($attention) ?></span>
        <span class="stat-note">expired, expiring, low or sold out</span></a>
    <a class="stat stat-link<?= $toGrade ? ' is-warn' : '' ?>" href="<?= e(page_url('admin.schedule')) ?>">
        <span class="stat-label"><?= icon('star') ?>Shifts to grade</span><span class="stat-value"><?= count($toGrade) ?></span>
        <span class="stat-note"><?= $onToday ?> on duty today</span></a>
</div>

<div class="today-grid">
    <section class="panel">
        <div class="panel-head"><h2><?= icon('receipt') ?>Orders waiting to start</h2><?php if ($board): ?><a class="btn btn-sm" href="<?= e(page_url('staff.orders')) ?>">Open the board</a><?php endif; ?></div>
        <?php if (!$waiting): ?>
            <?= empty_state('Nothing waiting', 'New orders show up here and on the board.', '', 'check') ?>
        <?php else: ?>
        <ul class="today-list pad">
            <?php foreach (array_slice($waiting, 0, 6) as $o): $m = (int) floor((time() - strtotime(order_start_at($o))) / 60); ?>
            <li><span class="avatar avatar-sm"><?= icon(type_icon($o['order_type'])) ?></span>
                <div class="grow"><strong><?= e($o['order_number']) ?></strong><small class="muted"><?= e(trim($o['customer_first_name'] . ' ' . $o['customer_last_name']) ?: 'Walk-in') ?> · <?= e(type_label($o['order_type'])) ?> · <?= money($o['total_amount']) ?></small></div>
                <span class="tcard-age <?= $m >= 10 ? 'is-late' : '' ?>"><?= icon($m >= 10 ? 'alert' : 'clock') ?><?= e(human_minutes(max(0, $m))) ?></span></li>
            <?php endforeach; ?>
        </ul>
        <?php if (count($waiting) > 6): ?><p class="small muted pad-x">and <?= count($waiting) - 6 ?> more on the board</p><?php endif; ?>
        <?php endif; ?>
    </section>

    <section class="panel">
        <div class="panel-head"><h2><?= icon('box') ?>Stock to check</h2><a class="btn btn-sm" href="<?= e(page_url('staff.inventory')) ?>">Open inventory</a></div>
        <?php if (!$attention): ?>
            <?= empty_state('Stock looks fine', 'Nothing expired, expiring or running low.', '', 'check') ?>
        <?php else: ?>
        <ul class="today-list pad">
            <?php foreach (array_slice($attention, 0, 6) as $p):
                $s = $p['stock'];
                $why = (int) $s['expired'] > 0 ? [(int) $s['expired'] . ' expired on hand', 'bad'] : ((int) $s['expiring'] > 0 ? [(int) $s['expiring'] . ' expiring soon', 'warn']
                    : ($p['availability']['code'] === 'UNAVAILABLE' ? ['Sold out or off today', 'bad'] : [(int) $s['ready'] . ' ready, below ' . (int) $p['low_stock_level'], 'warn'])); ?>
            <li><span class="cart-thumb"><img src="<?= e(url(product_image($p))) ?>" alt="" loading="lazy"></span>
                <div class="grow"><strong><?= e($p['product_name']) ?></strong><small class="<?= $why[1] ?>-text"><?= e($why[0]) ?></small></div>
                <a class="btn btn-sm btn-ghost" href="<?= e(page_url('staff.inventory')) ?>#p<?= (int) $p['product_id'] ?>"><?= icon('plus') ?>Batch</a></li>
            <?php endforeach; ?>
        </ul>
        <?php if (count($attention) > 6): ?><p class="small muted pad-x">and <?= count($attention) - 6 ?> more in inventory</p><?php endif; ?>
        <?php endif; ?>
    </section>

    <section class="panel">
        <div class="panel-head"><h2><?= icon('star') ?>Shifts to grade</h2><a class="btn btn-sm" href="<?= e(page_url('admin.schedule')) ?>">Schedule &amp; grades</a></div>
        <?php if (!$toGrade): ?>
            <?= empty_state('All graded', 'Every finished shift of the last four weeks has a grade.', '', 'check') ?>
        <?php else: ?>
        <ul class="today-list pad">
            <?php foreach (array_slice($toGrade, 0, 6) as $q): ?>
            <li><span class="avatar avatar-sm"><?= e(initials($q['user']['name'])) ?></span>
                <div class="grow"><strong><?= e($q['user']['name']) ?></strong><small class="muted"><?= e(fmt_date($q['date'], 'D, M j')) ?> · <?= e($q['shift']['shift_name'] ?? '') ?></small></div>
                <button type="button" class="rate-pill" data-grade="<?= $q['id'] ?>" data-who="<?= e($q['user']['first_name']) ?>" data-day="<?= e(fmt_date($q['date'], 'D M j')) ?>"><?= icon('star') ?>Rate</button></li>
            <?php endforeach; ?>
        </ul>
        <?php if (count($toGrade) > 6): ?><p class="small muted pad-x">and <?= count($toGrade) - 6 ?> more</p><?php endif; ?>
        <?php endif; ?>
    </section>

    <section class="panel">
        <div class="panel-head"><h2><?= icon('calendar') ?>Coming up</h2><?php if ($calendar): ?><a class="btn btn-sm" href="<?= e(page_url('admin.settings')) ?>">Opening calendar</a><?php endif; ?></div>
        <p class="small muted pad-x" style="margin-top:10px">Usually open <?= e(lcfirst($h['text'])) ?>.</p>
        <?php if (!$coming): ?>
            <p class="muted pad-x" style="padding-bottom:16px">No closed days or half days in the next three weeks.</p>
        <?php else: ?>
        <ul class="today-list pad">
            <?php foreach ($coming as [$d, $day]): $why = $day['note'] ?: $day['reason_label']; ?>
            <li><span class="cal-chip <?= $day['open'] ? ($day['type'] === 'HALF_DAY' ? 'is-half' : 'is-extra') : 'is-closed' ?>"><b><?= e(date('j', strtotime($d))) ?></b><small><?= e(date('M', strtotime($d))) ?></small></span>
                <div class="grow"><strong><?= e(date('l', strtotime($d))) ?> · <?= $day['open'] ? ($day['type'] === 'HALF_DAY' ? 'Half day' : 'Open') . ' ' . e(date('g:i A', strtotime($day['from']))) . '–' . e(date('g:i A', strtotime($day['to']))) : 'Closed' ?></strong>
                    <?php if ($why): ?><small class="muted"><?= e($why) ?></small><?php endif; ?></div></li>
            <?php endforeach; ?>
        </ul>
        <?php endif; ?>
    </section>
</div>
<?php require ROOT_PATH . '/components/app-end.php'; ?>
