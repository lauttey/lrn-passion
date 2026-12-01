<?php
/** Admin schedule: assign a day (shift + stations, or leave), take a day off the schedule, grade a finished shift. */
require __DIR__ . '/_api.php';

api_run(function (array $in) {
    $me = api_require_role('ADMIN');
    switch ($in['action'] ?? '') {
        case 'save':
            return save_duty($me, $in);
        case 'remove':
            remove_duty((int) ($in['assignment_id'] ?? 0));
            return [];
        case 'grade':
            grade_duty($me, (int) ($in['assignment_id'] ?? 0), $in['grade'] ?? null, (string) ($in['remarks'] ?? ''));
            return [];
    }
    fail('Unknown action.');
});
