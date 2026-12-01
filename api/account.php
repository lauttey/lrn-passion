<?php
/** The signed-in person's own account: profile, password and notifications. */
require __DIR__ . '/_api.php';

api_run(function (array $in) {
    $me = current_user();
    if (!$me) {
        json_out(['ok' => false, 'error' => 'Your session ended. Sign in again.'], 401);
    }
    switch ($in['action'] ?? '') {
        case 'save':
            save_profile($me, $in);
            return [];
        case 'read_notifications':
            read_notifications((int) $me['user_id']);
            return [];
    }
    fail('Unknown action.');
});
