<?php
/**
 * Demo data store (DATA_SOURCE = 'mock'): a JSON file instead of SQL Server. connection/sql_store.php
 * is the SQL Server version with the same API (Store::all, Store::transaction, StoreTx).
 *
 * data/mock-db.json is the read-only snapshot (same rows as database/seed.sql).
 * On first use it is copied to data/runtime/mock-db.runtime.json with every demo date moved
 * to today, so dashboards always show "today". All changes made in the app are written to the
 * runtime file, so two browsers (e.g. a customer and the POS) see the same orders.
 * Reset it from Admin → Settings, or delete the runtime file.
 */

final class Store
{
    private static ?array $db = null;
    private static ?array $schema = null;

    public static function seedFile(): string
    {
        return dirname(__DIR__) . '/data/mock-db.json';
    }

    public static function runtimeFile(): string
    {
        return dirname(__DIR__) . '/data/runtime/mock-db.runtime.json';
    }

    public static function schema(): array
    {
        if (self::$schema === null) {
            self::$schema = require __DIR__ . '/schema_map.php';
        }
        return self::$schema;
    }

    /** Load the runtime copy (creating it from the snapshot when missing). */
    public static function load(): array
    {
        if (self::$db !== null) {
            return self::$db;
        }
        $file = self::runtimeFile();
        if (!is_file($file)) {
            self::reset();
        }
        $fh = fopen($file, 'rb');
        flock($fh, LOCK_SH);
        $json = stream_get_contents($fh);
        flock($fh, LOCK_UN);
        fclose($fh);
        $data = json_decode($json, true);
        // A copy made from an older snapshot (an older version of the app, e.g. before an update was unzipped over it)
        // is rebuilt from the current one, so new demo data such as the compound map shows up.
        $stale = is_array($data) && isset($data['tables'])
            && (array_diff(array_keys(self::schema()), array_keys($data['tables'])) || ($data['seed_stamp'] ?? null) !== self::seedStamp());
        if (!is_array($data) || !isset($data['tables']) || $stale) {
            self::reset();
            return self::load();
        }
        self::$db = $data;
        return self::$db;
    }

    /** Identifies the snapshot file (size and modified time), so a newer snapshot replaces the runtime copy. */
    public static function seedStamp(): string
    {
        clearstatcache(true, self::seedFile());
        return filesize(self::seedFile()) . '-' . filemtime(self::seedFile());
    }

    /** Recreate the runtime copy from the snapshot, shifting demo dates to today. */
    public static function reset(): void
    {
        $seed = json_decode(file_get_contents(self::seedFile()), true);
        $from = new DateTimeImmutable($seed['generated_for']);
        $today = new DateTimeImmutable('today');
        $days = (int) $from->diff($today)->format('%r%a');
        if ($days !== 0) {
            $seed = self::shiftDates($seed, $days);
        }
        $seed = self::freshenOpenOrders($seed);
        $seed['shifted_by_days'] = $days;
        $seed['seed_stamp'] = self::seedStamp();
        $seed['created_at'] = date('Y-m-d H:i:s');
        $dir = dirname(self::runtimeFile());
        if (!is_dir($dir)) {
            mkdir($dir, 0775, true);
        }
        file_put_contents(self::runtimeFile(), json_encode($seed, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), LOCK_EX);
        self::$db = null;
    }

    /**
     * Orders still open in the snapshot keep their age relative to the real clock, so the queue
     * looks live whatever time the demo starts (an order placed "12 minutes ago" stays that way).
     */
    private static function freshenOpenOrders(array $seed): array
    {
        $delta = time() - strtotime($seed['now']);
        if (abs($delta) < 600) {
            return $seed;
        }
        $open = [];
        $codes = [];
        foreach ($seed['tables']['order_statuses'] as $s) {
            $codes[$s['status_id']] = $s['status_code'];
        }
        foreach ($seed['tables']['orders'] as $o) {
            if (!in_array($codes[$o['status_id']], ['COMPLETED', 'RATED', 'CANCELLED'], true)) {
                $open[$o['order_id']] = true;
            }
        }
        $payments = [];
        foreach ($seed['tables']['payments'] as $p) {
            if (isset($open[$p['order_id']])) {
                $payments[$p['payment_id']] = true;
            }
        }
        $move = function (?string $v) use ($delta) {
            return $v === null ? null : date('Y-m-d H:i:s', strtotime($v) + $delta);
        };
        $plan = [
            'orders' => ['order_id', ['placed_at', 'created_at', 'updated_at']],
            'order_status_history' => ['order_id', ['changed_at']],
            'order_deliveries' => ['order_id', ['dispatched_at']],
            'notifications' => ['order_id', ['created_at']],
            'payments' => ['order_id', ['created_at', 'updated_at', 'paid_at']],
            'order_messages' => ['order_id', ['sent_at']],
            'order_message_reads' => ['order_id', ['read_at']],
        ];
        foreach ($plan as $table => [$key, $cols]) {
            foreach ($seed['tables'][$table] as &$r) {
                if (isset($open[$r[$key]])) {
                    foreach ($cols as $c) {
                        $r[$c] = $move($r[$c]);
                    }
                }
            }
            unset($r);
        }
        foreach ($seed['tables']['paymongo_webhook_events'] as &$w) {
            if ($w['payment_id'] && isset($payments[$w['payment_id']])) {
                $w['received_at'] = $move($w['received_at']);
                $w['processed_at'] = $move($w['processed_at']);
            }
        }
        unset($w);
        $seed['open_orders_shifted_by_seconds'] = $delta;
        return $seed;
    }

    private static function shiftDates(array $seed, int $days): array
    {
        $schema = self::schema();
        $interval = ($days >= 0 ? '+' : '') . $days . ' days';
        $shiftCode = function (string $s) use ($interval): string {
            // order numbers and batch codes carry the date: PSN-261128-0001, BCH-261128-VIE-BCR-1
            return preg_replace_callback('/\b(PSN|BCH)-(\d{6})-/', function ($m) use ($interval) {
                $d = DateTimeImmutable::createFromFormat('ymd', $m[2]);
                return $d ? $m[1] . '-' . $d->modify($interval)->format('ymd') . '-' : $m[0];
            }, $s);
        };
        foreach ($seed['tables'] as $table => &$rows) {
            $cols = $schema[$table]['columns'] ?? [];
            foreach ($rows as &$row) {
                foreach ($row as $col => &$val) {
                    if ($val === null) {
                        continue;
                    }
                    $kind = $cols[$col] ?? 'string';
                    if (($kind === 'date' || $kind === 'datetime') && $col !== 'birthday') {
                        $fmt = $kind === 'date' ? 'Y-m-d' : 'Y-m-d H:i:s';
                        $val = (new DateTimeImmutable($val))->modify($interval)->format($fmt);
                    } elseif ($kind === 'string' && is_string($val) && preg_match('/(PSN|BCH)-\d{6}-/', $val)) {
                        $val = $shiftCode($val);
                    }
                }
                unset($val);
            }
            unset($row);
        }
        unset($rows);
        $seed['now'] = (new DateTimeImmutable($seed['now']))->modify($interval)->format('Y-m-d H:i:s');
        $seed['generated_for'] = (new DateTimeImmutable($seed['generated_for']))->modify($interval)->format('Y-m-d');
        return $seed;
    }

    public static function all(string $table): array
    {
        return self::load()['tables'][$table] ?? [];
    }

    public static function meta(string $key)
    {
        return self::load()[$key] ?? null;
    }

    /**
     * Run changes as one unit: the runtime file is locked, re-read, changed through $fn, and saved.
     * $fn receives a StoreTx with insert/update/delete helpers. Whatever $fn returns is returned.
     */
    public static function transaction(callable $fn)
    {
        $file = self::runtimeFile();
        if (!is_file($file)) {
            self::reset();
        }
        $fh = fopen($file, 'c+b');
        flock($fh, LOCK_EX);
        $data = json_decode(stream_get_contents($fh), true);
        $tx = new StoreTx($data, self::schema());
        try {
            $result = $fn($tx);
            $json = json_encode($tx->data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            ftruncate($fh, 0);
            rewind($fh);
            fwrite($fh, $json);
            fflush($fh);
        } finally {
            flock($fh, LOCK_UN);
            fclose($fh);
        }
        self::$db = $tx->data;
        return $result;
    }
}

final class StoreTx
{
    public array $data;
    private array $schema;

    public function __construct(array $data, array $schema)
    {
        $this->data = $data;
        $this->schema = $schema;
    }

    public function all(string $table): array
    {
        return $this->data['tables'][$table] ?? [];
    }

    public function nextId(string $table): int
    {
        $pk = $this->schema[$table]['pk'][0];
        $max = 0;
        foreach ($this->data['tables'][$table] ?? [] as $r) {
            $max = max($max, (int) $r[$pk]);
        }
        return $max + 1;
    }

    /** Insert a row; identity keys are assigned, missing columns become NULL, values are cast. */
    public function insert(string $table, array $row): array
    {
        $def = $this->schema[$table];
        if ($def['identity'] && empty($row[$def['pk'][0]])) {
            $row[$def['pk'][0]] = $this->nextId($table);
        }
        $clean = [];
        foreach ($def['columns'] as $col => $kind) {
            $clean[$col] = self::cast($row[$col] ?? null, $kind);
        }
        if (array_key_exists('created_at', $def['columns']) && $clean['created_at'] === null) {
            $clean['created_at'] = date('Y-m-d H:i:s');
        }
        $this->data['tables'][$table][] = $clean;
        return $clean;
    }

    /** Update rows matching $where (assoc of column => value, or a callable). Returns updated rows. */
    public function update(string $table, $where, array $changes): array
    {
        $def = $this->schema[$table];
        $updated = [];
        foreach ($this->data['tables'][$table] as &$r) {
            if (self::matches($r, $where)) {
                foreach ($changes as $col => $val) {
                    if (array_key_exists($col, $def['columns'])) {
                        $r[$col] = self::cast($val, $def['columns'][$col]);
                    }
                }
                if (array_key_exists('updated_at', $def['columns']) && !array_key_exists('updated_at', $changes)) {
                    $r['updated_at'] = date('Y-m-d H:i:s');
                }
                $updated[] = $r;
            }
        }
        unset($r);
        return $updated;
    }

    /** Delete rows matching $where. Returns the deleted rows. */
    /**
     * The system never deletes data: records are archived (archived_at) instead.
     * This stays only so a forgotten delete fails loudly during development.
     */
    public function delete(string $table, $where): array
    {
        throw new LogicException("Tried to delete from $table. Passion archives records instead of deleting them.");
        $keep = [];
        $gone = [];
        foreach ($this->data['tables'][$table] as $r) {
            if (self::matches($r, $where)) {
                $gone[] = $r;
            } else {
                $keep[] = $r;
            }
        }
        $this->data['tables'][$table] = $keep;
        return $gone;
    }

    public function find(string $table, $where): ?array
    {
        foreach ($this->data['tables'][$table] as $r) {
            if (self::matches($r, $where)) {
                return $r;
            }
        }
        return null;
    }

    public function where(string $table, $where): array
    {
        return array_values(array_filter($this->data['tables'][$table], fn ($r) => self::matches($r, $where)));
    }

    private static function matches(array $r, $where): bool
    {
        if (is_callable($where)) {
            return (bool) $where($r);
        }
        foreach ($where as $k => $v) {
            if ((string) ($r[$k] ?? '') !== (string) $v) {
                return false;
            }
        }
        return true;
    }

    public static function cast($val, string $kind)
    {
        if ($val === null || $val === '') {
            return $kind === 'string' ? ($val === '' ? null : null) : null;
        }
        switch ($kind) {
            case 'int':
                return is_bool($val) ? (int) $val : (int) $val;
            case 'decimal':
                return round((float) $val, 2);
            default:
                return is_string($val) ? trim($val) : $val;
        }
    }
}
