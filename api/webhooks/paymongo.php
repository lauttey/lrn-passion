<?php
/**
 * PayMongo webhook endpoint (ready for when the site is online with real PayMongo keys).
 *
 * Register this URL in the PayMongo dashboard (Settings → Webhooks) or through the API and subscribe
 * to checkout_session.payment.paid (and payment.failed if you want failures recorded).
 * PayMongo must be able to reach it over HTTPS, so it does nothing useful on localhost.
 *
 * Verification: the Paymongo-Signature header looks like "t=1496734173,te=<test sig>,li=<live sig>".
 * Compute HMAC-SHA256 of "<t>.<raw body>" with the webhook secret and compare it with te (test mode)
 * or li (live mode). Reject the call if it does not match.
 */
require dirname(__DIR__, 2) . '/includes/bootstrap.php';

// no webhook secret set (config_staging.php): refuse every call, since nothing can be checked
if ((string) ($PAYMONGO_CONFIG['webhook_secret'] ?? '') === '') {
    http_response_code(503);
    echo 'webhook secret not set';
    exit;
}

$raw = (string) file_get_contents('php://input');
$header = $_SERVER['HTTP_PAYMONGO_SIGNATURE'] ?? '';
$parts = [];
foreach (explode(',', $header) as $piece) {
    [$k, $v] = array_pad(explode('=', trim($piece), 2), 2, '');
    $parts[$k] = $v;
}
$event = json_decode($raw, true);
$live = (bool) ($event['data']['attributes']['livemode'] ?? false);
$expected = hash_hmac('sha256', ($parts['t'] ?? '') . '.' . $raw, $PAYMONGO_CONFIG['webhook_secret']);
$given = $live ? ($parts['li'] ?? '') : ($parts['te'] ?? '');

if (!$given || !hash_equals($expected, $given)) {
    // keep a trace of refused calls (someone guessing the webhook, or a wrong secret in config_staging.php)
    Store::transaction(fn (StoreTx $tx) => audit_tx($tx, 'PAYMENT', 'Payments', 'paymongo_webhook_events', null,
        'Refused a PayMongo webhook call with an invalid signature', null, ['ip' => $_SERVER['REMOTE_ADDR'] ?? ''], null));
    http_response_code(401);
    echo 'invalid signature';
    exit;
}

$eventId = $event['data']['id'] ?? '';
$type = $event['data']['attributes']['type'] ?? '';
$resource = $event['data']['attributes']['data'] ?? [];

// Answer quickly; PayMongo retries when it does not get a 2xx.
$seen = row_by('paymongo_webhook_events', 'paymongo_event_id', $eventId);
$payment = $type === 'checkout_session.payment.paid' ? row_by('payments', 'paymongo_checkout_session_id', $resource['id'] ?? '') : null;
$status = 'IGNORED';
if (!$seen && $payment) {
    try {
        $paid = $resource['attributes']['payments'][0] ?? [];
        confirm_paymongo($resource['id'], true, $paid['attributes']['source']['type'] ?? 'gcash');
        $status = 'PROCESSED';
    } catch (Throwable $e) {
        $status = 'FAILED';
    }
}
if (!$seen) {
    Store::transaction(function (StoreTx $tx) use ($eventId, $type, $payment, $raw, $status) {
        $tx->insert('paymongo_webhook_events', [
            'paymongo_event_id' => $eventId, 'event_type' => $type, 'payment_id' => $payment['payment_id'] ?? null, 'payload' => $raw,
            'signature_valid' => 1, 'processing_status' => $status, 'received_at' => now(), 'processed_at' => now(),
        ]);
    });
}

http_response_code(200);
echo 'ok';
