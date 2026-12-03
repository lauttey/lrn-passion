<?php
/**
 * Admin: Manage stations. save: { station_id (0 = new), station_name, short_name, color_hex, description };
 * move: { station_id, dir (-1 up, 1 down) }. Archive, restore and delete go through api/archive.php (table "stations").
 */
require __DIR__ . '/_api.php';

api_run(function (array $in) {
    api_require_role('ADMIN');
    switch ($in['action'] ?? '') {
        case 'save':
            return save_station($in);
        case 'move':
            move_station((int) ($in['station_id'] ?? 0), (int) ($in['dir'] ?? 0));
            return [];
    }
    fail('Unknown action.');
});
