<?php
/**
 * Customer order actions: place (from the wizard), cancel while placed, rate once complete,
 * and start a new PayMongo attempt for an order still waiting for payment.
 */
require __DIR__ . '/_api.php';

api_run(function (array $in) {
    $me = api_require_role('CUSTOMER');
    switch ($in['action'] ?? '') {
        case 'place':
            return place_order($me, $in, 'ONLINE');
        case 'cancel':
            cancel_order($me, (int) ($in['order_id'] ?? 0), 'CUSTOMER', (string) ($in['reason'] ?? ''));
            return [];
        case 'rate':
            rate_order($me, (int) ($in['order_id'] ?? 0), (int) ($in['rating'] ?? 0), (string) ($in['comment'] ?? ''), !empty($in['show_on_home']));
            return [];
        case 'retry_payment':
            return ['checkout_url' => retry_payment($me, (int) ($in['order_id'] ?? 0))];
    }
    fail('Unknown action.');
});
