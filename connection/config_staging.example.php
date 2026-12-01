<?php
/**
 * Copy this file to config_staging.php (same folder) and fill in the real values.
 * config_staging.php is ignored by Git, so the password never goes to GitHub.
 */

// Switch from the demo data to SQL Server once database/schema.sql (and seed.sql) have been run in LRNPH_OJT
// and the SQL Server data layer is in place:
// define('DATA_SOURCE', 'mssql');

$DB_CONFIG['password'] = 'your-lrnph_ojt-password';

// PayMongo test keys
// $PAYMONGO_CONFIG['public_key'] = 'pk_test_...';
// $PAYMONGO_CONFIG['secret_key'] = 'sk_test_...';
// $PAYMONGO_CONFIG['webhook_secret'] = 'whsec_...';

// define('GOOGLE_MAPS_API_KEY', 'AIza...');
