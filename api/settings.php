<?php
/** Admin settings: café details, hours, delivery and payment options. */
require __DIR__ . '/_api.php';

api_run(function (array $in) {
    $me = api_require_role('ADMIN');
    if (($in['action'] ?? '') === 'reset_demo') {
        if (DATA_SOURCE !== 'mock') {
            fail('Demo data can only be reset while the app runs on the demo data.');
        }
        Store::reset();
        return [];
    }
    if (($in['action'] ?? '') !== 'save') {
        fail('Unknown action.');
    }
    save_settings($me, $in);
    return [];
});
