<?php
/**
 * Staff and supervisors: Inventory.
 *   Batches          pastries, breads and cooked food (rice meals) are kept in batches with expiry dates.
 *                    Ready stock → Available; only frozen → Takes longer; none / off today → Unavailable.
 *   Made to order    drinks: made when ordered. With a recipe (Manage Menu) they're limited by their ingredients;
 *                    without one they're not counted. Staff can still switch one off for the day.
 *   Ingredients      key ingredients of the drinks (beans, milk, cups, syrups): restock, count and write off
 *                    (staff); add, edit, archive and delete (supervisors). Every change is in the ingredient log.
 */
require dirname(__DIR__, 2) . '/includes/bootstrap.php';
$me = require_page('staff.inventory');

$inv = inventory_overview();
// what needs attention first: expired pieces, then expiring soon, then running low or sold out; then by name.
// Inside each product, batches with stock come first, soonest expiry first.
$rank = fn ($p) => (int) $p['stock']['expired'] > 0 ? 0 : ((int) $p['stock']['expiring'] > 0 ? 1 : ($p['low'] || $p['availability']['code'] === 'UNAVAILABLE' ? 2 : 3));
usort($inv, fn ($a, $b) => [$rank($a), $a['product_name']] <=> [$rank($b), $b['product_name']]);
foreach ($inv as &$__p) {
    usort($__p['batches'], fn ($a, $b) => [(int) $a['is_empty'], $a['expires_at']] <=> [(int) $b['is_empty'], $b['expires_at']]);
}
unset($__p);
$layout = chosen_layout('inventory', ['table' => 1, 'cards' => 1], 'table');
$made = array_values(array_filter(catalog(), fn ($p) => $p['stock_mode'] === 'MADE_TO_ORDER'));
$moves = recent_movements(200);
$ingredients = ingredients_overview();
$ingMoves = ingredient_movements_recent(200);
$canEditIngredients = has_role('SUPERVISOR', $me);   // staff restock, count and write off; supervisors also add and edit
$ingLow = count(array_filter($ingredients, fn ($i) => $i['state'] !== 'OK'));
const ING_MOVE_LABELS = ['RESTOCK' => 'Restocked', 'USED' => 'Used by an order', 'RETURNED' => 'Returned', 'WASTED' => 'Written off', 'ADJUSTED' => 'Count corrected'];
$availCounts = ['AVAILABLE' => 0, 'TAKES_LONGER' => 0, 'UNAVAILABLE' => 0];
$expiring = 0;
$expired = 0;
$low = 0;
$batchData = [];
foreach ($inv as $p) {
    $availCounts[$p['availability']['code']]++;
    $expiring += (int) $p['stock']['expiring'];
    $expired += (int) $p['stock']['expired'];
    $low += $p['low'] ? 1 : 0;
    foreach ($p['batches'] as $b) {
        $batchData[(int) $b['batch_id']] = ['id' => (int) $b['batch_id'], 'code' => $b['batch_code'], 'state' => $b['batch_state'], 'onHand' => (int) $b['quantity_on_hand'],
            'made' => (int) $b['quantity_made'], 'expired' => $b['is_expired'], 'expires' => fmt_datetime($b['expires_at']), 'product' => (int) $p['product_id']];
    }
}
$productData = [];
foreach ($inv as $p) {
    $productData[(int) $p['product_id']] = ['id' => (int) $p['product_id'], 'name' => $p['product_name'], 'cat' => $p['category_name'],
        'frozenDays' => $p['frozen_shelf_days'] !== null ? (int) $p['frozen_shelf_days'] : null, 'readyHours' => (int) ($p['ready_shelf_hours'] ?: 24),
        'bake' => (int) ($p['bake_minutes'] ?? 0), 'low' => $p['low_stock_level'] !== null ? (int) $p['low_stock_level'] : null];
}
const MOVE_LABELS = ['PRODUCED' => 'Logged', 'BAKED_OUT' => 'Out of the freezer', 'BAKED_IN' => 'Baked', 'SOLD' => 'Sold', 'RETURNED' => 'Returned',
    'WASTED' => 'Wasted', 'EXPIRED' => 'Expired', 'ADJUSTED' => 'Count corrected'];

/** Expiry in words, relative to now. */
function expiry_text(array $b): string
{
    $secs = strtotime($b['expires_at']) - time();
    if ($secs <= 0) {
        return 'Expired ' . rel_time($b['expires_at']);
    }
    if ($secs < 86400) {
        return 'Expires in ' . human_minutes((int) ceil($secs / 60));
    }
    return 'Good until ' . fmt_date($b['expires_at'], 'M j');
}

function stock_status(array $p): string
{
    $a = $p['availability'];
    if ($a['code'] === 'AVAILABLE') {
        return '<span class="badge tone-ok"><span class="dot"></span>Available</span>' . ($p['low'] ? '<small class="inv-note warn">Running low</small>' : '');
    }
    if ($a['code'] === 'TAKES_LONGER') {
        return '<span class="badge tone-info">' . icon('snow') . 'Takes longer</span><small class="inv-note">Frozen only · +' . (int) ($p['bake_minutes'] ?: 20) . ' min</small>';
    }
    return '<span class="badge tone-bad"><span class="dot"></span>Unavailable</span><small class="inv-note">' . e((int) $p['is_available'] ? 'No stock' : 'Switched off today') . '</small>';
}

$active = 'staff.inventory';
$page_title = 'Inventory';
$page_subtitle = 'Batches with expiry dates, and the ingredients drinks are made from · what customers see follows these numbers';
$page_actions = '<button type="button" class="btn btn-primary" data-add-batch="">' . icon('plus') . '<span class="btn-label">Log a batch</span></button>';
$page_js = ['scripts/pages/inventory.js', 'scripts/pages/ingredients.js'];
$page_data = ['batches' => $batchData, 'products' => $productData, 'canEditIngredients' => $canEditIngredients,
    'ingredients' => array_column(array_map(fn ($i) => ['id' => $i['id'], 'name' => $i['name'], 'unit' => $i['unit'], 'stock' => $i['stock'],
        'stockText' => $i['stock_text'], 'low' => $i['low']], $ingredients), null, 'id')];
require ROOT_PATH . '/components/app-start.php';
?>
<div class="stat-row">
    <div class="stat"><span class="stat-label"><?= icon('check') ?>Available</span><span class="stat-value"><?= $availCounts['AVAILABLE'] ?></span><span class="stat-note">of <?= count($inv) ?> batch products have ready stock<?= $low ? " · {$low} running low" : '' ?></span></div>
    <div class="stat"><span class="stat-label"><?= icon('snow') ?>Takes longer</span><span class="stat-value"><?= $availCounts['TAKES_LONGER'] ?></span><span class="stat-note">only frozen stock, baked to order</span></div>
    <div class="stat"><span class="stat-label"><?= icon('x') ?>Unavailable</span><span class="stat-value"><?= $availCounts['UNAVAILABLE'] ?></span><span class="stat-note">sold out or switched off today</span></div>
    <div class="stat<?= $expiring ? ' is-warn' : '' ?>"><span class="stat-label"><?= icon('clock') ?>Expiring in 6 hours</span><span class="stat-value"><?= $expiring ?></span><span class="stat-note">ready pieces to sell first</span></div>
    <div class="stat<?= $expired ? ' is-alert' : '' ?>"><span class="stat-label"><?= icon('alert') ?>Expired, not recorded</span><span class="stat-value"><?= $expired ?></span><span class="stat-note"><?= $expired ? 'pieces to write off' : 'nothing past its date' ?></span></div>
</div>

<div data-tab-scope>
    <div class="tabs" data-tabs role="tablist">
        <button type="button" data-tab="stock" role="tab">Batches</button>
        <button type="button" data-tab="made" role="tab">Made to order</button>
        <button type="button" data-tab="ingredients" role="tab">Ingredients<?= $ingLow ? ' <span class="tab-count is-warn">' . $ingLow . '</span>' : '' ?></button>
        <button type="button" data-tab="moves" role="tab">Stock movements</button>
    </div>

    <section data-panel="stock" class="tab-panel">
        <div class="toolbar">
            <div class="search-box"><?= icon('search') ?><input class="input" type="search" placeholder="Product or batch code" data-search="#inv" aria-label="Search stock"></div>
            <select class="select input-sm" data-filter="#inv" data-key="flags" aria-label="Show">
                <option value="">All products</option>
                <option value="AVAILABLE">Available</option>
                <option value="TAKES_LONGER">Takes longer (frozen only)</option>
                <option value="UNAVAILABLE">Unavailable</option>
                <option value="low">Running low</option>
                <option value="expiring">Expiring in 6 hours</option>
                <option value="expired">Has expired pieces</option>
            </select>
            <span class="grow"></span>
            <?= layout_switcher('inventory', ['table' => ['Table', 'table'], 'cards' => ['Cards', 'layers']], $layout) ?>
            <span class="avail-legend"><span><i style="background:var(--ok)"></i>Ready</span><span><i style="background:#8ec3d2"></i>Frozen</span></span>
        </div>
        <p class="small muted inv-order-note">Sorted by what needs attention first: expired, expiring soon, then low or sold out.</p>
        <div class="panel table-wrap" data-layout-target="inventory" data-layout="<?= e($layout) ?>">
            <table class="table inv-table" id="inv" data-empty="No products are kept in batches yet. Add one in Manage Menu and choose “Kept in batches”.">
                <thead><tr><th>Product</th><th class="num">Ready</th><th class="num">Frozen</th><th>Stock</th><th>Customers see</th><th>Next expiry</th><th><span class="visually-hidden">Actions</span></th></tr></thead>
                <tbody>
                <?php
                $maxStock = max(array_merge([1], array_map(fn ($p) => (int) $p['stock']['ready'] + (int) $p['stock']['frozen'], $inv)));
                foreach ($inv as $p):
                    $s = $p['stock'];
                    $flags = [$p['availability']['code']];
                    if ($p['low']) { $flags[] = 'low'; }
                    if ((int) $s['expiring'] > 0) { $flags[] = 'expiring'; }
                    if ((int) $s['expired'] > 0) { $flags[] = 'expired'; }
                    $codes = implode(' ', array_map(fn ($b) => $b['batch_code'], $p['batches']));
                    $pid = (int) $p['product_id'];
                    $live = array_filter($p['batches'], fn ($b) => !$b['is_empty']);
                    ?>
                <?php $needs = $p['low'] || $p['availability']['code'] === 'UNAVAILABLE' || (int) $s['expiring'] > 0 || (int) $s['expired'] > 0; ?>
                <tr class="inv-row<?= $needs ? ' needs-attention' : '' ?>" data-flags="<?= e(implode(' ', $flags)) ?>" data-pid="<?= $pid ?>">
                    <td><div class="inv-prod"><span class="cart-thumb"><img src="<?= e(url(product_image($p))) ?>" alt="" loading="lazy"></span>
                        <div><strong><?= e($p['product_name']) ?></strong><small><?= e($p['category_name']) ?> · <?= e($p['sku']) ?></small><span hidden><?= e($codes) ?></span></div></div></td>
                    <td class="num"><strong class="<?= (int) $s['ready'] ? '' : 'faint' ?>"><?= (int) $s['ready'] ?></strong></td>
                    <td class="num"><span class="<?= (int) $s['frozen'] ? '' : 'faint' ?>"><?= (int) $s['frozen'] ?></span></td>
                    <td><div class="stock-bar" title="<?= (int) $s['ready'] ?> ready, <?= (int) $s['frozen'] ?> frozen"><span class="r" style="width:<?= round((int) $s['ready'] / $maxStock * 100, 1) ?>%"></span><span class="f" style="width:<?= round((int) $s['frozen'] / $maxStock * 100, 1) ?>%"></span></div></td>
                    <td class="inv-status"><?= stock_status($p) ?></td>
                    <td class="small">
                        <?php if ($s['next_expiry']): ?><span class="<?= (int) $s['expiring'] ? 'warn-text' : '' ?>"><?= e(str_replace('Expires in', 'in', expiry_text(['expires_at' => $s['next_expiry']]))) ?></span><?php else: ?><span class="faint">—</span><?php endif; ?>
                        <?php if ((int) $s['expired']): ?><br><span class="bad-text"><?= (int) $s['expired'] ?> expired on hand</span><?php endif; ?>
                    </td>
                    <td class="row-actions">
                        <?php if ($p['low'] || $p['availability']['code'] !== 'AVAILABLE'): ?>
                        <button type="button" class="btn btn-sm btn-primary" data-add-batch="<?= $pid ?>" title="<?= e($p['product_name']) ?> is <?= $p['low'] ? 'running low' : 'not ready to sell' ?>: log a new batch"><?= icon('plus') ?>Log a batch</button>
                        <?php else: ?>
                        <button type="button" class="btn btn-sm" data-add-batch="<?= $pid ?>"><?= icon('plus') ?>Batch</button>
                        <?php endif; ?>
                        <button type="button" class="expander" data-expand aria-expanded="false" aria-label="Show the batches of <?= e($p['product_name']) ?>"><?= icon('chevron-down') ?></button>
                    </td>
                </tr>
                <tr class="detail-row inv-batches" hidden data-open="0">
                    <td colspan="7">
                        <div class="batch-head">
                            <strong><?= count($live) ?> batch<?= count($live) === 1 ? '' : 'es' ?> with stock</strong>
                            <?php if ($p['low_stock_level'] !== null): ?><span class="faint small">Low below <?= (int) $p['low_stock_level'] ?> ready</span><?php endif; ?>
                            <span class="grow"></span>
                            <label class="switch"><input type="checkbox" data-available="<?= $pid ?>"<?= (int) $p['is_available'] ? ' checked' : '' ?>><span class="track"></span><span>Selling today</span></label>
                        </div>
                        <?php if (!$p['batches']): ?>
                            <p class="muted small">No batches yet. Log one when this product is baked or goes into the freezer.</p>
                        <?php endif; ?>
                        <div class="batch-list">
                        <?php foreach ($p['batches'] as $b):
                            $cls = $b['is_expired'] ? ' is-expired' : ($b['is_expiring'] ? ' is-expiring' : ($b['is_empty'] ? ' is-empty' : '')); ?>
                            <div class="batch<?= $cls ?>">
                                <div><span class="batch-code"><?= e($b['batch_code']) ?></span><small class="faint"><?= $b['parent_batch_id'] ? 'Baked' : 'Made' ?> <?= e(fmt_datetime($b['made_at'])) ?><?= $b['created_by'] ? ' · ' . e(user_name((int) $b['created_by'])) : '' ?></small></div>
                                <span class="state-chip state-<?= e($b['batch_state']) ?>"><?= $b['batch_state'] === 'FROZEN' ? icon('snow') . 'Frozen' : icon('check') . 'Ready' ?></span>
                                <div class="tabular"><strong><?= (int) $b['quantity_on_hand'] ?></strong> <span class="faint">of <?= (int) $b['quantity_made'] ?> left</span></div>
                                <div class="<?= $b['is_expired'] ? 'bad-text' : ($b['is_expiring'] ? 'warn-text' : '') ?>"><?= e($b['is_empty'] ? 'Used up' : expiry_text($b)) ?></div>
                                <div class="batch-actions">
                                    <?php if ($b['batch_state'] === 'FROZEN' && !$b['is_expired'] && !$b['is_empty']): ?><button type="button" class="btn btn-sm" data-bake="<?= (int) $b['batch_id'] ?>"><?= icon('oven') ?>Bake</button><?php endif; ?>
                                    <?php if (!$b['is_empty']): ?><button type="button" class="btn btn-sm<?= $b['is_expired'] ? ' btn-danger' : '' ?>" data-write-off="<?= (int) $b['batch_id'] ?>"><?= icon('trash-off') ?><?= $b['is_expired'] ? 'Record expired' : 'Write off' ?></button><?php endif; ?>
                                    <button type="button" class="btn btn-sm btn-ghost" data-adjust="<?= (int) $b['batch_id'] ?>" title="Correct the count"><?= icon('sliders') ?>Count</button>
                                    <?php if ($b['is_empty']): ?><button type="button" class="btn btn-sm btn-ghost is-delete" data-archive-batch="<?= (int) $b['batch_id'] ?>" title="Delete this used-up batch from the list (kept in the database)"><?= icon('trash') ?>Delete</button><?php endif; ?>
                                </div>
                            </div>
                        <?php endforeach; ?>
                        </div>
                    </td>
                </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </section>

    <section data-panel="made" class="tab-panel" hidden>
        <p class="muted" style="margin:14px 0">Drinks are made when ordered. An item with a recipe sells out by itself when one of its ingredients runs out (see Ingredients); one without a recipe isn't counted. You can still switch any of them off for the day.</p>
        <div class="made-list">
            <?php if (!$made): ?><?= empty_state('No made-to-order items', 'Drinks and other items without batches show up here.', '', 'box') ?><?php endif; ?>
            <?php foreach ($made as $p): ?>
            <div class="made-item<?= (int) $p['is_available'] ? '' : ' is-off' ?>">
                <span class="cart-thumb"><img src="<?= e(url(product_image($p))) ?>" alt="" loading="lazy"></span>
                <div class="grow"><strong><?= e($p['product_name']) ?></strong><small><?= e($p['category_name']) ?> · <?= money_short($p['base_price']) ?><?= $p['sizes'] ? ' and up' : '' ?></small>
                    <?php $a = $p['availability']; if (isset($a['servings'])):
                        $sizeName = array_column($p['sizes'], 'size_name', 'size_id');
                        $per = count($a['by_size'] ?? []) > 1 ? ' (' . implode(' · ', array_map(fn ($sid, $n) => e($sizeName[$sid] ?? '') . ' ' . $n, array_keys($a['by_size']), $a['by_size'])) . ')' : ''; ?>
                        <small class="made-left<?= $a['servings'] <= 0 ? ' is-out' : ($a['servings'] <= 5 ? ' is-low' : '') ?>"><?= $a['servings'] <= 0
                            ? 'Sold out: out of ' . e(mb_strtolower($a['short']))
                            : 'Enough for ' . (int) $a['servings'] . $per . ' · runs out first: ' . e(mb_strtolower($a['short'])) ?></small>
                    <?php else: ?>
                        <small class="made-left is-none">No recipe, not counted<?= can_open('admin.menu') ? ' · <a href="' . e(page_url('admin.menu')) . '#p' . (int) $p['product_id'] . '">Add a recipe</a>' : '' ?></small>
                    <?php endif; ?></div>
                <label class="switch"><input type="checkbox" data-available="<?= (int) $p['product_id'] ?>"<?= (int) $p['is_available'] ? ' checked' : '' ?>><span class="track"></span><span data-avail-label><?= (int) $p['is_available'] ? 'Available' : 'Off today' ?></span></label>
            </div>
            <?php endforeach; ?>
        </div>
    </section>

    <section data-panel="ingredients" class="tab-panel" hidden>
        <p class="muted" style="margin:14px 0">Key ingredients of the drinks. Every order uses them up by the drink's recipe (Manage Menu), and a cancelled order gives them back. Restock when a delivery comes in, count at closing, and write off what's spilled or spoiled.</p>
        <div class="toolbar">
            <div class="search-box"><?= icon('search') ?><input class="input" type="search" placeholder="Ingredient or drink" data-search="#ing" aria-label="Search ingredients"></div>
            <select class="select input-sm" data-filter="#ing" data-key="state" aria-label="Show">
                <option value="">All ingredients</option><option value="LOW">Running low</option><option value="OUT">Out</option><option value="OK">Enough</option>
            </select>
            <span class="grow"></span>
            <?php if ($canEditIngredients): ?><button type="button" class="btn btn-primary" data-ing-new><?= icon('plus') ?>Add ingredient</button><?php endif; ?>
        </div>
        <div class="panel table-wrap">
            <table class="table" id="ing" data-empty="<?= $canEditIngredients ? 'No ingredients yet. Add the ones your drinks are made from, like espresso beans, fresh milk and cups.' : 'No ingredients yet. A supervisor adds them.' ?>">
                <thead><tr><th>Ingredient</th><th class="num">In stock</th><th class="num">Low below</th><th>Used by</th><th>Last change</th><th><span class="sr-only">Actions</span></th></tr></thead>
                <tbody>
                <?php foreach ($ingredients as $i): ?>
                <tr data-state="<?= $i['state'] ?>" id="ing<?= $i['id'] ?>">
                    <td><strong><?= e($i['name']) ?></strong><?= $i['state'] === 'OUT' ? ' <span class="badge tone-bad">Out</span>' : ($i['state'] === 'LOW' ? ' <span class="badge tone-warn">Low</span>' : '') ?></td>
                    <td class="num nowrap"><strong class="<?= $i['state'] === 'OK' ? '' : 'bad-text' ?>"><?= e($i['stock_text']) ?></strong></td>
                    <td class="num small muted nowrap"><?= e($i['low_text'] ?? '—') ?></td>
                    <td class="small"><?= $i['used_by'] ? e(implode(', ', $i['used_by'])) : '<span class="faint">Not in any recipe yet</span>' ?></td>
                    <td class="small muted nowrap"><?= $i['updated_at'] ? e(rel_time($i['updated_at'])) : '—' ?></td>
                    <td class="row-actions">
                        <button type="button" class="btn btn-sm" data-ing-act="restock" data-id="<?= $i['id'] ?>"><?= icon('plus') ?>Restock</button>
                        <button type="button" class="btn btn-sm btn-ghost" data-ing-act="count" data-id="<?= $i['id'] ?>">Count</button>
                        <button type="button" class="btn btn-sm btn-ghost" data-ing-act="waste" data-id="<?= $i['id'] ?>">Write off</button>
                        <?php if ($canEditIngredients): ?>
                        <button type="button" class="icon-btn" data-ing-edit="<?= $i['id'] ?>" title="Edit <?= e($i['name']) ?>" aria-label="Edit <?= e($i['name']) ?>"><?= icon('edit') ?></button>
                        <?= remove_buttons('ingredients', $i['id'], $i['name'], ['compact' => true, 'note' => $i['used_by'] ? 'The drinks that use it stop being limited by it (' . implode(', ', $i['used_by']) . ').' : '']) ?>
                        <?php endif; ?>
                    </td>
                </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>

        <h2 class="section-title" style="margin-top:24px">Ingredient log</h2>
        <div class="toolbar">
            <div class="search-box"><?= icon('search') ?><input class="input" type="search" placeholder="Ingredient, drink or order" data-search="#ingmv" aria-label="Search the ingredient log"></div>
            <select class="select input-sm" data-filter="#ingmv" data-key="type" aria-label="Change">
                <option value="">All changes</option>
                <?php foreach (ING_MOVE_LABELS as $k => $l): ?><option value="<?= $k ?>"><?= e($l) ?></option><?php endforeach; ?>
            </select>
        </div>
        <div class="panel table-wrap">
            <table class="table table-compact" id="ingmv" data-page-size="25" data-empty="No ingredient changes yet. Restocking, counting, writing off or an order using an ingredient shows up here.">
                <thead><tr><th>When</th><th>Ingredient</th><th>Change</th><th class="num">Amount</th><th class="num">Left after</th><th>Order</th><th>By</th><th>Note</th></tr></thead>
                <tbody>
                <?php foreach ($ingMoves as $m): $chg = (float) $m['quantity_change']; ?>
                <tr data-type="<?= e($m['movement_type']) ?>">
                    <td class="nowrap"><?= e(fmt_datetime($m['moved_at'])) ?></td>
                    <td><?= e($m['ingredient_name']) ?></td>
                    <td><span class="mv mv-<?= strtolower($m['movement_type']) ?>"><?= e(ING_MOVE_LABELS[$m['movement_type']] ?? $m['movement_type']) ?></span></td>
                    <td class="num"><strong class="<?= $chg < 0 ? 'bad-text' : 'ok-text' ?>"><?= ($chg > 0 ? '+' : '−') . e(ingredient_amount(abs($chg), $m['unit'])) ?></strong></td>
                    <td class="num small"><?= e(ingredient_amount((float) $m['stock_after'], $m['unit'])) ?></td>
                    <td class="small"><?= $m['order_id'] ? '<a href="' . e(order_open_url((int) $m['order_id'])) . '">' . e($m['order_number']) . '</a>' . ($m['product_name'] ? ' · ' . e($m['product_name']) : '') : '<span class="faint">—</span>' ?></td>
                    <td class="small"><?= e($m['by']) ?></td>
                    <td class="small muted"><?= e($m['remarks'] ?? '') ?></td>
                </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
            <div class="pager" data-pager="#ingmv"></div>
        </div>
    </section>

    <section data-panel="moves" class="tab-panel" hidden>
        <div class="toolbar">
            <div class="search-box"><?= icon('search') ?><input class="input" type="search" placeholder="Product, batch or order" data-search="#mv" aria-label="Search movements"></div>
            <select class="select input-sm" data-filter="#mv" data-key="type" aria-label="Movement">
                <option value="">All movements</option>
                <?php foreach (MOVE_LABELS as $k => $l): ?><option value="<?= $k ?>"><?= e($l) ?></option><?php endforeach; ?>
            </select>
        </div>
        <div class="panel table-wrap">
            <table class="table table-compact" id="mv" data-page-size="25" data-empty="No stock movements yet. Logging, baking, selling or writing off a batch shows up here.">
                <thead><tr><th>When</th><th>Product</th><th>Batch</th><th>Movement</th><th class="num">Pieces</th><th>Order</th><th>By</th><th>Note</th></tr></thead>
                <tbody>
                <?php foreach ($moves as $m): $chg = (int) $m['quantity_change']; ?>
                <tr data-type="<?= e($m['movement_type']) ?>">
                    <td class="nowrap"><?= e(fmt_datetime($m['moved_at'])) ?></td>
                    <td><?= e($m['product_name']) ?></td>
                    <td class="small"><?= e($m['batch_code']) ?></td>
                    <td><span class="mv mv-<?= strtolower($m['movement_type']) ?>"><?= e(MOVE_LABELS[$m['movement_type']] ?? $m['movement_type']) ?></span></td>
                    <td class="num"><strong class="<?= $chg < 0 ? 'bad-text' : 'ok-text' ?>"><?= $chg > 0 ? '+' . $chg : $chg ?></strong></td>
                    <td class="small"><?= $m['order_id'] ? '<a href="' . e(order_open_url((int) $m['order_id'])) . '">' . e($m['order_number']) . '</a>' : '<span class="faint">—</span>' ?></td>
                    <td class="small"><?= e($m['by']) ?></td>
                    <td class="small muted"><?= e($m['remarks'] ?? '') ?></td>
                </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
            <div class="pager" data-pager="#mv"></div>
        </div>
    </section>
</div>
<?php require ROOT_PATH . '/components/app-end.php'; ?>
