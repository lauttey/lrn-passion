<?php
/**
 * Admin schedule: assign a day (shift + stations, or leave), take a day off the schedule, grade a finished shift,
 * switch a day's Automatic option (auto_day: date, on), and read one person's grade summary
 * (summary: staff_id, period all|month|range, month, from, to, station_id, shift_id).
 */
require __DIR__ . '/_api.php';

api_run(function (array $in) {
    $me = api_require_role('ADMIN');
    switch ($in['action'] ?? '') {
        case 'save':
            return save_duty($me, $in);
        case 'remove':
            remove_duty((int) ($in['assignment_id'] ?? 0), $me);
            return [];
        case 'auto_day':
            return set_auto_day($me, (string) ($in['date'] ?? ''), !empty($in['on']) && $in['on'] !== '0' && $in['on'] !== 'false');
        case 'grade':
            grade_duty($me, (int) ($in['assignment_id'] ?? 0), $in['grade'] ?? null, (string) ($in['remarks'] ?? ''));
            return [];
        case 'summary':
            return staff_grade_summary((int) ($in['staff_id'] ?? 0), $in);
    }
    fail('Unknown action.');
});
