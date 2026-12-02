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
    if (($in['action'] ?? '') === 'special_day') {
        return ['special' => save_special_day($me, $in)];
    }
    if (($in['action'] ?? '') !== 'save') {
        fail('Unknown action.');
    }
    save_settings($me, $in);
    return [];
});
