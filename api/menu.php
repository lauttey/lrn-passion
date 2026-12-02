<?php
/** Admin menu: categories (add, rename, reorder, archive), products (add, edit, archive), add-on groups and their choices, availability and featuring. */
require __DIR__ . '/_api.php';

api_run(function (array $in) {
    api_require_role('ADMIN');
    switch ($in['action'] ?? '') {
        case 'save_category':
            return save_category($in);
        case 'move_category':
            $ids = array_map(fn ($c) => (int) $c['category_id'], categories());
            $i = array_search((int) ($in['category_id'] ?? 0), $ids, true);
            $j = $i === false ? false : $i + ((int) ($in['dir'] ?? 0) < 0 ? -1 : 1);
            if ($i === false || $j < 0 || $j >= count($ids)) {
                fail('That category can\'t move further.');
            }
            [$ids[$i], $ids[$j]] = [$ids[$j], $ids[$i]];
            reorder('categories', 'category_id', 'display_order', $ids, 'Menu', 'the menu categories');
            return [];
        case 'archive':
            $table = ($in['table'] ?? '') === 'categories' ? 'categories' : 'products';
            $name = set_archived($table, (int) ($in['id'] ?? 0), !empty($in['archive']));
            if ($table === 'products' && !empty($in['archive'])) {
                set_featured((int) $in['id'], false);   // an archived product can't stay featured
            }
            return ['name' => $name];
        case 'save_product':
            return save_product($in);
        case 'available':
            return ['name' => set_product_available((int) ($in['product_id'] ?? 0), !empty($in['on']))];
        case 'save_addon_group':
            $r = save_addon_group($in);
            return $r + ['groups' => addon_groups_admin()];
        case 'archive_addon_group':
            $name = archive_addon_group((int) ($in['addon_group_id'] ?? 0));
            return ['name' => $name, 'groups' => addon_groups_admin()];
        case 'featured':
            set_featured((int) ($in['product_id'] ?? 0), !empty($in['on']));
            return [];
    }
    fail('Unknown action.');
});
