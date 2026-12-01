<?php
/**
 * SQL Server data store — used when DATA_SOURCE is 'mssql'.
 *
 * Same API as the demo store in mock_store.php, so the pages, includes/queries.php and includes/actions.php work
 * unchanged on either one:
 *   Store::all('orders')                 every row of a table (read once per page load, then reused)
 *   Store::transaction(function (StoreTx $tx) { ... })
 *        $tx->all / find / where / insert / update    run inside one SQL Server transaction
 *
 * Table names: the app uses the short name ('orders'); the database has dbo.lrnpassion_orders
 * (the 'table' entry in schema_map.php).
 *
 * Saving works like the demo store: one save at a time. Each transaction takes an application lock
 * (sp_getapplock) for its whole length, so two people can't sell the last croissant at the same moment.
 * Nothing is ever deleted; records are archived (archived_at).
 */

final class Store
{
    private static array $cache = [];
    private static ?array $schema = null;

    public static function schema(): array
    {
        if (self::$schema === null) {
            self::$schema = require __DIR__ . '/schema_map.php';
        }
        return self::$schema;
    }

    /** dbo.lrnpassion_<table>, checked against the schema so no other table can be reached. */
    public static function table(string $table): string
    {
        $def = self::schema()[$table] ?? null;
        if (!$def) {
            throw new InvalidArgumentException("Unknown table: $table");
        }
        return 'dbo.[' . $def['table'] . ']';
    }

    public static function quoteCol(string $table, string $col): string
    {
        if (!array_key_exists($col, self::schema()[$table]['columns'])) {
            throw new InvalidArgumentException("Unknown column $table.$col");
        }
        return '[' . $col . ']';
    }

    /** Every row of $table, read once per page load. */
    public static function all(string $table): array
    {
        if (!isset(self::$cache[$table])) {
            $rows = db()->query('SELECT * FROM ' . self::table($table))->fetchAll(PDO::FETCH_ASSOC);
            self::$cache[$table] = array_map(fn ($r) => self::fromDb($table, $r), $rows);
        }
        return self::$cache[$table];
    }

    public static function meta(string $key)
    {
        return null;
    }

    /** Forget what was read, so the next read sees the latest saves. */
    public static function forget(?array $tables = null): void
    {
        if ($tables === null) {
            self::$cache = [];
            return;
        }
        foreach ($tables as $t) {
            unset(self::$cache[$t]);
        }
    }

    /** The demo data can't be reset on the real database. */
    public static function reset(): void
    {
        throw new RuntimeException('The demo data reset only works on the demo store, not on SQL Server.');
    }

    /**
     * Run changes as one unit. Whatever $fn returns is returned; if it throws (for example a fail() with a
     * message for the user), nothing it did is saved.
     */
    public static function transaction(callable $fn)
    {
        $pdo = db();
        $pdo->beginTransaction();
        try {
            $pdo->exec("DECLARE @r INT; EXEC @r = sp_getapplock @Resource = N'lrnpassion', @LockMode = N'Exclusive', @LockOwner = N'Transaction', @LockTimeout = 15000;
                        IF @r < 0 THROW 50001, N'The café system is busy saving another change. Try again in a moment.', 1;");
            $tx = new StoreTx($pdo);
            $result = $fn($tx);
            $pdo->commit();
            self::forget($tx->touched());
            return $result;
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }
    }

    /** Values from SQL Server in the same shapes the demo store uses (ints, 2-decimal floats, 'Y-m-d H:i:s'). */
    public static function fromDb(string $table, array $row): array
    {
        $cols = self::schema()[$table]['columns'];
        foreach ($row as $col => $val) {
            if ($val === null) {
                continue;
            }
            switch ($cols[$col] ?? 'string') {
                case 'int':
                    $row[$col] = (int) $val;
                    break;
                case 'decimal':
                    $row[$col] = round((float) $val, 2);
                    break;
                case 'datetime':
                    $row[$col] = substr(str_replace('T', ' ', (string) $val), 0, 19);
                    break;
                case 'date':
                    $row[$col] = substr((string) $val, 0, 10);
                    break;
                case 'time':
                    $row[$col] = substr((string) $val, 0, 8);
                    break;
            }
        }
        return $row;
    }

    /** A value on its way into SQL Server: empty text is NULL, like the demo store. */
    public static function toDb($val, string $kind)
    {
        if ($val === null || $val === '') {
            return null;
        }
        switch ($kind) {
            case 'int':
                return (int) $val;
            case 'decimal':
                return number_format(round((float) $val, 2), 2, '.', '');
            default:
                return is_string($val) ? trim($val) : (is_bool($val) ? (int) $val : $val);
        }
    }
}

final class StoreTx
{
    private array $touched = [];

    public function __construct(private PDO $pdo)
    {
    }

    /** Tables changed in this transaction (their cached reads are dropped after it commits). */
    public function touched(): array
    {
        return array_keys($this->touched);
    }

    public function all(string $table): array
    {
        $rows = $this->pdo->query('SELECT * FROM ' . Store::table($table))->fetchAll(PDO::FETCH_ASSOC);
        return array_map(fn ($r) => Store::fromDb($table, $r), $rows);
    }

    /** Rows matching $where: column => value pairs (run as SQL), or a callable (checked in PHP). */
    public function where(string $table, $where): array
    {
        if (is_callable($where)) {
            return array_values(array_filter($this->all($table), fn ($r) => (bool) $where($r)));
        }
        [$sql, $params] = $this->whereSql($table, $where);
        $st = $this->pdo->prepare('SELECT * FROM ' . Store::table($table) . $sql);
        $st->execute($params);
        return array_map(fn ($r) => Store::fromDb($table, $r), $st->fetchAll(PDO::FETCH_ASSOC));
    }

    public function find(string $table, $where): ?array
    {
        if (is_callable($where)) {
            return $this->where($table, $where)[0] ?? null;
        }
        [$sql, $params] = $this->whereSql($table, $where);
        $st = $this->pdo->prepare('SELECT TOP (1) * FROM ' . Store::table($table) . $sql);
        $st->execute($params);
        $r = $st->fetch(PDO::FETCH_ASSOC);
        return $r ? Store::fromDb($table, $r) : null;
    }

    /**
     * Insert a row and return it as saved (with its new id and the database defaults).
     * Columns left out get their default from SQL Server.
     */
    public function insert(string $table, array $row): array
    {
        $def = Store::schema()[$table];
        $pk = $def['pk'][0];
        $cols = [];
        $params = [];
        foreach ($def['columns'] as $col => $kind) {
            if (!array_key_exists($col, $row)) {
                continue;
            }
            $v = Store::toDb($row[$col], $kind);
            if ($v === null) {
                continue;   // let the column's default (or NULL) apply
            }
            $cols[] = Store::quoteCol($table, $col);
            $params[] = $v;
        }
        $explicitId = $def['identity'] && !empty($row[$pk]);
        $sql = 'INSERT INTO ' . Store::table($table) . ($cols ? ' (' . implode(', ', $cols) . ')' : '')
            . ' OUTPUT INSERTED.*' . ($cols ? ' VALUES (' . implode(', ', array_fill(0, count($cols), '?')) . ')' : ' DEFAULT VALUES');
        if ($explicitId) {
            $this->pdo->exec('SET IDENTITY_INSERT ' . Store::table($table) . ' ON');
        }
        try {
            $st = $this->pdo->prepare($sql);
            $st->execute($params);
            $saved = $st->fetch(PDO::FETCH_ASSOC);
            $st->closeCursor();
        } finally {
            if ($explicitId) {
                $this->pdo->exec('SET IDENTITY_INSERT ' . Store::table($table) . ' OFF');
            }
        }
        $this->touched[$table] = true;
        return Store::fromDb($table, $saved);
    }

    /** Update the rows matching $where (column => value pairs, or a callable). Returns the updated rows. */
    public function update(string $table, $where, array $changes): array
    {
        $def = Store::schema()[$table];
        $set = [];
        $params = [];
        foreach ($changes as $col => $val) {
            if (!array_key_exists($col, $def['columns'])) {
                continue;
            }
            $set[] = Store::quoteCol($table, $col) . ' = ?';
            $params[] = Store::toDb($val, $def['columns'][$col]);
        }
        if (array_key_exists('updated_at', $def['columns']) && !array_key_exists('updated_at', $changes)) {
            $set[] = '[updated_at] = ?';
            $params[] = date('Y-m-d H:i:s');
        }
        if (!$set) {
            return [];
        }
        $this->touched[$table] = true;
        if (is_callable($where)) {
            // pick the rows in PHP, then update each one by its key
            $out = [];
            foreach ($this->where($table, $where) as $r) {
                $keys = array_intersect_key($r, array_flip($def['pk']));
                $out = array_merge($out, $this->update($table, $keys, $changes));
            }
            return $out;
        }
        [$wsql, $wparams] = $this->whereSql($table, $where);
        $st = $this->pdo->prepare('UPDATE ' . Store::table($table) . ' SET ' . implode(', ', $set) . ' OUTPUT INSERTED.*' . $wsql);
        $st->execute(array_merge($params, $wparams));
        return array_map(fn ($r) => Store::fromDb($table, $r), $st->fetchAll(PDO::FETCH_ASSOC));
    }

    /** The system never deletes data: records are archived (archived_at) instead. */
    public function delete(string $table, $where): array
    {
        throw new LogicException("Tried to delete from $table. Passion archives records instead of deleting them.");
    }

    private function whereSql(string $table, array $where): array
    {
        if (!$where) {
            return ['', []];
        }
        $kinds = Store::schema()[$table]['columns'];
        $parts = [];
        $params = [];
        foreach ($where as $col => $val) {
            if ($val === null) {
                $parts[] = Store::quoteCol($table, $col) . ' IS NULL';
                continue;
            }
            $parts[] = Store::quoteCol($table, $col) . ' = ?';
            $params[] = Store::toDb($val, $kinds[$col]) ?? '';
        }
        return [' WHERE ' . implode(' AND ', $parts), $params];
    }
}
