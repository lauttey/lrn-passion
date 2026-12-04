<?php
/** Admin settings: café details, hours (and dates on the opening calendar), delivery and payment options. */
require __DIR__ . '/_api.php';

api_run(function (array $in) {
    $me = api_require_role('ADMIN');
    if (($in['action'] ?? '') === 'reset_demo') {
        if (DATA_SOURCE !== 'mock') {
            fail('Demo data can only be reset while the app runs on the demo data.');
        }
        Store::reset();
        Store::transaction(fn (StoreTx $tx) => audit_tx($tx, 'UPDATE', 'Settings', null, null, 'Reset the demo data'));
        return [];
    }
    if (($in['action'] ?? '') === 'test_email') {
        require_once ROOT_PATH . '/includes/mailer.php';
        $to = clean_email((string) ($in['to'] ?? ''));
        $cafe = setting('cafe_name', APP_NAME);
        try {
            send_mail($to, "Test e-mail from {$cafe}", '<p style="font-family:Arial,sans-serif">It works! Receipts will be sent from <strong>' . e(mail_from()) . '</strong> when orders are completed.</p>',
                "It works! Receipts will be sent from " . mail_from() . " when orders are completed.");
        } catch (RuntimeException $e) {
            fail($e->getMessage());
        }
        return ['to' => $to];
    }
    if (($in['action'] ?? '') === 'special_day') {
        return ['special' => save_special_day($me, $in)];
    }
    if (($in['action'] ?? '') !== 'save') {
        fail('Unknown action.');
    }
    save_settings($me, $in);
    return [];
});
