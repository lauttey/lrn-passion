<?php
/**
 * Admin: Schedule & grades. The same week grid staff see, plus:
 *   - click an empty cell to put someone on a shift (one or more stations) or on leave
 *   - click a day to change it or take it off the schedule
 *   - tick Automatic under a day (today or later) to fill it from everyone's last work day: same shift, next
 *     station in the rotation (includes/actions.php, apply_auto_day)
 *   - Rate a finished shift 0–100 (days on leave have no grade); the grading queue lists every finished shift
 *     of the last four weeks still without a grade
 *   - drag a duty onto a free day (another day or person) to move it
 *   - ?view=today: only today's shifts and stations
 */
require dirname(__DIR__, 2) . '/includes/bootstrap.php';
$me = require_page('admin.schedule');
require ROOT_PATH . '/components/schedule-grid.php';

$monday = week_start(preg_match('/^\d{4}-\d{2}-\d{2}$/', $_GET['week'] ?? '') ? $_GET['week'] : today());
$uid = (int) $me['user_id'];
$isStaff = has_role('STAFF', $me);
$view = ($_GET['view'] ?? '') === 'today' ? 'today' : ($isStaff && ($_GET['view'] ?? '') === 'me' ? 'me' : 'cafe');
$sched = schedule_week($monday);

$toGrade = 0;
foreach ($sched['rows'] as $r) {
    foreach ($r['cells'] as $c) {
        $toGrade += $c['duty_type'] === 'WORK' && $c['ended'] && !$c['grade'] ? 1 : 0;
    }
}
// every finished shift of the last four weeks still without a grade (the grading queue)
$queue = grading_queue();

$active = 'admin.schedule';
$page_title = ['me' => 'My schedule', 'today' => 'Today', 'cafe' => 'Schedule & grades'][$view];
$page_subtitle = $view === 'today' ? e(fmt_date(today(), 'l, F j')) . ' · who is on today' : e(week_label($monday)) . ($view === 'me' ? ' · your shifts and grades'
    : ' · <span data-to-rate="' . $toGrade . '">' . ($toGrade ? '<strong>' . $toGrade . ' finished shift' . ($toGrade === 1 ? '' : 's') . ' to rate this week</strong>' : 'every finished shift this week is graded') . '</span>');
$page_js = $view !== 'me' ? ['scripts/grade-summary.js', 'scripts/pages/schedule-admin.js'] : [];
$page_data = [
    'shifts' => array_map(fn ($s) => ['id' => (int) $s['shift_id'], 'name' => $s['shift_name'], 'span' => shift_span($s)], sort_by(live_rows('shifts'), 'start_time')),
    'stations' => array_map(fn ($s) => ['id' => (int) $s['station_id'], 'name' => $s['station_name'], 'color' => $s['color_hex'], 'desc' => $s['description']], sort_by(live_rows('stations'), 'sort_order')),
    'staff' => array_map(fn ($s) => ['id' => (int) $s['user_id'], 'name' => $s['name']], staff_members()),
];
require ROOT_PATH . '/components/app-start.php';
?>
<?= schedule_toolbar($monday, $view, url('pages/admin/schedule.php'), $isStaff) ?>

<?php if ($view === 'me'): ?>
    <?= my_schedule($sched, $uid) ?>
<?php elseif ($view === 'today'): ?>
    <?= grading_queue_panel($queue) ?>
    <?= today_view($uid, true) ?>
<?php else: ?>
    <?= grading_queue_panel($queue) ?>
    <?= schedule_grid($sched, true, $uid) ?>
    <div class="spread section-gap-sm">
        <?= station_legend() ?>
        <p class="small muted">Click an empty day to assign it. Click a shift to change it, or drag it onto a free day to move it. Tick <strong>Automatic</strong> under a day to fill it from everyone's last work day (same shift, next station). <span class="rate-pill rate-pill-demo"><?= icon('star') ?>Rate</span> appears when a shift ends.</p>
    </div>
<?php endif; ?>
<?php require ROOT_PATH . '/components/app-end.php'; ?>
