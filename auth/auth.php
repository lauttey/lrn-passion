<?php
/**
 * Sign-in, roles and page access.
 *
 * Roles stack: one account can be Customer, Staff, Supervisor and Admin at once. Each page belongs to one or more
 * roles, the left-side navigation lists the pages of every role the account holds, and every page and API call
 * checks the role again on the server.
 *   Supervisor  runs the café day to day: Today, Analytics, Order history, Inventory, Schedule & grades,
 *               Manage Home Page, Manage Menu, and the Archive of menu and home page items
 *   Admin       sets Passion up: Manage stations, Manage Users, Settings, Activity log, and the Archive of
 *               stations and accounts
 */

const ROLE_LABELS = ['CUSTOMER' => 'Customer', 'STAFF' => 'Staff', 'SUPERVISOR' => 'Supervisor', 'ADMIN' => 'Admin'];

/**
 * Page registry: key => [label, path, role ('*' = any signed-in user, 'STAFF|SUPERVISOR' = either), nav group, icon].
 * Nav groups: order (Customer), counter (Staff), supervise (Supervisor), admin (Admin). A page shared by two roles
 * lists two groups ('counter|supervise'): it shows in the first group whose role the account holds.
 */
const PAGES = [
    'customer.order'  => ['Menu', 'pages/customer/order.php', 'CUSTOMER', 'order', 'menu-book'],
    'customer.orders' => ['My orders', 'pages/customer/orders.php', 'CUSTOMER', 'order', 'receipt'],
    'staff.orders'    => ['Orders', 'pages/staff/orders.php', 'STAFF', 'counter', 'clipboard'],
    'staff.pos'       => ['POS', 'pages/staff/pos.php', 'STAFF', 'counter', 'register'],
    'staff.history'   => ['Order history', 'pages/staff/history.php', 'STAFF|SUPERVISOR', 'counter|supervise', 'history'],
    'staff.inventory' => ['Inventory', 'pages/staff/inventory.php', 'STAFF|SUPERVISOR', 'counter|supervise', 'box'],
    'staff.schedule'  => ['Schedule', 'pages/staff/schedule.php', 'STAFF', 'counter', 'calendar'],
    'admin.today'     => ['Today', 'pages/admin/today.php', 'SUPERVISOR', 'supervise', 'sun'],
    'admin.analytics' => ['Analytics', 'pages/admin/analytics.php', 'SUPERVISOR', 'supervise', 'chart'],
    'admin.schedule'  => ['Schedule & grades', 'pages/admin/schedule.php', 'SUPERVISOR', 'supervise', 'calendar-check'],
    'admin.home'      => ['Manage Home Page', 'pages/admin/home.php', 'SUPERVISOR', 'supervise', 'layout'],
    'admin.menu'      => ['Manage Menu', 'pages/admin/menu.php', 'SUPERVISOR', 'supervise', 'menu-book'],
    'admin.stations'  => ['Manage stations', 'pages/admin/stations.php', 'ADMIN', 'admin', 'layers'],
    'admin.users'     => ['Manage Users', 'pages/admin/users.php', 'ADMIN', 'admin', 'users'],
    'admin.settings'  => ['Settings', 'pages/admin/settings.php', 'ADMIN', 'admin', 'cog'],
    'admin.activity'  => ['Activity log', 'pages/admin/activity.php', 'ADMIN', 'admin', 'shield'],
    'admin.archive'   => ['Archive', 'pages/admin/archive.php', 'SUPERVISOR|ADMIN', 'supervise|admin', 'archive'],
    'account'         => ['My account', 'pages/account.php', '*', null, 'user'],
];

const NAV_GROUPS = [
    'order'   => ['label' => 'Order', 'role' => 'CUSTOMER'],
    'counter' => ['label' => 'Counter', 'role' => 'STAFF'],
    'supervise' => ['label' => 'Supervise', 'role' => 'SUPERVISOR'],
    'admin'   => ['label' => 'Admin', 'role' => 'ADMIN'],
];

function current_user(bool $fresh = false): ?array
{
    static $cache = false;
    if ($cache !== false && !$fresh) {
        return $cache;
    }
    $id = $_SESSION['user_id'] ?? null;
    if (!$id) {
        return $cache = null;
    }
    $user = row_by('users', 'user_id', $id);
    if (!$user || $user['account_status'] !== 'ACTIVE' || is_removed($user)) {
        unset($_SESSION['user_id']);
        return $cache = null;
    }
    return $cache = $user;
}

/** Role rows the user holds now (taken-away roles are archived, not deleted). */
function user_roles(int $userId): array
{
    $roleIds = [];
    foreach (rows_where('user_roles', 'user_id', $userId) as $ur) {
        if (!is_removed($ur)) {
            $roleIds[] = (int) $ur['role_id'];
        }
    }
    $out = array_values(array_filter(rows('roles'), fn ($r) => in_array((int) $r['role_id'], $roleIds, true)));
    usort($out, fn ($a, $b) => (int) $a['role_id'] <=> (int) $b['role_id']);
    return $out;
}

/** ['CUSTOMER', 'STAFF', ...] */
function user_role_codes(int $userId, bool $fresh = false): array
{
    static $cache = [];
    if ($fresh || !isset($cache[$userId])) {
        $cache[$userId] = array_map(fn ($r) => $r['role_code'], user_roles($userId));
    }
    return $cache[$userId];
}

function has_role(string $code, ?array $user = null): bool
{
    $user ??= current_user();
    return $user ? in_array($code, user_role_codes((int) $user['user_id']), true) : false;
}

/** Can the signed-in user open page $key? */
function can_open(string $key): bool
{
    $u = current_user();
    $page = PAGES[$key] ?? null;
    if (!$u || !$page) {
        return false;
    }
    if ($page[2] === '*') {
        return true;
    }
    foreach (explode('|', $page[2]) as $role) {
        if (has_role($role, $u)) {
            return true;
        }
    }
    return false;
}

function page_url(string $key): string
{
    return url(PAGES[$key][1]);
}

/** The nav group a page shows in for the signed-in user: the first of its groups whose role they hold. */
function page_nav_group(string $key): ?string
{
    $groups = PAGES[$key][3] ? explode('|', PAGES[$key][3]) : [];
    foreach ($groups as $g) {
        if (has_role(NAV_GROUPS[$g]['role'])) {
            return $g;
        }
    }
    return $groups[0] ?? null;
}

/** Pages of one nav group the user can open, in order. Staff+Supervisor accounts use Schedule & grades. */
function nav_group_pages(string $group): array
{
    $out = [];
    foreach (PAGES as $key => $p) {
        if (!can_open($key) || page_nav_group($key) !== $group) {
            continue;
        }
        if ($key === 'staff.schedule' && has_role('SUPERVISOR')) {
            continue;
        }
        $out[$key] = $p;
    }
    return $out;
}

function require_login(): array
{
    $u = current_user();
    if (!$u) {
        $next = $_SERVER['REQUEST_URI'] ?? '';
        redirect('auth/login.php' . ($next ? '?next=' . urlencode($next) : ''));
    }
    return $u;
}

/** Page guard: sign in first, then the page's role. */
function require_page(string $key): array
{
    $u = require_login();
    if (!can_open($key)) {
        http_response_code(403);
        $page_title = 'No access';
        require ROOT_PATH . '/components/no-access.php';
        exit;
    }
    return $u;
}

/** API guard: JSON errors instead of redirects. Allowed when the user holds any of $roles. */
function api_require_role(string ...$roles): array
{
    $u = current_user();
    if (!$u) {
        json_out(['ok' => false, 'error' => 'Your session ended. Sign in again.'], 401);
    }
    foreach ($roles as $r) {
        if (has_role($r, $u)) {
            return $u;
        }
    }
    json_out(['ok' => false, 'error' => "Your account doesn't have the role for this. Ask an admin."], 403);
}

function attempt_login(string $email, string $password): array
{
    $email = strtolower(trim($email));
    $user = null;
    foreach (rows('users') as $u) {
        if (strtolower($u['email']) === $email && !is_removed($u)) {
            $user = $u;
            break;
        }
    }
    if (!$user || !password_verify($password, $user['password_hash'])) {
        Store::transaction(function (StoreTx $tx) use ($email) {
            audit_tx($tx, 'LOGIN_FAILED', 'Account', 'users', null, "Failed sign-in for {$email} (wrong e-mail or password)", null, ['email' => $email], null);
        });
        return [false, 'That e-mail and password don\'t match an account.'];
    }
    if ($user['account_status'] !== 'ACTIVE') {
        Store::transaction(function (StoreTx $tx) use ($user) {
            audit_tx($tx, 'LOGIN_FAILED', 'Account', 'users', $user['user_id'], "Failed sign-in for {$user['email']} (account " . strtolower($user['account_status']) . ')', null, null, null);
        });
        return [false, 'This account is ' . strtolower($user['account_status']) . '. Contact the Passion admin.'];
    }
    if (!user_roles((int) $user['user_id'])) {
        return [false, 'This account has no role yet. Ask the Passion admin to give it one.'];
    }
    session_regenerate_id(true);
    $_SESSION['user_id'] = (int) $user['user_id'];
    Store::transaction(function (StoreTx $tx) use ($user) {
        $tx->update('users', ['user_id' => $user['user_id']], ['last_login_at' => now()]);
        audit_tx($tx, 'LOGIN', 'Account', 'users', $user['user_id'], full_name($user) . ' signed in', null, null, (int) $user['user_id']);
    });
    return [true, null];
}

function logout_user(): void
{
    $u = current_user();
    if ($u) {
        Store::transaction(function (StoreTx $tx) use ($u) {
            audit_tx($tx, 'LOGOUT', 'Account', 'users', $u['user_id'], full_name($u) . ' signed out', null, null, (int) $u['user_id']);
        });
    }
    $_SESSION = [];
    session_regenerate_id(true);
}

/**
 * Where "Order online" and sign-in lead: customers to the Order page, supervisors to Today, staff to the POS,
 * admin-only accounts to Manage Users.
 */
function landing_url(array $user, ?string $next = null): string
{
    if ($next && str_starts_with($next, base_url() . '/') && !str_contains($next, '/auth/')) {
        return $next;
    }
    $codes = user_role_codes((int) $user['user_id']);
    if (in_array('CUSTOMER', $codes, true)) {
        return page_url('customer.order');
    }
    if (in_array('SUPERVISOR', $codes, true)) {
        return page_url('admin.today');
    }
    if (in_array('STAFF', $codes, true)) {
        return page_url('staff.pos');
    }
    if (in_array('ADMIN', $codes, true)) {
        return page_url('admin.users');
    }
    return url('index.php');
}
