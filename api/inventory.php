<?php
/**
 * Inventory batches: log a batch, bake from frozen, write off wasted or expired pieces, correct a count,
 * archive an empty batch, and switch a product on or off for today.
 */
require __DIR__ . '/_api.php';

api_run(function (array $in) {
    $me = api_require_role('STAFF', 'ADMIN');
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
            return ['name' => set_archived('inventory_batches', $batchId, true)];
        case 'available':
            return ['name' => set_product_available((int) ($in['product_id'] ?? 0), !empty($in['on']))];
    }
    fail('Unknown action.');
});
