<?php
/**
 * Checks the SQL Server connection from the command line (not reachable from the browser):
 *
 *     C:\xampp\php\php.exe C:\xampp\htdocs\asencio_projects\lrn-passion\connection\check.php
 *
 * It reports, step by step: the PHP build, the SQL Server extension, the ODBC driver, signing in to LRNPH_OJT,
 * and which lrnpassion_ tables exist with how many rows. Nothing is written to the database.
 */
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
require __DIR__ . '/config.php';
$ok = fn ($m) => print("  OK    $m\n");
$bad = function ($m, $fix) {
    print("  STOP  $m\n        $fix\n");
    exit(1);
};

echo "\nLRN Passion · SQL Server check\n\n";
$ts = PHP_ZTS ? 'thread safe' : 'non thread safe';
$bits = PHP_INT_SIZE * 8 . '-bit';
$ok('PHP ' . PHP_VERSION . " ($ts, $bits) — use php_pdo_sqlsrv_" . PHP_MAJOR_VERSION . PHP_MINOR_VERSION . '_' . (PHP_ZTS ? 'ts' : 'nts') . '_x' . (PHP_INT_SIZE === 8 ? '64' : '86') . '.dll');

if (!extension_loaded('pdo_sqlsrv')) {
    $bad('The pdo_sqlsrv extension is not loaded.', 'Copy the DLL named above into C:\\xampp\\php\\ext, add  extension=' . 'php_pdo_sqlsrv_' . PHP_MAJOR_VERSION . PHP_MINOR_VERSION . '_' . (PHP_ZTS ? 'ts' : 'nts') . '_x64.dll  to C:\\xampp\\php\\php.ini, then restart Apache.');
}
$ok('pdo_sqlsrv extension loaded');

if ($DB_CONFIG['password'] === '') {
    $bad('No database password set.', 'Copy connection/config_staging.example.php to connection/config_staging.php and put the lrnph_ojt password in it.');
}

$dsn = sprintf('sqlsrv:Server=%s;Database=%s;%s', $DB_CONFIG['server'], $DB_CONFIG['database'], $DB_CONFIG['options']);
try {
    $pdo = new PDO($dsn, $DB_CONFIG['username'], $DB_CONFIG['password'], [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::SQLSRV_ATTR_QUERY_TIMEOUT => 15]);
} catch (PDOException $e) {
    $msg = $e->getMessage();
    $fix = str_contains($msg, 'ODBC Driver') || str_contains($msg, 'IM002')
        ? 'Install the Microsoft ODBC Driver 18 for SQL Server (x64), then try again.'
        : (str_contains($msg, 'Login failed') ? 'Check the username and password in config_staging.php (the same ones you use in SSMS).'
        : (str_contains($msg, 'certificate') ? 'Keep TrustServerCertificate=1 in the options in config.php.'
        : 'Check that this PC can reach ' . $DB_CONFIG['server'] . ' (same network or VPN as SSMS) and that the server name is right.'));
    $bad('Could not sign in: ' . $msg, $fix);
}
$who = $pdo->query('SELECT DB_NAME() AS db, SUSER_SNAME() AS login, @@VERSION AS v')->fetch(PDO::FETCH_ASSOC);
$ok('Signed in to ' . $who['db'] . ' as ' . $who['login']);
$ok(trim(strtok($who['v'], "\n")));

$tables = $pdo->query("SELECT t.name, SUM(p.rows) AS row_count FROM sys.tables t JOIN sys.partitions p ON p.object_id = t.object_id AND p.index_id IN (0, 1)
    WHERE t.name LIKE 'lrnpassion[_]%' GROUP BY t.name ORDER BY t.name")->fetchAll(PDO::FETCH_ASSOC);
$expected = array_map(fn ($n) => 'lrnpassion_' . $n, array_keys(require __DIR__ . '/schema_map.php'));
$have = array_column($tables, 'row_count', 'name');
$missing = array_diff($expected, array_keys($have));
if (!$tables) {
    $bad('No lrnpassion_ tables in ' . $who['db'] . ' yet.', 'Open database/schema.sql in SSMS, check that LRNPH_OJT is the selected database, press F5; then run database/seed.sql.');
}
$ok(count($have) . ' of ' . count($expected) . ' lrnpassion_ tables found');
foreach ($have as $name => $n) {
    printf("        %-42s %6d rows\n", $name, $n);
}
if ($missing) {
    echo "\n  NOTE  Missing: " . implode(', ', $missing) . "\n        Run database/schema.sql again (it rebuilds every lrnpassion_ table).\n";
}
echo "\nAll set: PHP can reach the database.\n\n";
