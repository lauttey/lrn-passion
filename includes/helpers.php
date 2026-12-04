<?php
/**
 * General helpers: URLs, escaping, formatting, flash messages, CSRF, array utilities.
 */

function base_url(): string
{
    static $base = null;
    if ($base !== null) {
        return $base;
    }
    if (BASE_URL_OVERRIDE !== '') {
        return $base = rtrim(BASE_URL_OVERRIDE, '/');
    }
    $root = str_replace('\\', '/', realpath(ROOT_PATH));
    $script = str_replace('\\', '/', realpath($_SERVER['SCRIPT_FILENAME'] ?? '') ?: '');
    $relDir = trim(substr(dirname($script), strlen($root)), '/');          // e.g. pages/admin
    $urlDir = rtrim(str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? '/')), '/');  // e.g. /lrn-passion/pages/admin
    if ($relDir !== '' && substr($urlDir, -strlen($relDir)) === $relDir) {
        $urlDir = substr($urlDir, 0, -strlen($relDir));
    }
    return $base = rtrim($urlDir, '/');
}

function url(string $path = ''): string
{
    return base_url() . '/' . ltrim($path, '/');
}

function asset(string $path): string
{
    $file = ROOT_PATH . '/' . ltrim($path, '/');
    $v = is_file($file) ? filemtime($file) : 1;
    return url($path) . '?v=' . $v;
}

/** "Home page" → "home-page" (for ids and anchors). */
function slug(string $s): string
{
    return trim(preg_replace('/[^a-z0-9]+/', '-', strtolower($s)), '-');
}

function e($value): string
{
    return htmlspecialchars((string) ($value ?? ''), ENT_QUOTES, 'UTF-8');
}

function money($amount, int $decimals = 2): string
{
    return '₱' . number_format((float) $amount, $decimals);
}

function money_short($amount): string
{
    $amount = (float) $amount;
    return '₱' . (floor($amount) == $amount ? number_format($amount) : number_format($amount, 2));
}

function now(): string
{
    return date('Y-m-d H:i:s');
}

function today(): string
{
    return date('Y-m-d');
}

function fmt_date(?string $value, string $format = 'M j, Y'): string
{
    return $value ? date($format, strtotime($value)) : '';
}

function fmt_time(?string $value): string
{
    return $value ? date('g:i A', strtotime($value)) : '';
}

function fmt_datetime(?string $value): string
{
    if (!$value) {
        return '';
    }
    $ts = strtotime($value);
    if (date('Y-m-d', $ts) === today()) {
        return 'Today, ' . date('g:i A', $ts);
    }
    if (date('Y-m-d', $ts) === date('Y-m-d', strtotime('-1 day'))) {
        return 'Yesterday, ' . date('g:i A', $ts);
    }
    return date('M j, g:i A', $ts);
}

function rel_time(?string $value): string
{
    if (!$value) {
        return '';
    }
    $diff = time() - strtotime($value);
    if ($diff < 0) {
        return 'in ' . human_minutes((int) ceil(-$diff / 60));
    }
    if ($diff < 60) {
        return 'just now';
    }
    if ($diff < 3600 * 12) {
        return human_minutes((int) floor($diff / 60)) . ' ago';
    }
    return fmt_datetime($value);
}

function human_minutes(int $minutes): string
{
    if ($minutes < 60) {
        return $minutes . ' min';
    }
    $h = intdiv($minutes, 60);
    $m = $minutes % 60;
    return $h . ' h' . ($m ? ' ' . $m . ' min' : '');
}

function age(?string $birthday): ?int
{
    return $birthday ? (int) (new DateTime($birthday))->diff(new DateTime('today'))->y : null;
}

function initials(string $name): string
{
    $parts = preg_split('/\s+/', trim($name));
    $first = mb_substr($parts[0] ?? '', 0, 1);
    $last = count($parts) > 1 ? mb_substr(end($parts), 0, 1) : '';
    return mb_strtoupper($first . $last);
}

function redirect(string $path): void
{
    header('Location: ' . (preg_match('#^(https?://|/)#', $path) ? $path : url($path)));
    exit;
}

function flash(string $message, string $type = 'success'): void
{
    $_SESSION['flash'][] = ['type' => $type, 'message' => $message];
}

function take_flashes(): array
{
    $f = $_SESSION['flash'] ?? [];
    unset($_SESSION['flash']);
    return $f;
}

function csrf_token(): string
{
    if (empty($_SESSION['csrf'])) {
        $_SESSION['csrf'] = bin2hex(random_bytes(16));
    }
    return $_SESSION['csrf'];
}

function csrf_field(): string
{
    return '<input type="hidden" name="csrf" value="' . e(csrf_token()) . '">';
}

function csrf_ok(?string $token): bool
{
    return is_string($token) && hash_equals(csrf_token(), $token);
}

function json_out($data, int $status = 200): void
{
    if (defined('API_BUFFERED')) {   // api/_api.php: drop stray output (PHP warnings) so the reply stays valid JSON
        $stray = '';
        while (ob_get_level() > 0) {
            $stray .= (string) ob_get_clean();
        }
        if (trim($stray) !== '') {
            error_log('API reply: dropped stray output: ' . mb_substr(trim(strip_tags($stray)), 0, 500));
        }
    }
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    // never an empty reply: text that isn't valid UTF-8 (e.g. a Windows error message) is replaced, not fatal
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE)
        ?: '{"ok":false,"error":"The server could not write its reply."}';
    exit;
}

function index_by(array $rows, string $key): array
{
    $out = [];
    foreach ($rows as $r) {
        $out[$r[$key]] = $r;
    }
    return $out;
}

function group_by(array $rows, string $key): array
{
    $out = [];
    foreach ($rows as $r) {
        $out[$r[$key]][] = $r;
    }
    return $out;
}

function sum_by(array $rows, string $key): float
{
    return array_sum(array_map(fn ($r) => (float) ($r[$key] ?? 0), $rows));
}

function sort_by(array $rows, string $key, bool $desc = false): array
{
    usort($rows, fn ($a, $b) => $desc ? ($b[$key] <=> $a[$key]) : ($a[$key] <=> $b[$key]));
    return $rows;
}

/** "Angelo Bautista" -> "Angelo" */
function first_word(string $name): string
{
    return explode(' ', trim($name))[0] ?? $name;
}

function rows(string $table): array
{
    return Store::all($table);
}

function row_by(string $table, string $column, $value): ?array
{
    foreach (Store::all($table) as $r) {
        if ((string) $r[$column] === (string) $value) {
            return $r;
        }
    }
    return null;
}

function rows_where(string $table, string $column, $value): array
{
    return array_values(array_filter(Store::all($table), fn ($r) => (string) $r[$column] === (string) $value));
}

/**
 * Archive and delete. Nothing is ever removed from the database:
 *   - archived (archived_at set): hidden, and it can be restored from the Archive page;
 *   - deleted (deleted_at set): hidden for good; it stays in the database as a record only.
 * Rows of tables without deleted_at (history rows such as a role taken away) only use archived_at.
 */
function is_removed(?array $row): bool
{
    return $row !== null && (!empty($row['archived_at']) || !empty($row['deleted_at']));
}

function is_deleted(?array $row): bool
{
    return $row !== null && !empty($row['deleted_at']);
}

/** Rows that are in use (neither archived nor deleted). Most lists show live rows only. */
function live(array $rows): array
{
    return array_values(array_filter($rows, fn ($r) => !is_removed($r)));
}

function live_rows(string $table): array
{
    return live(rows($table));
}

/** Rows that still exist for the people using the app: in use or archived (not deleted). Names stay taken by these. */
function kept_rows(string $table): array
{
    return array_values(array_filter(rows($table), fn ($r) => !is_deleted($r)));
}

function is_archived(?array $row): bool
{
    return $row !== null && !empty($row['archived_at']) && empty($row['deleted_at']);
}

function setting(string $key, $default = null)
{
    static $map = null;
    if ($map === null) {
        $map = [];
        foreach (rows('system_settings') as $s) {
            $map[$s['setting_key']] = $s['setting_value'];
        }
    }
    return $map[$key] ?? $default;
}

/** An ingredient amount in words: 1,250 g → "1.25 kg", 800 ml → "800 ml", 12 pcs → "12 pcs". */
function ingredient_amount(float $v, string $unit): string
{
    $trim = fn (float $x, int $d) => rtrim(rtrim(number_format($x, $d, '.', ','), '0'), '.');
    if ($unit === 'g' && abs($v) >= 1000) {
        return $trim($v / 1000, 2) . ' kg';
    }
    if ($unit === 'ml' && abs($v) >= 1000) {
        return $trim($v / 1000, 2) . ' L';
    }
    return $trim($v, 2) . ' ' . $unit;
}

function full_name(?array $user): string
{
    if (!$user) {
        return '';
    }
    return trim($user['first_name'] . ' ' . $user['last_name']);
}

function client_ip(): string
{
    return $_SERVER['REMOTE_ADDR'] ?? '127.0.0.1';
}

function client_agent(): string
{
    $ua = $_SERVER['HTTP_USER_AGENT'] ?? '';
    $browser = preg_match('/Edg\//', $ua) ? 'Edge' : (preg_match('/Chrome\//', $ua) ? 'Chrome' : (preg_match('/Firefox\//', $ua) ? 'Firefox' : (preg_match('/Safari\//', $ua) ? 'Safari' : 'Browser')));
    $os = preg_match('/Windows/', $ua) ? 'Windows' : (preg_match('/Android/', $ua) ? 'Android' : (preg_match('/iPhone|iPad/', $ua) ? 'iOS' : (preg_match('/Mac OS/', $ua) ? 'macOS' : 'Linux')));
    return $browser . ' on ' . $os;
}

/** Write an audit log entry inside an open transaction. */
function audit_tx(StoreTx $tx, string $action, string $module, ?string $table, $recordId, string $description, $old = null, $new = null, ?int $userId = null): void
{
    $tx->insert('audit_logs', [
        'user_id'     => $userId ?? (current_user()['user_id'] ?? null),
        'action'      => $action,
        'module'      => $module,
        'table_name'  => $table,
        'record_id'   => $recordId === null ? null : (string) $recordId,
        'description' => $description,
        'old_values'  => $old ? json_encode($old, JSON_UNESCAPED_UNICODE) : null,
        'new_values'  => $new ? json_encode($new, JSON_UNESCAPED_UNICODE) : null,
        'ip_address'  => client_ip(),
        'user_agent'  => client_agent(),
        'created_at'  => now(),
    ]);
}

/** Only the changed keys of two rows, for audit old/new values. */
function diff_rows(array $old, array $new, array $ignore = ['updated_at', 'password_hash']): array
{
    $before = [];
    $after = [];
    foreach ($new as $k => $v) {
        if (in_array($k, $ignore, true) || !array_key_exists($k, $old)) {
            continue;
        }
        if ((string) $old[$k] !== (string) $v) {
            $before[$k] = $old[$k];
            $after[$k] = $v;
        }
    }
    return [$before, $after];
}

/** True when real PayMongo keys are set in config. Then only PayMongo's webhook may confirm payments. */
function paymongo_live(): bool
{
    global $PAYMONGO_CONFIG;
    $key = (string) ($PAYMONGO_CONFIG['secret_key'] ?? '');
    return $key !== '' && !str_contains($key, 'xxxx');
}
