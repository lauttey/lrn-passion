<?php
/**
 * Admin: Users. Admins create Staff and Admin accounts (customers sign up on their own) and can add the
 * Staff or Admin role to an existing customer. One account can hold several roles. Staff can carry scholar
 * details (batch, scholar ID, training dates). Archive hides an account (it can be restored from Manage → Archive); Delete hides it
 * for good. To block sign-in for a while, set the status to Inactive or Suspended instead.
 */
require dirname(__DIR__, 2) . '/includes/bootstrap.php';
$me = require_page('admin.users');

$users = users_full();
$batches = sort_by(rows('scholar_batches'), 'start_date', true);
$count = fn ($code) => count(array_filter($users, fn ($u) => !is_removed($u) && in_array($code, $u['roles'], true)));
$data = [];
foreach ($users as $u) {
    $data[(int) $u['user_id']] = ['user_id' => (int) $u['user_id'], 'first_name' => $u['first_name'], 'last_name' => $u['last_name'], 'email' => $u['email'],
        'contact_number' => $u['contact_number'], 'account_status' => $u['account_status'], 'roles' => $u['roles'], 'archived' => is_removed($u),
        'scholar' => $u['scholar'] ? ['batch_id' => (int) $u['scholar']['batch_id'], 'scholar_no' => $u['scholar']['scholar_no'], 'training_start' => $u['scholar']['training_start'],
            'training_end' => $u['scholar']['training_end'], 'training_status' => $u['scholar']['training_status'], 'remarks' => $u['scholar']['remarks']] : null];
}

$active = 'admin.users';
$page_title = 'Manage Users';
$page_subtitle = $count('STAFF') . ' staff · ' . $count('SUPERVISOR') . ' supervisor' . ($count('SUPERVISOR') === 1 ? '' : 's') . ' · ' . $count('ADMIN') . ' admin' . ($count('ADMIN') === 1 ? '' : 's') . ' · ' . $count('CUSTOMER') . ' customers';
$page_actions = '<button type="button" class="btn btn-primary" data-new-user>' . icon('plus') . '<span class="btn-label">Add an account</span></button>';
$page_js = ['scripts/pages/users.js'];
$page_data = ['users' => $data, 'me' => (int) $me['user_id'],
    'batches' => array_map(fn ($b) => ['id' => (int) $b['batch_id'], 'name' => $b['batch_name'], 'start' => $b['start_date'], 'end' => $b['end_date'], 'status' => $b['batch_status']], $batches)];
require ROOT_PATH . '/components/app-start.php';
$statusTone = ['ACTIVE' => 'ok', 'INACTIVE' => 'muted', 'SUSPENDED' => 'bad'];
$trainTone = ['IN_TRAINING' => 'info', 'ON_LEAVE' => 'warn', 'GRADUATED' => 'ok', 'DROPPED' => 'muted'];
?>
<p class="notice" style="margin-bottom:14px"><?= icon('info') ?><span>Customers create their own accounts when they sign up. Here you add Staff, Supervisor and Admin accounts, or give an existing customer one of those roles. <strong>Supervisors</strong> run the café day to day (Today, Analytics, Order history, Inventory, Schedule &amp; grades, Home page, Menu); <strong>Admins</strong> set Passion up (stations, users, settings, activity log). <strong>Archive</strong> hides an account until you restore it from Archive; <strong>Delete</strong> removes it for good. To block sign-in for a while, set the status to Inactive or Suspended instead.</span></p>
<div class="toolbar" style="margin-bottom:12px">
    <div class="search-box"><?= icon('search') ?><input class="input" type="search" placeholder="Name, e-mail or scholar ID" data-search="#users" aria-label="Search users"></div>
    <select class="select input-sm" data-filter="#users" data-key="roles" aria-label="Role">
        <option value="">All roles</option><option value="STAFF">Staff</option><option value="SUPERVISOR">Supervisors</option><option value="ADMIN">Admins</option><option value="CUSTOMER">Customers</option><option value="SCHOLAR">Scholars</option>
    </select>
    <select class="select input-sm" data-filter="#users" data-key="state" aria-label="Status">
        <option value="current" selected>Current accounts</option><option value="ACTIVE">Active</option><option value="INACTIVE">Inactive</option><option value="SUSPENDED">Suspended</option><option value="">Everyone</option>
    </select>
    <span class="grow"></span>
    <a class="btn" href="<?= e(url('api/export.php?what=users')) ?>" data-export="users" title="Download the accounts shown (with your search and filters) for Excel or Google Sheets"><?= icon('download') ?>Export CSV</a>
</div>
<?php $layout = chosen_layout('users', ['table' => 1, 'cards' => 1], 'table'); ?>
<div class="spread" style="margin:-4px 0 10px"><span class="small muted">Show accounts as</span><?= layout_switcher('users', ['table' => ['Table', 'table'], 'cards' => ['Cards', 'layers']], $layout) ?></div>
<div class="panel table-wrap" data-layout-target="users" data-layout="<?= e($layout) ?>">
    <table class="table" id="users" data-page-size="20" data-empty="No accounts yet. Use “Add an account” above.">
        <thead><tr><th>Name</th><th>Roles</th><th>Scholar</th><th>Status</th><th>Last sign-in</th><th class="actions"><span class="visually-hidden">Actions</span></th></tr></thead>
        <tbody>
        <?php foreach ($users as $u):
            if (is_removed($u)) { continue; }   // archived accounts are on the Archive page (admins); deleted ones are gone
            $arch = false;
            $s = $u['scholar'];
            $roleKeys = $u['roles'];
            if ($s) { $roleKeys[] = 'SCHOLAR'; }
            ?>
        <tr class="<?= $arch ? 'is-archived-row' : '' ?>" data-roles="<?= e(implode(' ', $roleKeys)) ?>" data-state="<?= $arch ? 'archived' : 'current ' . e($u['account_status']) ?>">
            <td><div class="user-cell"><span class="avatar avatar-sm"><?= e(initials($u['name'])) ?></span><div><strong><?= e($u['name']) ?><?= (int) $u['user_id'] === (int) $me['user_id'] ? ' <span class="faint">(you)</span>' : '' ?></strong><small><?= e($u['email']) ?></small></div></div></td>
            <td><?= $u['roles'] ? role_chips($u['roles']) : '<span class="faint">No role</span>' ?></td>
            <td class="small"><?php if ($s): ?><strong><?= e($s['scholar_no']) ?></strong><br><span class="muted"><?= e($s['batch']['batch_name'] ?? '') ?></span> <span class="badge tone-<?= $trainTone[$s['training_status']] ?? 'muted' ?>"><?= e(ucwords(strtolower(str_replace('_', ' ', $s['training_status'])))) ?></span><?php else: ?><span class="faint">—</span><?php endif; ?></td>
            <td><?= $arch ? '<span class="badge tone-muted">Archived</span>' : '<span class="badge tone-' . $statusTone[$u['account_status']] . '">' . e(ucfirst(strtolower($u['account_status']))) . '</span>' ?></td>
            <td class="small muted nowrap"><?= $u['last_login_at'] ? e(fmt_datetime($u['last_login_at'])) : 'Never' ?></td>
            <td class="actions">
                <?php if (!$arch): ?><button type="button" class="btn btn-sm" data-edit-user="<?= (int) $u['user_id'] ?>"><?= icon('edit') ?>Edit</button><?php endif; ?>
                <?php if ((int) $u['user_id'] !== (int) $me['user_id']): ?>
                <?= remove_buttons('users', (int) $u['user_id'], $u['name'] . '\'s account', ['note' => 'They can\'t sign in. Their orders, grades and history stay.']) ?>
                <?php endif; ?>
            </td>
        </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
    <div class="pager" data-pager="#users"></div>
</div>
<?php require ROOT_PATH . '/components/app-end.php'; ?>
