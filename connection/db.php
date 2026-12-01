<?php
/**
 * Microsoft SQL Server connection (PDO_SQLSRV).
 *
 * Not used while DATA_SOURCE is 'mock'. To switch:
 *   1. Install the Microsoft ODBC Driver 17 or 18 for SQL Server.
 *   2. XAMPP 8.2.12 runs PHP 8.2 (thread safe, x64). Microsoft Drivers for PHP 5.13+ need PHP 8.3,
 *      so use the 5.12 package and copy php_pdo_sqlsrv_82_ts_x64.dll (and php_sqlsrv_82_ts_x64.dll)
 *      into C:\xampp\php\ext, then add to C:\xampp\php\php.ini:
 *          extension=php_pdo_sqlsrv_82_ts_x64.dll
 *          extension=php_sqlsrv_82_ts_x64.dll
 *      Restart Apache from the XAMPP control panel and check phpinfo() for "pdo_sqlsrv".
 *   3. Run database/schema.sql then database/seed.sql in SSMS (they go into LRNPH_OJT as lrnpassion_ tables).
 *      Check the connection with: C:\xampp\php\php.exe connection\check.php
 *   4. Put the password in connection/config_staging.php and set DATA_SOURCE to 'mssql' there.
 */

function db(): PDO
{
    static $pdo = null;
    if ($pdo instanceof PDO) {
        return $pdo;
    }
    global $DB_CONFIG;
    $dsn = sprintf('sqlsrv:Server=%s;Database=%s;%s', $DB_CONFIG['server'], $DB_CONFIG['database'], $DB_CONFIG['options']);
    $pdo = new PDO($dsn, $DB_CONFIG['username'], $DB_CONFIG['password'], [
        PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::SQLSRV_ATTR_FETCHES_NUMERIC_TYPE => true,
    ]);
    return $pdo;
}

/**
 * Table names in SQL Server are lrnpassion_<name> (system name, then the data). The app uses the short
 * name; sql_table() gives the real one.
 *
 * Example of how a mock query becomes a SQL query later:
 *
 *   // mock:  store_all('products')
 *   // mssql:
 *   $rows = db()->query('SELECT * FROM dbo.' . sql_table('products') . ' WHERE archived_at IS NULL ORDER BY product_name')->fetchAll();
 *
 *   // always use parameters for user input:
 *   $stmt = db()->prepare('SELECT * FROM dbo.lrnpassion_users WHERE email = ?');
 *   $stmt->execute([$email]);
 *   $user = $stmt->fetch();
 */

/** SQL Server name of a table: 'products' -> 'lrnpassion_products'. */
function sql_table(string $name): string
{
    static $map = null;
    $map ??= require __DIR__ . '/schema_map.php';
    if (!isset($map[$name])) {
        throw new InvalidArgumentException("Unknown table: $name");
    }
    return $map[$name]['table'];
}
