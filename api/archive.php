<?php
/**
 * Archive and delete (admins). archive / restore / delete: { table, id }.
 * Tables: categories, products, addon_groups, users, site_sections, carousel_slides, site_events, gallery_photos.
 * Archive hides a row (restorable from Manage → Archive); delete hides it for good. Nothing leaves the database.
 */
require __DIR__ . '/_api.php';

api_run(function (array $in) {
    $me = api_require_role('ADMIN');
    $table = (string) ($in['table'] ?? '');
    $id = (int) ($in['id'] ?? 0);
    if (!isset(ARCHIVABLE[$table]) || $table === 'inventory_batches') {
        fail('That list can\'t be changed here.');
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
