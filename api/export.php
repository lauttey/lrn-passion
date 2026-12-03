<?php
/**
 * CSV downloads (opens in Excel or Google Sheets). GET, signed-in, by page access:
 *   ?what=users    Admin → Users (same role, status and search filters as the page: role, state, q)
 *   ?what=menu     Admin → Menu (q, show=on|off|unavailable|featured)
 *   ?what=history  Order history (the page's own filters: range/from/to, source, type, status, q)
 * A UTF-8 byte-order mark goes first so Excel shows ₱ and accented names correctly.
 */
require dirname(__DIR__) . '/includes/bootstrap.php';

$what = (string) ($_GET['what'] ?? '');
$pageKey = ['users' => 'admin.users', 'menu' => 'admin.menu', 'history' => 'staff.history'][$what] ?? null;
if (!$pageKey) {
    http_response_code(404);
    exit('Unknown export.');
}
$me = current_user();
if (!$me || !can_open($pageKey)) {
    http_response_code(403);
    exit('Your account cannot download this.');
}
$q = mb_strtolower(trim((string) ($_GET['q'] ?? '')));
$has = fn (string $text) => $q === '' || str_contains(mb_strtolower($text), $q);
$rows = [];

if ($what === 'users') {
    $role = (string) ($_GET['role'] ?? '');
    $state = (string) ($_GET['state'] ?? 'current');
    $rows[] = ['Name', 'E-mail', 'Phone', 'Roles', 'Status', 'Scholar ID', 'Batch', 'Training', 'Last sign-in', 'Joined'];
    foreach (users_full() as $u) {
        if (is_removed($u)) {
            continue;
        }
        $s = $u['scholar'];
        $roles = $u['roles'];
        if ($s) {
            $roles[] = 'SCHOLAR';
        }
        if (($role !== '' && !in_array($role, $roles, true)) || ($state !== '' && $state !== 'current' && $u['account_status'] !== $state)) {
            continue;
        }
        if (!$has($u['name'] . ' ' . $u['email'] . ' ' . ($s['scholar_no'] ?? ''))) {
            continue;
        }
        $rows[] = [$u['name'], $u['email'], $u['contact_number'] ?? '', implode(', ', array_map(fn ($r) => ucfirst(strtolower($r)), $u['roles'])),
            ucfirst(strtolower($u['account_status'])), $s['scholar_no'] ?? '', $s['batch']['batch_name'] ?? '',
            $s ? ucwords(strtolower(str_replace('_', ' ', $s['training_status']))) : '', $u['last_login_at'] ?? '', substr((string) ($u['created_at'] ?? ''), 0, 10)];
    }
} elseif ($what === 'menu') {
    $show = (string) ($_GET['show'] ?? '');
    $live = array_filter(categories(true), fn ($c) => !is_removed($c));
    $order = array_flip(array_map(fn ($c) => (int) $c['category_id'], array_values($live)));
    $featured = array_flip(array_map(fn ($p) => (int) $p['product_id'], featured_products()));
    $list = array_values(array_filter(catalog(true), fn ($p) => !$p['is_archived'] && isset($order[(int) $p['category_id']])));
    usort($list, fn ($a, $b) => [$order[(int) $a['category_id']], $a['product_name']] <=> [$order[(int) $b['category_id']], $b['product_name']]);
    $rows[] = ['Category', 'Product', 'SKU', 'Price', 'Sizes', 'Add-on groups', 'On today', 'Availability', 'Featured', 'Stock kept as', 'Low-stock level'];
    foreach ($list as $p) {
        $isFeat = isset($featured[(int) $p['product_id']]);
        $ok = match ($show) {
            'on' => (int) $p['is_available'] === 1,
            'off' => (int) $p['is_available'] === 0,
            'unavailable' => $p['availability']['code'] === 'UNAVAILABLE',
            'featured' => $isFeat,
            default => true,
        };
        if (!$ok || !$has($p['product_name'] . ' ' . $p['category_name'] . ' ' . $p['sku'])) {
            continue;
        }
        $rows[] = [$p['category_name'], $p['product_name'], $p['sku'], number_format((float) $p['base_price'], 2, '.', ''),
            implode('; ', array_map(fn ($s) => $s['size_name'] . ((float) $s['price_adjustment'] ? ' (+' . number_format((float) $s['price_adjustment'], 2, '.', '') . ')' : ''), $p['sizes'])),
            implode('; ', array_map(fn ($g) => $g['group_name'] ?? '', $p['addon_groups'])),
            (int) $p['is_available'] ? 'Yes' : 'No', $p['availability']['label'] ?? $p['availability']['code'], $isFeat ? 'Yes' : 'No',
            ucwords(strtolower(str_replace('_', ' ', (string) $p['stock_mode']))), $p['low_stock_level'] ?? ''];
    }
} else {
    $isDate = fn ($v) => is_string($v) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $v) ? $v : '';
    $today = today();
    [$from, $to] = match ((string) ($_GET['range'] ?? '7d')) {
        'today' => [$today, $today],
        'yesterday' => [date('Y-m-d', strtotime('-1 day')), date('Y-m-d', strtotime('-1 day'))],
        '30d' => [date('Y-m-d', strtotime('-29 days')), $today],
        'month' => [date('Y-m-01'), $today],
        'all' => ['', ''],
        'custom' => [$isDate($_GET['from'] ?? ''), $isDate($_GET['to'] ?? '')],
        default => [date('Y-m-d', strtotime('-6 days')), $today],
    };
    if ($from && $to && $from > $to) {
        [$from, $to] = [$to, $from];
    }
    $h = order_history([
        'from' => $from, 'to' => $to,
        'source' => in_array($_GET['source'] ?? '', ['ONLINE', 'POS'], true) ? $_GET['source'] : '',
        'status' => in_array($_GET['status'] ?? '', ['DONE', 'CANCELLED'], true) ? $_GET['status'] : '',
        'type' => in_array($_GET['type'] ?? '', ['DELIVERY', 'PICKUP', 'DINE_IN'], true) ? $_GET['type'] : '',
        'q' => trim((string) ($_GET['q'] ?? '')),
    ]);
    $rows[] = ['Order', 'Placed', 'Finished', 'Outcome', 'From', 'Type', 'Customer', 'Phone', 'Items', 'Pieces', 'Total', 'Paid by', 'Payment'];
    foreach ($h['orders'] as $o) {
        $pay = $o['payment'];
        $rows[] = [$o['order_number'], $o['placed_at'] ?? $o['created_at'], $o['completed_at'] ?? ($o['cancelled_at'] ?? ''), $o['status_label'],
            $o['order_channel'] === 'ONLINE' ? 'Online' : 'POS', type_label($o['order_type']),
            trim($o['customer_first_name'] . ' ' . $o['customer_last_name']) ?: 'Walk-in', $o['contact_number'] ?? '',
            implode('; ', array_map(fn ($i) => (int) $i['quantity'] . '× ' . $i['product_name'] . ($i['size_name'] ? ' (' . $i['size_name'] . ')' : ''), $o['items'])),
            array_sum(array_map(fn ($i) => (int) $i['quantity'], $o['items'])),
            number_format((float) $o['total_amount'], 2, '.', ''),
            $pay ? ucwords(strtolower(str_replace('_', ' ', $pay['payment_method']))) : '', $pay ? ucfirst(strtolower($pay['payment_status'])) : ''];
    }
}

$name = 'passion-' . $what . '-' . date('Y-m-d') . '.csv';
header('Content-Type: text/csv; charset=utf-8');
header('Content-Disposition: attachment; filename="' . $name . '"');
header('Cache-Control: no-store');
$out = fopen('php://output', 'w');
fwrite($out, "\xEF\xBB\xBF");
foreach ($rows as $r) {
    // a cell starting with = + - @ would run as a formula in Excel; a leading apostrophe keeps it as text
    fputcsv($out, array_map(fn ($v) => is_string($v) && $v !== '' && strpbrk($v[0], "=+-@\t\r") !== false ? "'" . $v : $v, $r), ',', '"', '\\');
}
fclose($out);
