<?php
/**
 * Shared setup for JSON endpoints. Every endpoint is POST + JSON body, checks the CSRF token
 * (sent by scripts/app.js as the X-CSRF-Token header) and answers { ok: true, ... } or { ok: false, error }.
 */
// Anything PHP prints by itself (a warning or deprecation notice on a server with display_errors on) is caught
// here and thrown away by json_out(), so it can't break the JSON reply. It still goes to the PHP error log.
ob_start();
const API_BUFFERED = true;
// error_log() with no log file set writes to the web server's error stream, which some servers (IIS with FastCGI)
// add to the reply itself. Give it a file instead.
if ((string) ini_get('error_log') === '') {
    ini_set('error_log', sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'lrn-passion-php-errors.log');
}
require dirname(__DIR__) . '/includes/bootstrap.php';

function api_input(): array
{
    static $in = null;
    if ($in !== null) {
        return $in;
    }
    $json = json_decode((string) file_get_contents('php://input'), true);
    return $in = is_array($json) ? $json : $_POST;
}

function api_run(callable $handler): void
{
    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
        json_out(['ok' => false, 'error' => 'Send this request as POST.'], 405);
    }
    $token = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? (api_input()['csrf'] ?? null);
    if (!csrf_ok($token)) {
        json_out(['ok' => false, 'error' => 'This page expired. Refresh it and try again.'], 419);
    }
    try {
        $result = $handler(api_input());
        json_out(['ok' => true] + (is_array($result) ? $result : []));
    } catch (UserError $e) {
        json_out(['ok' => false, 'error' => $e->getMessage()], 422);
    } catch (Throwable $e) {
        json_out(['ok' => false, 'error' => 'Something went wrong on the server: ' . $e->getMessage()], 500);
    }
}
