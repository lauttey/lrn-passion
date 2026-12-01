<?php
/**
 * Staff POS: ring up a walk-in or phone order with the same wizard customers use.
 *   place      create the order (cash, pay later, or a PayMongo QR Ph code)
 *   payment    has PayMongo confirmed the QR payment yet?
 *   test_pay   test mode only: act as PayMongo and confirm the QR payment
 */
require __DIR__ . '/_api.php';

api_run(function (array $in) {
    $me = api_require_role('STAFF');
    switch ($in['action'] ?? '') {
        case 'place':
            $channel = ($in['channel'] ?? 'WALK_IN') === 'PHONE' ? 'PHONE' : 'WALK_IN';
            return place_order($me, $in, $channel);
        case 'payment':
            $o = row_by('orders', 'order_id', (int) ($in['order_id'] ?? 0));
            if (!$o) {
                fail('That order was not found.');
            }
            return ['status' => status_code((int) $o['status_id']), 'payment_status' => $o['payment_status']];
        case 'test_pay':
            if (paymongo_live()) {
                fail('PayMongo keys are set, so payments are confirmed by PayMongo only.');
            }
            $orderId = (int) ($in['order_id'] ?? 0);
            $pending = array_values(array_filter(rows_where('payments', 'order_id', $orderId),
                fn ($p) => $p['payment_method'] === 'PAYMONGO' && $p['payment_status'] === 'PENDING' && $p['paymongo_checkout_session_id']));
            if (!$pending) {
                fail('This order has no QR payment waiting.');
            }
            return confirm_paymongo(end($pending)['paymongo_checkout_session_id'], true, 'qrph');
    }
    fail('Unknown action.');
});
