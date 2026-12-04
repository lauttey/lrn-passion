<?php
/**
 * Inventory batches: log a batch, bake from frozen, write off wasted or expired pieces, correct a count,
 * archive an empty batch, and switch a product on or off for today.
 * Ingredients: ingredient_change { ingredient_id, kind: restock | waste | count, quantity, reason } (staff and
 * supervisors); ingredient_save { ingredient_id (0 = new), ingredient_name, unit, low_stock_level, stock_on_hand }
 * (supervisors). Archive and delete go through api/archive.php (table "ingredients").
 */
require __DIR__ . '/_api.php';

api_run(function (array $in) {
    $me = api_require_role('STAFF', 'SUPERVISOR');
    $batchId = (int) ($in['batch_id'] ?? 0);
    switch ($in['action'] ?? '') {
        case 'add':
            return add_batch($me, $in);
        case 'bake':
            return bake_batch($me, $batchId, (int) ($in['quantity'] ?? 0));
        case 'write_off':
            write_off_batch($me, $batchId, (int) ($in['quantity'] ?? 0), (string) ($in['type'] ?? ''), (string) ($in['reason'] ?? ''));
            return [];
        case 'adjust':
            if (!isset($in['quantity']) || $in['quantity'] === '' || !is_numeric($in['quantity'])) {
                fail('Enter the pieces you counted.');
            }
            adjust_batch($me, $batchId, (int) $in['quantity'], (string) ($in['reason'] ?? ''));
            return [];
        case 'archive':
            $b = row_by('inventory_batches', 'batch_id', $batchId);
            if (!$b) {
                fail('That batch was not found.');
            }
            if ((int) $b['quantity_on_hand'] > 0) {
                fail('This batch still has ' . (int) $b['quantity_on_hand'] . ' pieces. Write them off or correct the count first.');
            }
            return ['name' => delete_row('inventory_batches', $batchId)];
        case 'ingredient_change':
            $kind = ['restock' => 'RESTOCK', 'waste' => 'WASTED', 'count' => 'ADJUSTED'][$in['kind'] ?? ''] ?? null;
            if (!$kind) {
                fail('Choose restock, write off or count.');
            }
            return change_ingredient($me, (int) ($in['ingredient_id'] ?? 0), $kind, $in['quantity'] ?? '', (string) ($in['reason'] ?? ''));
        case 'ingredient_save':
            if (!has_role('SUPERVISOR', $me)) {
                fail('Only a supervisor can add or edit ingredients. Staff can restock, count and write them off.');
            }
            return save_ingredient($me, $in);
        case 'available':
            return ['name' => set_product_available((int) ($in['product_id'] ?? 0), !empty($in['on']))];
    }
    fail('Unknown action.');
});
