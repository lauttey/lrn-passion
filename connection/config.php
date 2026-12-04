<?php
/**
 * App configuration.
 *
 * DATA_SOURCE decides where data comes from:
 *   'mock'  — the JSON snapshot in data/ (what this static build uses, no database needed)
 *   'mssql' — Microsoft SQL Server through connection/db.php (after running database/schema.sql + seed.sql)
 *
 * Keep real passwords and PayMongo secret keys out of Git: copy this file's values into
 * connection/config_staging.php (ignored by .gitignore) and they will override these.
 */

define('APP_NAME', 'La Rose Noire Passion');
define('APP_SHORT_NAME', 'Passion');
define('APP_TIMEZONE', 'Asia/Manila');


// Leave empty to auto-detect (works for http://localhost/lrn-passion/ and the PHP built-in server).
define('BASE_URL_OVERRIDE', '');

// Microsoft SQL Server (used when DATA_SOURCE = 'mssql').
// The project lives in the LRNPH_OJT database; its tables are named lrnpassion_<name>.
// Put the real password in connection/config_staging.php (see config_staging.example.php), never here.
$DB_CONFIG = [
    'server'   => '10.2.0.167',      // add ,1433 if the server uses another port
    'database' => 'LRNPH_OJT',
    'username' => 'lrnph_ojt',
    'password' => '',
    // ODBC Driver 18 encrypts the connection and checks the server's certificate; the company server's
    // certificate isn't from a public authority, so trust it (inside the company network only).
    'options'  => 'Encrypt=1;TrustServerCertificate=1',
];

// PayMongo (test keys start with pk_test_ / sk_test_). Webhook secret starts with whsec_.
$PAYMONGO_CONFIG = [
    // Leave these empty here; put the real keys in config_staging.php.
    'public_key'     => '',
    'secret_key'     => '',
    'webhook_secret' => '',
    'api_base'       => 'https://api.paymongo.com/v1',
];

// AI assistant (the chat bubble), answered by Groq. Leave the key empty here; put it in config_staging.php
// as $ASSISTANT_CONFIG['groq_api_key'] = 'gsk_...'; While it is empty the chat bubble is hidden.
// model: any Groq chat model that supports tool use. If the Groq account can't use it, the backups are tried in order.
$ASSISTANT_CONFIG = [
    'groq_api_key'  => '',
    'model'         => 'openai/gpt-oss-20b',
    'backup_models' => ['llama-3.3-70b-versatile', 'openai/gpt-oss-120b', 'llama-3.1-8b-instant'],
];

// E-mail (receipts when an order is completed), sent through the café's Gmail account with a Google app password:
// turn on 2-Step Verification for that Google account, then create one at myaccount.google.com/apppasswords.
// Leave these empty here; put them in config_staging.php. While they are empty no e-mail is sent.
$MAIL_CONFIG = [
    'gmail_address' => '',
    'app_password'  => '',
    'from_name'     => '',        // empty: the café name from Settings
];

// Local settings: config_staging.php (an empty one is skipped; the old name, config.local.php, still works on its own)
if (is_file(__DIR__ . '/config_staging.php') && filesize(__DIR__ . '/config_staging.php') > 0) {
    require __DIR__ . '/config_staging.php';
} elseif (is_file(__DIR__ . '/config.local.php')) {
    require __DIR__ . '/config.local.php';
}

// 'mock' unless config_staging.php says otherwise
if (!defined('DATA_SOURCE')) {
    define('DATA_SOURCE', 'mock');
}

// Folder inside lrn-passion where uploaded photos and videos are saved (the web server must be able to write to it).
// A server can use another folder by defining UPLOADS_DIR in config_staging.php.
if (!defined('UPLOADS_DIR')) {
    define('UPLOADS_DIR', 'uploads');
}

// Google Maps JavaScript API key (enable Maps JavaScript API, Geocoding API and Places API (New) for it).
// Put it in config_staging.php as define('GOOGLE_MAPS_API_KEY', 'AIza...'); (not here: this file goes to GitHub)
// and restrict it to those APIs and to your site's address.
// While it is empty, the delivery step uses a built-in Pampanga address form instead of the live map.
if (!defined('GOOGLE_MAPS_API_KEY')) {
    define('GOOGLE_MAPS_API_KEY', '');
}
