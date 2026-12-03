<?php
/**
 * Archive and delete. archive / restore / delete: { table, id }.
 * Supervisors: categories, products, addon_groups, site_sections, carousel_slides, site_events, gallery_photos.
 * Admins: users, stations. (archive_role() in includes/actions.php)
 * Archive hides a row (restorable from the Archive page); delete hides it for good. Nothing leaves the database.
 */
require __DIR__ . '/_api.php';

api_run(function (array $in) {
    $me = api_require_role('SUPERVISOR', 'ADMIN');
    $table = (string) ($in['table'] ?? '');
    $id = (int) ($in['id'] ?? 0);
    if (!isset(ARCHIVABLE[$table]) || $table === 'inventory_batches') {
        fail('That list can\'t be changed here.');
    }
    if (!has_role(archive_role($table), $me)) {
        fail('Only ' . (archive_role($table) === 'ADMIN' ? 'an admin' : 'a supervisor') . ' can change that. Ask one.');
    }
    switch ($in['action'] ?? '') {
        case 'archive':
            return ['name' => set_archived($table, $id, true, $me)];
        case 'restore':
            return ['name' => set_archived($table, $id, false, $me)];
        case 'delete':
            return ['name' => delete_row($table, $id, $me)];
    }
    fail('Unknown action.');
});
