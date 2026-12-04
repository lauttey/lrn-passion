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

// Google Maps key (Maps JavaScript API, Geocoding API, Places API (New)), restricted to this site's address
// define('GOOGLE_MAPS_API_KEY', 'AIza...');

// AI assistant: Groq key from console.groq.com/keys (starts with gsk_)
// $ASSISTANT_CONFIG['groq_api_key'] = 'gsk_...';
// $ASSISTANT_CONFIG['model'] = 'llama-3.3-70b-versatile';   // optional: another Groq model

// Receipt e-mails: the café's Gmail address and a Google app password (myaccount.google.com/apppasswords,
// needs 2-Step Verification on that account). The 16 letters can be pasted with or without spaces.
// $MAIL_CONFIG['gmail_address'] = 'yourcafe@gmail.com';
// $MAIL_CONFIG['app_password'] = 'abcd efgh ijkl mnop';
