<?php
/**
 * Supervisor and Admin: Archive. What was archived, grouped by kind. Each role sees its own things (archive_role()):
 * supervisors the menu items and home page parts, admins the stations and accounts. Restore puts it back where it
 * was; Delete removes it for good (the database keeps it as a record).
 */
require dirname(__DIR__, 2) . '/includes/bootstrap.php';
$me = require_page('admin.archive');

$groups = archived_items($me);
$isSup = has_role('SUPERVISOR', $me);
$isAdm = has_role('ADMIN', $me);
$kinds = implode(', ', array_merge($isSup ? ['a product', 'category', 'add-on group', 'part of the home page'] : [], $isAdm ? ['a station', 'account'] : []));
$goTo = ($isSup ? '<a class="btn" href="' . e(page_url('admin.menu')) . '">' . icon('menu-book') . 'Go to the menu</a>' : '')
    . ($isAdm && !$isSup ? '<a class="btn" href="' . e(page_url('admin.users')) . '">' . icon('users') . 'Go to Manage Users</a>' : '');
$total = array_sum(array_map('count', $groups));
$groupIcon = ['Menu' => 'menu-book', 'Schedule' => 'layers', 'Accounts' => 'users', 'Home page' => 'layout'];

$active = 'admin.archive';
$page_title = 'Archive';
$page_subtitle = $total ? $total . ' archived item' . ($total === 1 ? '' : 's') . ' · restore them, or delete them for good' : 'Nothing is archived';
require ROOT_PATH . '/components/app-start.php';
?>
<p class="notice" style="margin-bottom:16px"><?= icon('info') ?><span><strong>Archive</strong> hides something without losing it: restore it here and it comes back where it was. <strong>Delete</strong> removes it for good (the database keeps it only as a record).</span></p>
<?php if (!$total): ?>
    <div class="panel"><?= empty_state('Nothing is archived', 'When you archive ' . preg_replace('/, ([^,]+)$/', ' or $1', $kinds) . ', it waits here until you restore or delete it.', $goTo, 'archive') ?></div>
<?php else: ?>
    <nav class="tabs" aria-label="Kinds" style="margin-bottom:14px">
        <?php foreach ($groups as $g => $items): ?>
            <a href="#arch-<?= e(slug($g)) ?>"><?= icon($groupIcon[$g] ?? 'archive') ?><?= e($g) ?> <span class="count-pill"><?= count($items) ?></span></a>
        <?php endforeach; ?>
    </nav>
    <?php foreach ($groups as $g => $items): ?>
    <section class="panel arch-group" id="arch-<?= e(slug($g)) ?>" style="margin-bottom:16px">
        <div class="panel-head"><h2><?= icon($groupIcon[$g] ?? 'archive') ?><?= e($g) ?></h2><span class="muted small"><?= count($items) ?> archived</span></div>
        <ul class="arch-list">
            <?php foreach ($items as $it): ?>
            <li class="arch-row">
                <span class="badge tone-muted"><?= e(ucfirst($it['what'])) ?></span>
                <div class="grow"><strong><?= e(ucfirst($it['name'])) ?></strong>
                    <small class="muted"><?= $it['note'] ? e($it['note']) . ' · ' : '' ?>archived <?= e(fmt_datetime($it['archived_at'])) ?><?= $it['by'] ? ' by ' . e($it['by']) : '' ?></small></div>
                <button type="button" class="btn btn-sm" data-restore-row="<?= e($it['table'] . ':' . $it['id']) ?>" data-name="<?= e($it['name']) ?>"><?= icon('restore') ?>Restore</button>
                <button type="button" class="btn btn-sm btn-ghost is-delete" data-delete-row="<?= e($it['table'] . ':' . $it['id']) ?>" data-name="<?= e($it['name']) ?>"><?= icon('trash') ?>Delete</button>
            </li>
            <?php endforeach; ?>
        </ul>
    </section>
    <?php endforeach; ?>
<?php endif; ?>
<?php require ROOT_PATH . '/components/app-end.php'; ?>
