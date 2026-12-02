<?php
/**
 * Loaded at the top of every page and API endpoint.
 */
define('ROOT_PATH', dirname(__DIR__));

require ROOT_PATH . '/connection/config.php';
date_default_timezone_set(APP_TIMEZONE);

// Where the data lives: the demo JSON file, or SQL Server (LRNPH_OJT). Both give the same Store API.
if (DATA_SOURCE === 'mssql') {
    require ROOT_PATH . '/connection/db.php';
    require ROOT_PATH . '/connection/sql_store.php';
} else {
    require ROOT_PATH . '/connection/mock_store.php';
}

require ROOT_PATH . '/includes/helpers.php';
require ROOT_PATH . '/includes/queries.php';
require ROOT_PATH . '/includes/actions.php';
require ROOT_PATH . '/includes/assistant.php';
require ROOT_PATH . '/auth/auth.php';
require ROOT_PATH . '/components/ui.php';

if (session_status() !== PHP_SESSION_ACTIVE) {
    session_name('lrnpassion');
    session_set_cookie_params([
        'path'     => base_url() . '/',
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    session_start();
}
