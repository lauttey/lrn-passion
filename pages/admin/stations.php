<?php
/**
 * Admin: Manage stations. The work stations a staff member covers on a shift (Barista bar, Cashier, Runner…):
 *   - add a station, or edit its name, short label (for small schedule cells), color and description
 *   - move it up or down: the list order is also the Automatic rotation (Bar -> Cashier -> Oven -> … -> Bar)
 *   - archive it (hidden, restorable from the Archive page) or delete it for good (kept as a record)
 * Past shifts always keep their stations. Writes: api/stations.php (save, move) and api/archive.php (archive, delete).
 */
require dirname(__DIR__, 2) . '/includes/bootstrap.php';
$me = require_page('admin.stations');

$stations = stations_admin();
$archived = count(array_filter(rows('stations'), fn ($s) => is_archived($s)));

$active = 'admin.stations';
$page_title = 'Manage stations';
$sched = can_open('admin.schedule');   // supervisors schedule shifts; an admin-only account can't open it
$page_subtitle = count($stations) . ' station' . (count($stations) === 1 ? '' : 's') . ' in use'
    . ($archived ? ' · <a href="' . e(page_url('admin.archive')) . '#arch-schedule">' . $archived . ' archived</a>' : '');
$page_actions = ($sched ? '<a class="btn" href="' . e(page_url('admin.schedule')) . '">' . icon('calendar-check') . '<span class="btn-label">Schedule &amp; grades</span></a>' : '')
    . '<button type="button" class="btn btn-primary" data-add-station>' . icon('plus') . '<span class="btn-label">Add station</span></button>';
$page_js = ['scripts/pages/stations-admin.js'];
$page_data = ['stations' => $stations];
require ROOT_PATH . '/components/app-start.php';
?>
<p class="notice" style="margin-bottom:16px"><?= icon('info') ?><span>Stations are the duties supervisors pick for each shift on <?= $sched ? '<a href="' . e(page_url('admin.schedule')) . '">Schedule &amp; grades</a>' : 'Schedule &amp; grades' ?>. The order here is also the <strong>Automatic</strong> rotation: each person moves to the next station down the list, and the last one goes back to the top. Past shifts always keep their stations.</span></p>
<?php if (!$stations): ?>
    <div class="panel"><?= empty_state('No stations yet', 'Add the stations scholars cover on a shift, for example Barista bar, Cashier or Runner. Archived stations are on the Archive page.',
        '<button type="button" class="btn btn-primary" data-add-station>' . icon('plus') . 'Add station</button>', 'layers') ?></div>
<?php else: ?>
<section class="panel">
    <div class="panel-head"><h2><?= icon('layers') ?>Stations in rotation order</h2><span class="muted small">Top to bottom</span></div>
    <ol class="arch-list station-list">
        <?php foreach ($stations as $i => $s):
            $used = $s['uses'] ? 'On ' . $s['uses'] . ' shift' . ($s['uses'] === 1 ? '' : 's') . ($s['upcoming'] ? ' · ' . $s['upcoming'] . ' from today on' : '') : 'Not on any shift yet';
            $note = $s['upcoming'] ? $s['upcoming'] . ' shift' . ($s['upcoming'] === 1 ? '' : 's') . ' from today on still list it until you change them; Automatic days move on to the next station. Past shifts keep it.'
                : 'Automatic days move on to the next station. Past shifts keep it.'; ?>
        <li class="arch-row station-row" id="st<?= $s['id'] ?>">
            <span class="station-order" aria-hidden="true"><?= $i + 1 ?></span>
            <span class="station-swatch" style="--st:<?= e($s['color']) ?>" aria-hidden="true"></span>
            <div class="grow">
                <strong><?= e($s['name']) ?> <?= station_chip(['color_hex' => $s['color'], 'short_name' => $s['short'], 'station_name' => $s['short']], true) ?></strong>
                <small class="muted"><?= $s['desc'] ? e($s['desc']) . ' · ' : '' ?><?= e($used) ?></small>
            </div>
            <div class="cat-tools">
                <button type="button" class="icon-btn" data-move-station="<?= $s['id'] ?>" data-dir="-1" title="Move up" aria-label="Move <?= e($s['name']) ?> up"<?= $i === 0 ? ' disabled' : '' ?>><?= icon('chevron-up') ?></button>
                <button type="button" class="icon-btn" data-move-station="<?= $s['id'] ?>" data-dir="1" title="Move down" aria-label="Move <?= e($s['name']) ?> down"<?= $i === count($stations) - 1 ? ' disabled' : '' ?>><?= icon('chevron-down') ?></button>
                <button type="button" class="icon-btn" data-edit-station="<?= $s['id'] ?>" title="Edit <?= e($s['name']) ?>" aria-label="Edit <?= e($s['name']) ?>"><?= icon('edit') ?></button>
                <?= remove_buttons('stations', $s['id'], 'the ' . $s['name'] . ' station', ['compact' => true, 'note' => $note]) ?>
            </div>
        </li>
        <?php endforeach; ?>
    </ol>
</section>
<?php endif; ?>
<?php require ROOT_PATH . '/components/app-end.php'; ?>
