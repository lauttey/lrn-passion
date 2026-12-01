<?php
/**
 * Admin: Activity log. Every change made in Passion, who made it and when: orders and POS, inventory,
 * schedule and grades, menu, home page, users, settings and sign-ins. Click a row to see what changed.
 */
require dirname(__DIR__, 2) . '/includes/bootstrap.php';
$me = require_page('admin.activity');

$logs = rows('audit_logs');
usort($logs, fn ($a, $b) => [$b['created_at'], (int) $b['audit_id']] <=> [$a['created_at'], (int) $a['audit_id']]);
$logs = array_slice($logs, 0, 1500);
$modules = array_values(array_unique(array_map(fn ($l) => $l['module'], $logs)));
sort($modules);
$actions = ['CREATE' => 'Added', 'UPDATE' => 'Changed', 'ARCHIVE' => 'Archived', 'RESTORE' => 'Restored', 'STATUS_CHANGE' => 'Order status', 'PAYMENT' => 'Payment',
    'GRADE' => 'Grade', 'LOGIN' => 'Signed in', 'LOGOUT' => 'Signed out', 'LOGIN_FAILED' => 'Sign-in failed'];
$tone = ['CREATE' => 'ok', 'UPDATE' => 'info', 'ARCHIVE' => 'muted', 'RESTORE' => 'teal', 'STATUS_CHANGE' => 'rose', 'PAYMENT' => 'ok', 'GRADE' => 'warn',
    'LOGIN' => 'muted', 'LOGOUT' => 'muted', 'LOGIN_FAILED' => 'bad'];
$people = [];
foreach ($logs as $l) {
    if ($l['user_id']) {
        $people[(int) $l['user_id']] = user_name((int) $l['user_id']);
    }
}
asort($people);

/** Old → new values as a small table. */
function changes_html(?string $old, ?string $new): string
{
    $o = $old ? (json_decode($old, true) ?: []) : [];
    $n = $new ? (json_decode($new, true) ?: []) : [];
    $keys = array_unique(array_merge(array_keys((array) $o), array_keys((array) $n)));
    if (!$keys) {
        return '<p class="muted small">No field changes were recorded for this entry.</p>';
    }
    $fmt = fn ($v) => $v === null ? '<span class="faint">empty</span>' : e(is_scalar($v) ? (string) $v : json_encode($v, JSON_UNESCAPED_UNICODE));
    $h = '<table class="diff"><thead><tr><th>Field</th><th>Before</th><th>After</th></tr></thead><tbody>';
    foreach ($keys as $k) {
        $h .= '<tr><td>' . e(str_replace('_', ' ', (string) $k)) . '</td><td>' . $fmt($o[$k] ?? null) . '</td><td>' . $fmt($n[$k] ?? null) . '</td></tr>';
    }
    return $h . '</tbody></table>';
}

$active = 'admin.activity';
$page_title = 'Activity log';
$page_subtitle = 'Every change and who made it · ' . number_format(count($logs)) . ' entries';
require ROOT_PATH . '/components/app-start.php';
?>
<div class="toolbar" style="margin-bottom:12px">
    <div class="search-box"><?= icon('search') ?><input class="input" type="search" placeholder="Search what happened" data-search="#log" aria-label="Search the log"></div>
    <select class="select input-sm" data-filter="#log" data-key="module" aria-label="Area"><option value="">All areas</option><?php foreach ($modules as $m): ?><option value="<?= e(str_replace(' ', '_', $m)) ?>"><?= e($m) ?></option><?php endforeach; ?></select>
    <select class="select input-sm" data-filter="#log" data-key="action" aria-label="Kind"><option value="">All kinds</option><?php foreach ($actions as $k => $l): ?><option value="<?= $k ?>"><?= e($l) ?></option><?php endforeach; ?></select>
    <select class="select input-sm" data-filter="#log" data-key="who" aria-label="Person"><option value="">Everyone</option><option value="system">System</option><?php foreach ($people as $id => $n): ?><option value="u<?= $id ?>"><?= e($n) ?></option><?php endforeach; ?></select>
</div>
<div class="panel table-wrap">
    <table class="table table-compact log-table" id="log" data-page-size="30">
        <thead><tr><th>When</th><th>Who</th><th>Kind</th><th>Area</th><th>What happened</th><th><span class="visually-hidden">Details</span></th></tr></thead>
        <tbody>
        <?php foreach ($logs as $l):
            $hasDetail = $l['old_values'] || $l['new_values'] || $l['ip_address']; ?>
        <tr data-module="<?= e(str_replace(' ', '_', $l['module'])) ?>" data-action="<?= e($l['action']) ?>" data-who="<?= $l['user_id'] ? 'u' . (int) $l['user_id'] : 'system' ?>">
            <td class="nowrap small"><?= e(fmt_datetime($l['created_at'])) ?></td>
            <td class="nowrap"><?= $l['user_id'] ? e(user_name((int) $l['user_id'])) : '<span class="faint">System</span>' ?></td>
            <td><span class="badge tone-<?= $tone[$l['action']] ?? 'muted' ?>"><?= e($actions[$l['action']] ?? $l['action']) ?></span></td>
            <td class="small muted nowrap"><?= e($l['module']) ?></td>
            <td><?= e($l['description']) ?></td>
            <td class="actions"><?php if ($hasDetail): ?><button type="button" class="expander" data-log-expand aria-expanded="false" aria-label="Show details"><?= icon('chevron-down') ?></button><?php endif; ?></td>
        </tr>
        <?php if ($hasDetail): ?>
        <tr class="detail-row" hidden data-open="0"><td colspan="6" class="log-detail">
            <?= changes_html($l['old_values'], $l['new_values']) ?>
            <p class="small faint" style="margin-top:8px"><?= $l['table_name'] ? e($l['table_name']) . ' #' . e((string) $l['record_id']) . ' · ' : '' ?><?= e($l['ip_address'] ?? '') ?> · <?= e(mb_strimwidth((string) $l['user_agent'], 0, 80, '…')) ?></p>
        </td></tr>
        <?php endif; ?>
        <?php endforeach; ?>
        </tbody>
    </table>
    <div class="pager" data-pager="#log"></div>
</div>
<script>
document.addEventListener("click", (e) => {
  const b = e.target.closest("[data-log-expand]");
  if (!b) return;
  const d = b.closest("tr").nextElementSibling;
  const open = d.dataset.open !== "1";
  d.dataset.open = open ? "1" : "0";
  d.hidden = !open;
  b.setAttribute("aria-expanded", open ? "true" : "false");
});
</script>
<?php require ROOT_PATH . '/components/app-end.php'; ?>
