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
$live = array_values(array_filter($cats, fn ($c) => !is_removed($c)));
$groups = addon_groups_admin();   // with their choices; edited from the product pop-up
$recipes = group_by(live_rows('product_ingredients'), 'product_id');   // made-to-order recipes, edited in the product pop-up
$ingredients = ingredients_live();
$sizeNames = array_column(rows('product_sizes'), 'size_name', 'size_id');
$products = [];
foreach ($all as $p) {
    $products[(int) $p['product_id']] = [
        'product_id' => (int) $p['product_id'], 'product_name' => $p['product_name'], 'sku' => $p['sku'], 'category_id' => (int) $p['category_id'],
        'description' => $p['description'], 'base_price' => (float) $p['base_price'], 'image_path' => $p['image_path'], 'image_url' => url(product_image($p)),
        'stock_mode' => $p['stock_mode'], 'frozen_shelf_days' => $p['frozen_shelf_days'], 'ready_shelf_hours' => $p['ready_shelf_hours'],
        'bake_minutes' => $p['bake_minutes'], 'low_stock_level' => $p['low_stock_level'], 'is_available' => (int) $p['is_available'],
        'sizes' => array_map(fn ($s) => ['size_name' => $s['size_name'], 'price_adjustment' => (float) $s['price_adjustment']], $p['sizes']),
        'addon_group_ids' => array_map(fn ($g) => (int) $g['addon_group_id'], $p['addon_groups']),
        'recipe' => array_values(array_map(fn ($l) => ['ingredient_id' => (int) $l['ingredient_id'], 'quantity' => (float) $l['quantity'],
            'size_name' => $l['size_id'] ? ($sizeNames[$l['size_id']] ?? '') : ''], array_filter($recipes[(int) $p['product_id']] ?? [], fn ($l) => isset($ingredients[(int) $l['ingredient_id']])))),
        'servings' => $p['availability']['servings'] ?? null, 'short' => $p['availability']['short'] ?? null,
    ];
}

function manage_tools(array $p): string
{
    $feat = !empty($p['featured']);
    return '<div class="pcard-tools">'
        . '<label class="switch" title="Switch off when it can\'t be sold today"><input type="checkbox" data-available="' . (int) $p['product_id'] . '"' . ((int) $p['is_available'] ? ' checked' : '') . '><span class="track"></span><span>On today</span></label>'
        . '<span class="grow"></span>'
        . '<button type="button" class="icon-btn' . ($feat ? ' star-on' : '') . '" data-feature="' . (int) $p['product_id'] . '" aria-pressed="' . ($feat ? 'true' : 'false') . '" title="' . ($feat ? 'Featured. Click to stop featuring' : 'Feature on the home page and the Order page') . '">' . icon('star') . '</button>'
        . '<button type="button" class="icon-btn" data-edit-product="' . (int) $p['product_id'] . '" title="Edit ' . e($p['product_name']) . '">' . icon('edit') . '</button>'
        . remove_buttons('products', (int) $p['product_id'], $p['product_name'], ['compact' => true,
            'note' => 'It leaves the menu, the POS and the featured list; past orders keep it. To take it off for today only, switch it off instead.'])
        . '</div>';
}

$active = 'admin.menu';
$page_title = 'Manage Menu';
$page_subtitle = count(array_filter($all, fn ($p) => !$p['is_archived'] && !$p['category_archived'])) . ' products in ' . count($live) . ' categories · ' . count(featured_products()) . ' featured';
$page_actions = '<button type="button" class="btn btn-primary" data-add-category>' . icon('plus') . '<span class="btn-label">Add category</span></button>';
$page_js = ['scripts/pages/menu-admin.js'];
$page_data = ['products' => $products, 'categories' => array_map(fn ($c) => ['id' => (int) $c['category_id'], 'name' => $c['category_name'], 'desc' => $c['description']], $live), 'groups' => $groups,
    'ingredients' => array_values(array_map(fn ($i) => ['id' => (int) $i['ingredient_id'], 'name' => $i['ingredient_name'], 'unit' => $i['unit']], $ingredients)),
    'inventoryUrl' => can_open('staff.inventory') ? page_url('staff.inventory') . '#tab-ingredients' : null];
$page_class = 'menu-manage';
$layout = chosen_layout('admin-menu', ['grid' => 1, 'list' => 1], 'grid');
require ROOT_PATH . '/components/app-start.php';
?>
<div class="manage-banner">
    <?= icon('eye') ?>
    <span>This is the menu customers see. Edit products with the tools on each card. Availability comes from <a href="<?= e(page_url('staff.inventory')) ?>" style="color:#fff">Inventory</a> batches.</span>
    <span class="avail-legend"><span><i style="background:var(--ok)"></i>Ready stock</span><span><i style="background:#8ec3d2"></i>Frozen only</span><span><i style="background:var(--bad)"></i>Unavailable</span></span>
</div>

<div class="toolbar menu-tools" style="margin-bottom:10px">
    <div class="search-box"><?= icon('search') ?><input class="input" type="search" placeholder="Product, category or SKU" data-menu-search aria-label="Search the menu"></div>
    <select class="select input-sm" data-menu-show aria-label="Show">
        <option value="">Every product</option><option value="on">On today</option><option value="off">Switched off today</option><option value="unavailable">Unavailable now</option><option value="featured">Featured</option>
    </select>
    <span class="small muted" data-menu-count></span>
    <span class="grow"></span>
    <a class="btn" href="<?= e(url('api/export.php?what=menu')) ?>" data-export="menu" title="Download the products shown for Excel or Google Sheets"><?= icon('download') ?>Export CSV</a>
</div>
<p class="panel muted" data-menu-none hidden style="padding:28px;text-align:center">Nothing matches. Clear the search or pick "Every product".</p>
<div class="spread" style="margin-bottom:8px"><span class="small muted">Show the menu as</span><?= layout_switcher('admin-menu', ['grid' => ['Cards', 'layers'], 'list' => ['List', 'menu']], $layout) ?></div>
<div data-layout-target="admin-menu" data-layout="<?= e($layout) ?>">
<nav class="catbar" aria-label="Categories">
    <?php foreach ($live as $c): ?><a class="chip" href="#cat<?= (int) $c['category_id'] ?>" data-catlink><?= e($c['category_name']) ?></a><?php endforeach; ?>
</nav>

<?php if (!$live): ?>
<div class="panel"><?= empty_state('No categories yet', 'Add a category first (for example Breads or Coffee), then add products to it. Archived categories are on the Archive page.',
    '<button type="button" class="btn btn-primary" data-add-category>' . icon('plus') . 'Add category</button>', 'menu-book') ?></div>
<?php endif; ?>
<?php foreach ($live as $i => $c):
    $list = array_values(array_filter($byCat[(int) $c['category_id']] ?? [], fn ($p) => !$p['is_archived'])); ?>
<section class="sec" id="cat<?= (int) $c['category_id'] ?>">
    <div class="sec-head manage-head">
        <div><h2><?= e($c['category_name']) ?></h2><p><?= e($c['description'] ?: count($list) . ' products') ?></p></div>
        <div class="cat-tools">
            <button type="button" class="icon-btn" data-move-cat="<?= (int) $c['category_id'] ?>" data-dir="-1" title="Move up"<?= $i === 0 ? ' disabled' : '' ?>><?= icon('chevron-up') ?></button>
            <button type="button" class="icon-btn" data-move-cat="<?= (int) $c['category_id'] ?>" data-dir="1" title="Move down"<?= $i === count($live) - 1 ? ' disabled' : '' ?>><?= icon('chevron-down') ?></button>
            <button type="button" class="icon-btn" data-edit-cat="<?= (int) $c['category_id'] ?>" title="Rename"><?= icon('edit') ?></button>
            <?= remove_buttons('categories', (int) $c['category_id'], 'the ' . $c['category_name'] . ' category', ['compact' => true,
                'note' => count($list) ? 'Its ' . count($list) . ' product' . (count($list) === 1 ? '' : 's') . ' leave the menu with it (deleting also deletes them).' : '']) ?>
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
</div>

<?php require ROOT_PATH . '/components/app-end.php'; ?>
