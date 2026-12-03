<?php
/** Staff order board: move an order to its next step, cancel it, or ask whether anything changed. */
require __DIR__ . '/_api.php';

api_run(function (array $in) {
    $me = api_require_role('STAFF', 'SUPERVISOR');
    switch ($in['action'] ?? '') {
        case 'advance':
            return advance_order($me, (int) ($in['order_id'] ?? 0), !empty($in['runner_id']) ? (int) $in['runner_id'] : null);
        case 'cancel':
            cancel_order($me, (int) ($in['order_id'] ?? 0), 'STAFF', (string) ($in['reason'] ?? ''));
            return [];
        case 'version':
            return ['version' => queue_version()];
    }
    fail('Unknown action.');
});
