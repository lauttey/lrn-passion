<?php
/**
 * Staff: the café schedule for the week (days as columns, staff as rows, each cell the day's stations),
 * with a "View my schedule" switch that shows only your own week, your grades and training progress.
 *   ?week=2026-11-23   any day in the week to show
 *   ?view=me           my schedule
 */
require dirname(__DIR__, 2) . '/includes/bootstrap.php';
$me = require_page('staff.schedule');
require ROOT_PATH . '/components/schedule-grid.php';

$monday = week_start(preg_match('/^\d{4}-\d{2}-\d{2}$/', $_GET['week'] ?? '') ? $_GET['week'] : today());
$view = ($_GET['view'] ?? '') === 'me' ? 'me' : 'cafe';
$sched = schedule_week($monday);
$uid = (int) $me['user_id'];

$active = 'staff.schedule';
$page_title = $view === 'me' ? 'My schedule' : 'Café schedule';
$page_subtitle = e(week_label($monday)) . ($view === 'me' ? ' · your shifts, stations and grades' : ' · who works where each day');
require ROOT_PATH . '/components/app-start.php';
?>
<?= schedule_toolbar($monday, $view, url('pages/staff/schedule.php'), true) ?>

<?php if ($view === 'cafe'): ?>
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
<?php require ROOT_PATH . '/components/app-end.php'; ?>
