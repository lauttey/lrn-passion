<?php
/** Admin users: create Staff/Admin accounts, edit accounts and their Staff/Admin roles and scholar details, archive or restore. */
require __DIR__ . '/_api.php';

api_run(function (array $in) {
    $me = api_require_role('ADMIN');
    switch ($in['action'] ?? '') {
        case 'save':
            return save_user($me, $in);
        case 'archive':
            return ['name' => set_user_archived($me, (int) ($in['user_id'] ?? 0), !empty($in['archive']))];
    }
    fail('Unknown action.');
});
