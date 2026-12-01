<?php
/**
 * Admin: Menu. The menu exactly as customers see it, with editing tools on every card:
 * add, rename, reorder and archive categories; add and edit products (photo, sizes, add-ons, stock settings);
 * switch a product off for today; feature it on the home page and the Order page.
 * Stock itself comes from Inventory batches, so availability chips here are read-only.
 */
require dirname(__DIR__, 2) . '/includes/bootstrap.php';
$me = require_page('admin.menu');

$cats = categories(true);
$all = catalog(true);
$byCat = [];
foreach ($all as $p) {
    $byCat[(int) $p['category_id']][] = $p;
}
$live = array_values(array_filter($cats, fn ($c) => empty($c['archived_at'])));
$archivedCats = array_values(array_filter($cats, fn ($c) => !empty($c['archived_at'])));
$archivedProducts = array_values(array_filter($all, fn ($p) => $p['is_archived'] && !$p['category_archived']));
$groups = [];
foreach (sort_by(live_rows('addon_groups'), 'sort_order') as $g) {
    $groups[] = ['id' => (int) $g['addon_group_id'], 'name' => $g['group_name'], 'required' => (int) $g['is_required'] === 1, 'type' => $g['selection_type'],
        'options' => array_map(fn ($a) => $a['addon_name'] . ((float) $a['price'] ? ' +' . money_short($a['price']) : ''), sort_by(rows_where('addons', 'addon_group_id', $g['addon_group_id']), 'sort_order'))];
}
$products = [];
foreach ($all as $p) {
    $products[(int) $p['product_id']] = [
        'product_id' => (int) $p['product_id'], 'product_name' => $p['product_name'], 'sku' => $p['sku'], 'category_id' => (int) $p['category_id'],
        'description' => $p['description'], 'base_price' => (float) $p['base_price'], 'image_path' => $p['image_path'], 'image_url' => url(product_image($p)),
        'stock_mode' => $p['stock_mode'], 'frozen_shelf_days' => $p['frozen_shelf_days'], 'ready_shelf_hours' => $p['ready_shelf_hours'],
        'bake_minutes' => $p['bake_minutes'], 'low_stock_level' => $p['low_stock_level'], 'is_available' => (int) $p['is_available'],
        'sizes' => array_map(fn ($s) => ['size_name' => $s['size_name'], 'price_adjustment' => (float) $s['price_adjustment']], $p['sizes']),
        'addon_group_ids' => array_map(fn ($g) => (int) $g['addon_group_id'], $p['addon_groups']),
    ];
}

function manage_tools(array $p): string
{
    $feat = !empty($p['featured']);
    return '<div class="pcard-tools">'
        . '<label class="switch" title="Switch off when it can\'t be sold today"><input type="checkbox" data-available="' . (int) $p['product_id'] . '"' . ((int) $p['is_available'] ? ' checked' : '') . '><span class="track"></span><span>On today</span></label>'
        . '<span class="grow"></span>'
        . '<button type="button" class="icon-btn' . ($feat ? ' star-on' : '') . '" data-feature="' . (int) $p['product_id'] . '" aria-pressed="' . ($feat ? 'true' : 'false') . '" title="' . ($feat ? 'Featured. Click to stop featuring' : 'Feature on the home page and the Order page') . '">' . icon('star') . '</button>'
        . '<button type="button" class="icon-btn" data-edit-product="' . (int) $p['product_id'] . '" title="Edit or archive ' . e($p['product_name']) . '">' . icon('edit') . '</button>'
        . '</div>';
}

$active = 'admin.menu';
$page_title = 'Menu';
$page_subtitle = count(array_filter($all, fn ($p) => !$p['is_archived'] && !$p['category_archived'])) . ' products in ' . count($live) . ' categories · ' . count(featured_products()) . ' featured';
$page_actions = '<button type="button" class="btn btn-primary" data-add-category>' . icon('plus') . '<span class="btn-label">Add category</span></button>';
$page_js = ['scripts/pages/menu-admin.js'];
$page_data = ['products' => $products, 'categories' => array_map(fn ($c) => ['id' => (int) $c['category_id'], 'name' => $c['category_name'], 'desc' => $c['description']], $live), 'groups' => $groups];
$page_class = 'menu-manage';
require ROOT_PATH . '/components/app-start.php';
?>
<div class="manage-banner">
    <?= icon('eye') ?>
    <span>This is the menu customers see. Edit products with the tools on each card. Availability comes from <a href="<?= e(page_url('staff.inventory')) ?>" style="color:#fff">Inventory</a> batches.</span>
    <span class="avail-legend"><span><i style="background:var(--ok)"></i>Ready stock</span><span><i style="background:#8ec3d2"></i>Frozen only</span><span><i style="background:var(--bad)"></i>Unavailable</span></span>
</div>

<nav class="catbar" aria-label="Categories">
    <?php foreach ($live as $c): ?><a class="chip" href="#cat<?= (int) $c['category_id'] ?>" data-catlink><?= e($c['category_name']) ?></a><?php endforeach; ?>
</nav>

<?php foreach ($live as $i => $c):
    $list = array_values(array_filter($byCat[(int) $c['category_id']] ?? [], fn ($p) => !$p['is_archived'])); ?>
<section class="sec" id="cat<?= (int) $c['category_id'] ?>">
    <div class="sec-head manage-head">
        <div><h2><?= e($c['category_name']) ?></h2><p><?= e($c['description'] ?: count($list) . ' products') ?></p></div>
        <div class="cat-tools">
            <button type="button" class="icon-btn" data-move-cat="<?= (int) $c['category_id'] ?>" data-dir="-1" title="Move up"<?= $i === 0 ? ' disabled' : '' ?>><?= icon('chevron-up') ?></button>
            <button type="button" class="icon-btn" data-move-cat="<?= (int) $c['category_id'] ?>" data-dir="1" title="Move down"<?= $i === count($live) - 1 ? ' disabled' : '' ?>><?= icon('chevron-down') ?></button>
            <button type="button" class="icon-btn" data-edit-cat="<?= (int) $c['category_id'] ?>" title="Rename"><?= icon('edit') ?></button>
            <button type="button" class="icon-btn" data-archive-cat="<?= (int) $c['category_id'] ?>" data-name="<?= e($c['category_name']) ?>" data-count="<?= count($list) ?>" title="Archive the category"><?= icon('archive') ?></button>
        </div>
    </div>
    <div class="pgrid">
        <?php foreach ($list as $p): ?>
            <?= product_card($p, 'manage', ['tools' => manage_tools($p)]) ?>
        <?php endforeach; ?>
        <button type="button" class="add-tile" data-add-product="<?= (int) $c['category_id'] ?>"><?= icon('plus') ?><span>Add a product to <?= e($c['category_name']) ?></span></button>
    </div>
</section>
<?php endforeach; ?>

<?php if ($archivedCats || $archivedProducts): ?>
<details class="panel archived-box section-gap">
    <summary class="panel-head"><h2><?= icon('archive') ?>Archived</h2><span class="muted small"><?= count($archivedCats) ?> categories · <?= count($archivedProducts) ?> products · nothing is deleted</span></summary>
    <div class="panel-body mini-list">
        <?php foreach ($archivedCats as $c): ?>
        <div class="mini-item is-archived"><span class="mini-thumb"><?= icon('layers') ?></span><div class="grow"><strong><?= e($c['category_name']) ?></strong><small>Category · <?= count($byCat[(int) $c['category_id']] ?? []) ?> products inside</small></div>
            <button type="button" class="btn btn-sm" data-restore="categories" data-id="<?= (int) $c['category_id'] ?>"><?= icon('restore') ?>Restore</button></div>
        <?php endforeach; ?>
        <?php foreach ($archivedProducts as $p): ?>
        <div class="mini-item is-archived"><span class="mini-thumb contain"><img src="<?= e(url(product_image($p))) ?>" alt=""></span><div class="grow"><strong><?= e($p['product_name']) ?></strong><small><?= e($p['category_name']) ?> · <?= money_short($p['base_price']) ?></small></div>
            <button type="button" class="btn btn-sm" data-restore="products" data-id="<?= (int) $p['product_id'] ?>"><?= icon('restore') ?>Restore</button></div>
        <?php endforeach; ?>
    </div>
</details>
<?php endif; ?>
<?php require ROOT_PATH . '/components/app-end.php'; ?>
