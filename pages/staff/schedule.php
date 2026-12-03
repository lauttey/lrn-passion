<?php
/**
 * Staff: the café schedule for the week (days as columns, staff as rows, each cell the day's stations),
 * with a "View my schedule" switch that shows only your own week, your grades and training progress.
 *   ?week=2026-11-23   any day in the week to show
 *   ?view=me           my schedule
 *   ?view=today        only today's shifts and stations
 * Clicking your own name opens your grade summary (only yours: scripts/grade-summary.js).
 */
require dirname(__DIR__, 2) . '/includes/bootstrap.php';
$me = require_page('staff.schedule');
require ROOT_PATH . '/components/schedule-grid.php';

$monday = week_start(preg_match('/^\d{4}-\d{2}-\d{2}$/', $_GET['week'] ?? '') ? $_GET['week'] : today());
$view = in_array($_GET['view'] ?? '', ['me', 'today'], true) ? $_GET['view'] : 'cafe';
$sched = schedule_week($monday);
$uid = (int) $me['user_id'];

$active = 'staff.schedule';
$page_title = ['me' => 'My schedule', 'today' => 'Today', 'cafe' => 'Café schedule'][$view];
$page_subtitle = $view === 'today' ? e(fmt_date(today(), 'l, F j')) . ' · your shift and who is on today'
    : e(week_label($monday)) . ($view === 'me' ? ' · your shifts, stations and grades' : ' · who works where each day · click your name for your grade summary');
$page_js = ['scripts/grade-summary.js'];
$page_data = [
    'me' => ['id' => $uid, 'name' => $me['first_name'] . ' ' . $me['last_name']],
    'shifts' => array_map(fn ($s) => ['id' => (int) $s['shift_id'], 'name' => $s['shift_name']], sort_by(live_rows('shifts'), 'start_time')),
    'stations' => array_map(fn ($s) => ['id' => (int) $s['station_id'], 'name' => $s['station_name'], 'color' => $s['color_hex']], sort_by(live_rows('stations'), 'sort_order')),
];
require ROOT_PATH . '/components/app-start.php';
?>
<?= schedule_toolbar($monday, $view, url('pages/staff/schedule.php'), true) ?>

<?php if ($view === 'today'): ?>
    <?= today_view($uid, false) ?>
<?php elseif ($view === 'cafe'): ?>
    <?= schedule_grid($sched, false, $uid) ?>
    <?= station_legend() ?>
<?php else:
    $grades = staff_grades($uid, 8);
    $scholar = null;
    foreach (staff_members() as $s) {
        if ((int) $s['user_id'] === $uid) {
            $scholar = $s['scholar'];
        }
    }
    $progress = training_progress($scholar);
    ?>
    <?= my_schedule($sched, $uid) ?>
    <div class="two-col section-gap">
        <section class="panel">
            <div class="panel-head"><h2>My daily grades</h2><?php if ($grades['average'] !== null): ?><span class="grade-pill tone-<?= grade_tone((int) round($grades['average'])) ?>">avg <?= e((string) $grades['average']) ?></span><?php endif; ?></div>
            <div class="panel-body">
                <?php if (!$grades['grades']): ?>
                    <p class="muted">No grades yet. Trainers grade each shift from 0 to 100 after it ends.</p>
                <?php else: ?>
                <ul class="grade-list">
                    <?php foreach ($grades['grades'] as $g): ?>
                    <li><span class="grade-pill tone-<?= grade_tone((int) $g['grade']) ?>"><?= (int) $g['grade'] ?></span>
                        <div><strong><?= e(fmt_date($g['duty_date'], 'D, M j')) ?></strong><small><?= e($g['remarks'] ?: 'No remarks') ?> · <?= e($g['grader']) ?></small></div></li>
                    <?php endforeach; ?>
                </ul>
                <p class="small faint" style="margin-top:10px"><?= (int) $grades['count'] ?> graded shifts in all.</p>
                <?php endif; ?>
            </div>
        </section>
        <section class="panel">
            <div class="panel-head"><h2>Training</h2></div>
            <div class="panel-body">
                <?php if ($scholar): ?>
                    <dl class="kv">
                        <dt>Batch</dt><dd><?= e($scholar['batch']['batch_name'] ?? '') ?></dd>
                        <dt>Scholar no.</dt><dd><?= e($scholar['scholar_no']) ?></dd>
                        <dt>Training</dt><dd><?= e(fmt_date($scholar['training_start'])) ?> to <?= e(fmt_date($scholar['training_end'])) ?></dd>
                    </dl>
                    <div class="progress" style="margin-top:14px" role="progressbar" aria-valuenow="<?= round($progress * 100) ?>" aria-valuemin="0" aria-valuemax="100"><span style="width:<?= round($progress * 100) ?>%"></span></div>
                    <p class="small muted" style="margin-top:6px"><?= round($progress * 100) ?>% of the training period done</p>
                    <?php if ($scholar['remarks']): ?><p class="notice" style="margin-top:14px"><?= icon('info') ?><span><?= e($scholar['remarks']) ?></span></p><?php endif; ?>
                <?php else: ?>
                    <p class="muted">You're on staff without scholar details.</p>
                <?php endif; ?>
            </div>
        </section>
    </div>
<?php endif; ?>
<script>
// your own name opens your grade summary (the server only answers for your own account)
document.addEventListener("click", (e) => {
  const b = e.target.closest("[data-staff-summary]");
  if (!b) return;
  const P = window.PAGE;
  window.GradeSummary.open(Number(b.dataset.staffSummary), { name: P.me.name, stations: P.stations, shifts: P.shifts });
});
</script>
<?php require ROOT_PATH . '/components/app-end.php'; ?>
