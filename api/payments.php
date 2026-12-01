<?php
/**
 * Result of the stand-in PayMongo checkout (pages/customer/pay.php).
 * With real PayMongo, the webhook (api/webhooks/paymongo.php) does this instead, never the browser.
 */
require __DIR__ . '/_api.php';

api_run(function (array $in) {
    $me = api_require_role('CUSTOMER');
    $session = (string) ($in['session'] ?? '');
    $p = row_by('payments', 'paymongo_checkout_session_id', $session);
    $o = $p ? row_by('orders', 'order_id', $p['order_id']) : null;
    if (!$o || (int) $o['customer_id'] !== (int) $me['user_id']) {
        fail('That checkout session was not found.');
    }
    $method = (string) ($in['method'] ?? 'gcash');
    if (!in_array($method, ['gcash', 'paymaya', 'card', 'qrph'], true)) {
        fail('Choose a payment method.');
    }
    $paid = ($in['result'] ?? '') === 'paid';
    confirm_paymongo($session, $paid, $method, $paid ? null : 'Declined by the bank (test)');
    return ['paid' => $paid, 'redirect' => url('pages/customer/orders.php?id=' . $o['order_id'])];
});
