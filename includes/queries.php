<?php
/**
 * Reads. Pages and API endpoints call these functions by name; to switch to SQL Server, rewrite the bodies
 * with PDO queries through db() and keep the return shapes.
 */

// ───────────────────────────── lookups ─────────────────────────────

function statuses_by_id(): array
{
    static $c = null;
    return $c ??= index_by(rows('order_statuses'), 'status_id');
}

function status_id(string $code): int
{
    foreach (statuses_by_id() as $s) {
        if ($s['status_code'] === $code) {
            return (int) $s['status_id'];
        }
    }
    throw new RuntimeException('Unknown status ' . $code);
}

function status_code(int $id): string
{
    return statuses_by_id()[$id]['status_code'] ?? 'PLACED';
}

function users_by_id(): array
{
    static $c = null;
    return $c ??= index_by(rows('users'), 'user_id');
}

function user_name(?int $id): string
{
    if (!$id) {
        return '';
    }
    $u = users_by_id()[$id] ?? null;
    return $u ? full_name($u) : '';
}

function categories(bool $withArchived = false): array
{
    $rows = rows('categories');
    if (!$withArchived) {
        $rows = live($rows);
    }
    usort($rows, fn ($a, $b) => [(int) $a['display_order'], (int) $a['category_id']] <=> [(int) $b['display_order'], (int) $b['category_id']]);
    return $rows;
}

// ───────────────────────────── stock & availability ─────────────────────────────

/** Is a batch sellable right now: in use, pieces left, not expired. */
function batch_sellable(array $b, ?string $at = null): bool
{
    return !is_removed($b) && (int) $b['quantity_on_hand'] > 0 && $b['expires_at'] > ($at ?? now());
}

/**
 * Stock per product: ready and frozen pieces that can be sold, expired pieces still on hand,
 * and the next expiry of the ready stock.
 */
function stock_summary(): array
{
    static $c = null;
    if ($c !== null) {
        return $c;
    }
    $now = now();
    $soon = date('Y-m-d H:i:s', strtotime('+6 hours'));
    $out = [];
    foreach (rows('inventory_batches') as $b) {
        if (is_removed($b) || (int) $b['quantity_on_hand'] <= 0) {
            continue;
        }
        $pid = (int) $b['product_id'];
        $s = &$out[$pid];
        $s ??= ['ready' => 0, 'frozen' => 0, 'expired' => 0, 'expiring' => 0, 'next_expiry' => null, 'batches' => 0];
        $s['batches']++;
        if ($b['expires_at'] <= $now) {
            $s['expired'] += (int) $b['quantity_on_hand'];
            continue;
        }
        $key = $b['batch_state'] === 'READY' ? 'ready' : 'frozen';
        $s[$key] += (int) $b['quantity_on_hand'];
        if ($b['batch_state'] === 'READY') {
            if ($b['expires_at'] <= $soon) {
                $s['expiring'] += (int) $b['quantity_on_hand'];
            }
            if (!$s['next_expiry'] || $b['expires_at'] < $s['next_expiry']) {
                $s['next_expiry'] = $b['expires_at'];
            }
        }
        unset($s);
    }
    return $c = $out;
}

/** Ingredients in use (not archived or deleted), by id. Archived ones don't limit anything. */
function ingredients_live(): array
{
    static $c = null;
    return $c ??= index_by(sort_by(live_rows('ingredients'), 'sort_order'), 'ingredient_id');
}

/** Recipe lines of every product, by product id, leaving out ingredients that are archived or deleted. */
function recipes_by_product(): array
{
    static $c = null;
    if ($c === null) {
        $ings = ingredients_live();
        $c = group_by(array_filter(live_rows('product_ingredients'), fn ($l) => isset($ings[(int) $l['ingredient_id']])), 'product_id');
    }
    return $c;
}

/**
 * What one order line uses: [ingredient_id => amount] for $qty of a product in one size with its add-on choices.
 * Recipe lines for every size (size_id NULL) plus the lines for that size, plus each add-on that uses an ingredient.
 */
function recipe_need(int $productId, ?int $sizeId, array $addons, int $qty): array
{
    $ings = ingredients_live();
    $need = [];
    foreach (recipes_by_product()[$productId] ?? [] as $l) {
        if ($l['size_id'] === null || (int) $l['size_id'] === (int) $sizeId) {
            $need[(int) $l['ingredient_id']] = ($need[(int) $l['ingredient_id']] ?? 0) + (float) $l['quantity'] * $qty;
        }
    }
    foreach ($addons as $a) {
        $iid = (int) ($a['ingredient_id'] ?? 0);
        if ($iid && isset($ings[$iid]) && (float) ($a['ingredient_quantity'] ?? 0) > 0) {
            $need[$iid] = ($need[$iid] ?? 0) + (float) $a['ingredient_quantity'] * $qty;
        }
    }
    return array_map(fn ($v) => round($v, 2), $need);
}

/** How many servings $need (per serving) allows with the stock now, and which ingredient runs out first. */
function servings_from(array $need): array
{
    $ings = ingredients_live();
    $best = null;
    $short = null;
    foreach ($need as $iid => $amt) {
        if ($amt <= 0 || !isset($ings[$iid])) {
            continue;
        }
        $n = (int) floor((float) $ings[$iid]['stock_on_hand'] / $amt + 1e-9);
        if ($best === null || $n < $best) {
            [$best, $short] = [$n, $ings[$iid]['ingredient_name']];
        }
    }
    return ['servings' => $best, 'short' => $short];
}

/**
 * Servings left of a made-to-order product with a recipe (null = no recipe: not counted, as before). Add-on
 * choices aren't counted here (they're checked when ordering); each size is, and the product can be sold while any
 * size can still be made.
 *   ['servings' => most servings of any size, 'short' => ingredient that runs out first, 'by_size' => [size_id => n]]
 */
function made_to_order_limit(array $p): ?array
{
    $pid = (int) $p['product_id'];
    if (empty(recipes_by_product()[$pid])) {
        return null;
    }
    $sizes = $p['sizes'] ?? sort_by(array_values(array_filter(live_rows('product_sizes'), fn ($s) => (int) $s['product_id'] === $pid)), 'sort_order');
    $bySize = [];
    $best = null;
    foreach ($sizes ?: [null] as $sz) {
        $r = servings_from(recipe_need($pid, $sz ? (int) $sz['size_id'] : null, [], 1));
        if ($r['servings'] === null) {
            continue;   // nothing counted for this size
        }
        $bySize[$sz ? (int) $sz['size_id'] : 0] = $r['servings'];
        if ($best === null || $r['servings'] > $best['servings']) {
            $best = $r;
        }
    }
    return $best ? $best + ['by_size' => $bySize] : null;
}

/**
 * What customers see for a product.
 *   AVAILABLE     ready stock, or made to order and its ingredients allow at least one more (or it has no recipe)
 *   TAKES_LONGER  only frozen stock: baked to order, bake_minutes longer
 *   UNAVAILABLE   no stock, an ingredient ran out, or switched off for today
 */
function availability(array $p, ?array $stock = null): array
{
    $stock ??= stock_summary()[(int) $p['product_id']] ?? ['ready' => 0, 'frozen' => 0];
    $ready = (int) ($stock['ready'] ?? 0);
    $frozen = (int) ($stock['frozen'] ?? 0);
    if (!(int) $p['is_available']) {
        return ['code' => 'UNAVAILABLE', 'label' => 'Unavailable', 'note' => 'Off the menu today', 'ready' => $ready, 'frozen' => $frozen, 'max' => 0];
    }
    if ($p['stock_mode'] === 'MADE_TO_ORDER') {
        $lim = made_to_order_limit($p);
        if (!$lim) {   // no recipe: not counted
            return ['code' => 'AVAILABLE', 'label' => 'Available', 'note' => 'Made to order', 'ready' => null, 'frozen' => null, 'max' => 20];
        }
        $n = (int) $lim['servings'];
        if ($n <= 0) {
            return ['code' => 'UNAVAILABLE', 'label' => 'Unavailable', 'note' => 'Sold out for today', 'ready' => null, 'frozen' => null, 'max' => 0,
                'servings' => 0, 'short' => $lim['short'], 'by_size' => $lim['by_size']];
        }
        return ['code' => 'AVAILABLE', 'label' => 'Available', 'note' => $n <= 5 ? "Only {$n} left" : 'Made to order', 'ready' => null, 'frozen' => null,
            'max' => min(20, $n), 'servings' => $n, 'short' => $lim['short'], 'by_size' => $lim['by_size']];
    }
    if ($ready > 0) {
        return ['code' => 'AVAILABLE', 'label' => 'Available', 'note' => $ready <= 3 ? "Only {$ready} left" : null, 'ready' => $ready, 'frozen' => $frozen, 'max' => $ready + $frozen];
    }
    if ($frozen > 0) {
        $min = (int) ($p['bake_minutes'] ?? 20);
        return ['code' => 'TAKES_LONGER', 'label' => 'Takes longer', 'note' => "Baked to order, about {$min} min more", 'ready' => 0, 'frozen' => $frozen, 'max' => $frozen, 'minutes' => $min];
    }
    return ['code' => 'UNAVAILABLE', 'label' => 'Unavailable', 'note' => 'Sold out for today', 'ready' => 0, 'frozen' => 0, 'max' => 0];
}

/** Every product with its category, sizes, add-on groups and availability. */
function catalog(bool $withArchived = false): array
{
    static $cache = [];
    $key = $withArchived ? 'all' : 'live';
    if (isset($cache[$key])) {
        return $cache[$key];
    }
    $cats = index_by(categories(true), 'category_id');
    $sizes = group_by(live_rows('product_sizes'), 'product_id');
    $groups = index_by(live_rows('addon_groups'), 'addon_group_id');
    $addons = group_by(live_rows('addons'), 'addon_group_id');
    $pag = group_by(live_rows('product_addon_groups'), 'product_id');
    $featured = [];
    foreach (live_rows('featured_items') as $f) {
        $featured[(int) $f['product_id']] = $f;
    }
    $out = [];
    foreach (rows('products') as $p) {
        $cat = $cats[$p['category_id']] ?? null;
        $archived = is_removed($p) || !$cat || is_removed($cat);
        if ($archived && !$withArchived) {
            continue;
        }
        $pid = (int) $p['product_id'];
        $p['category_name'] = $cat['category_name'] ?? '';
        $p['is_archived'] = is_removed($p);
        $p['category_archived'] = is_removed($cat);
        $p['sizes'] = sort_by($sizes[$pid] ?? [], 'sort_order');
        $gs = [];
        foreach ($pag[$pid] ?? [] as $link) {
            $g = $groups[$link['addon_group_id']] ?? null;
            if ($g) {
                $g['options'] = sort_by(array_values(array_filter($addons[$g['addon_group_id']] ?? [], fn ($a) => (int) $a['is_available'])), 'sort_order');
                $gs[] = $g;
            }
        }
        usort($gs, fn ($a, $b) => (int) $a['sort_order'] <=> (int) $b['sort_order']);
        $p['addon_groups'] = $gs;
        $p['availability'] = availability($p);
        $p['featured'] = $featured[$pid] ?? null;
        $p['needs_options'] = (bool) $p['sizes'] || (bool) array_filter($gs, fn ($g) => (int) $g['is_required']);
        $out[$pid] = $p;
    }
    uasort($out, fn ($a, $b) => [(int) ($cats[$a['category_id']]['display_order'] ?? 99), (int) $a['display_order'], (int) $a['product_id']]
        <=> [(int) ($cats[$b['category_id']]['display_order'] ?? 99), (int) $b['display_order'], (int) $b['product_id']]);
    return $cache[$key] = $out;
}

/** Social media and shop platforms admins can link to from Café details (key => name shown). */
const SOCIAL_PLATFORMS = ['facebook' => 'Facebook', 'instagram' => 'Instagram', 'tiktok' => 'TikTok', 'youtube' => 'YouTube', 'x' => 'X (Twitter)',
    'threads' => 'Threads', 'messenger' => 'Messenger', 'viber' => 'Viber', 'whatsapp' => 'WhatsApp', 'telegram' => 'Telegram', 'linkedin' => 'LinkedIn',
    'shopee' => 'Shopee', 'lazada' => 'Lazada', 'grabfood' => 'GrabFood', 'foodpanda' => 'foodpanda', 'website' => 'Website', 'other' => 'Other'];

/**
 * The café's social links, in order: [['platform' => 'facebook', 'label' => 'Facebook', 'url' => 'https://…'], …].
 * All optional. Kept as JSON in the social_links setting; before that existed, the two old settings
 * social_facebook and social_instagram are read instead.
 */
function social_links(): array
{
    $raw = setting('social_links');
    if ($raw === null) {
        $out = [];
        foreach (['facebook' => 'social_facebook', 'instagram' => 'social_instagram'] as $p => $k) {
            if (trim((string) setting($k)) !== '') {
                $out[] = ['platform' => $p, 'label' => SOCIAL_PLATFORMS[$p], 'url' => trim((string) setting($k))];
            }
        }
        return $out;
    }
    $out = [];
    foreach ((array) json_decode((string) $raw, true) as $l) {
        if (!empty($l['url'])) {
            $p = isset(SOCIAL_PLATFORMS[$l['platform'] ?? '']) ? $l['platform'] : 'other';
            $out[] = ['platform' => $p, 'label' => $p === 'other' ? (string) ($l['label'] ?? 'Link') : SOCIAL_PLATFORMS[$p], 'url' => (string) $l['url']];
        }
    }
    return $out;
}

/** Add-on groups for the Menu admin: each with its choices (in order) and how many products use it. */
function addon_groups_admin(): array
{
    $liveProducts = array_flip(array_map(fn ($p) => (int) $p['product_id'], live_rows('products')));
    $uses = [];
    foreach (live_rows('product_addon_groups') as $l) {
        if (isset($liveProducts[(int) $l['product_id']])) {
            $uses[(int) $l['addon_group_id']] = ($uses[(int) $l['addon_group_id']] ?? 0) + 1;
        }
    }
    $addons = group_by(live_rows('addons'), 'addon_group_id');
    $out = [];
    foreach (sort_by(live_rows('addon_groups'), 'sort_order') as $g) {
        $gid = (int) $g['addon_group_id'];
        $opts = sort_by($addons[$gid] ?? [], 'sort_order');
        $out[] = [
            'id' => $gid, 'name' => $g['group_name'], 'type' => $g['selection_type'], 'required' => (int) $g['is_required'] === 1,
            'max' => $g['max_selections'] !== null ? (int) $g['max_selections'] : null, 'uses' => $uses[$gid] ?? 0,
            'choices' => array_map(fn ($a) => ['id' => (int) $a['addon_id'], 'name' => $a['addon_name'], 'price' => (float) $a['price'], 'available' => (int) $a['is_available'] === 1,
                'ingredient_id' => (int) ($a['ingredient_id'] ?? 0) ?: null, 'ingredient_quantity' => isset($a['ingredient_quantity']) ? (float) $a['ingredient_quantity'] : null], $opts),
            'options' => array_map(fn ($a) => $a['addon_name'] . ((float) $a['price'] ? ' +' . money_short($a['price']) : ''), $opts),
        ];
    }
    return $out;
}

/** Featured products in order (products that are archived drop out). */
function featured_products(): array
{
    $cat = catalog();
    $out = [];
    foreach (sort_by(live_rows('featured_items'), 'display_order') as $f) {
        $p = $cat[(int) $f['product_id']] ?? null;
        if ($p) {
            $p['feature'] = $f;
            $out[] = $p;
        }
    }
    return $out;
}

/** The image to show for a product (featured photo first when asked). */
function product_image(array $p, bool $featuredPhoto = false): string
{
    if ($featuredPhoto && !empty($p['feature']['custom_image_path'])) {
        return $p['feature']['custom_image_path'];
    }
    return $p['image_path'] ?: 'assets/images/products/bread.svg';
}

/** Compact menu data for the cart and wizard scripts. */
function menu_for_js(): array
{
    $out = [];
    foreach (catalog() as $p) {
        $out[] = [
            'id' => (int) $p['product_id'],
            'name' => $p['product_name'],
            'cat' => $p['category_name'],
            'price' => (float) $p['base_price'],
            'image' => url(product_image($p)),
            'desc' => $p['description'],
            'avail' => $p['availability']['code'],
            'note' => $p['availability']['note'],
            'max' => $p['availability']['max'],
            'bake' => (int) ($p['bake_minutes'] ?? 0),
            'sizes' => array_map(fn ($s) => ['id' => (int) $s['size_id'], 'name' => $s['size_name'], 'add' => (float) $s['price_adjustment'], 'default' => (int) $s['is_default'] === 1], $p['sizes']),
            'groups' => array_map(fn ($g) => [
                'id' => (int) $g['addon_group_id'], 'name' => $g['group_name'], 'type' => $g['selection_type'],
                'required' => (int) $g['is_required'] === 1, 'max' => $g['max_selections'] ? (int) $g['max_selections'] : null,
                'options' => array_map(fn ($a) => ['id' => (int) $a['addon_id'], 'name' => $a['addon_name'], 'price' => (float) $a['price']], $g['options']),
            ], $p['addon_groups']),
        ];
    }
    return $out;
}

/**
 * The items of one of the customer's past orders, ready to go back in the cart ("Order again"):
 * product, size, add-ons, quantity and note. The Order page checks them against today's menu.
 */
function reorder_lines(int $userId, int $orderId): ?array
{
    $o = row_by('orders', 'order_id', $orderId);
    if (!$o || (int) $o['customer_id'] !== $userId) {
        return null;
    }
    $addons = group_by(rows('order_item_addons'), 'order_item_id');
    $lines = [];
    foreach (sort_by(rows_where('order_items', 'order_id', $orderId), 'order_item_id') as $it) {
        $lines[] = [
            'id' => (int) $it['product_id'], 'name' => $it['product_name'], 'qty' => (int) $it['quantity'],
            'size' => $it['size_id'] ? (int) $it['size_id'] : null, 'size_name' => $it['size_name'],
            'addons' => array_map(fn ($a) => (int) $a['addon_id'], $addons[$it['order_item_id']] ?? []),
            'note' => (string) ($it['special_instructions'] ?? ''),
        ];
    }
    return ['number' => $o['order_number'], 'lines' => $lines];
}

// ───────────────────────────── La Rose Noire compound map ─────────────────────────────

/** A building's outline as [[x, y], ...] in % of the map (its box when no outline is saved). */
function map_points(array $b): array
{
    $pts = [];
    foreach (preg_split('/\s+/', trim((string) ($b['map_points'] ?? ''))) as $pair) {
        if (preg_match('/^(-?[\d.]+),(-?[\d.]+)$/', $pair, $m)) {
            $pts[] = [(float) $m[1], (float) $m[2]];
        }
    }
    if (count($pts) >= 3) {
        return $pts;
    }
    [$x, $y, $w, $h] = [(float) $b['map_x'], (float) $b['map_y'], (float) $b['map_w'], (float) $b['map_h']];
    return [[$x, $y], [$x + $w, $y], [$x + $w, $y + $h], [$x, $y + $h]];
}

function lrn_map(): array
{
    $rooms = group_by(sort_by(live_rows('lrn_rooms'), 'sort_order'), 'building_id');
    $out = [];
    foreach (sort_by(live_rows('lrn_buildings'), 'sort_order') as $b) {
        $out[] = [
            'id' => (int) $b['building_id'], 'code' => $b['building_code'], 'name' => $b['building_name'], 'desc' => $b['description'],
            'x' => (float) $b['map_x'], 'y' => (float) $b['map_y'], 'w' => (float) $b['map_w'], 'h' => (float) $b['map_h'],
            'points' => map_points($b),
            'rooms' => array_map(fn ($r) => ['id' => (int) $r['room_id'], 'code' => $r['room_code'], 'name' => $r['room_name'],
                'floor' => $r['floor_label'], 'x' => (float) $r['pin_x'], 'y' => (float) $r['pin_y']], $rooms[$b['building_id']] ?? []),
        ];
    }
    return $out;
}

function room_full(?int $roomId): ?array
{
    if (!$roomId) {
        return null;
    }
    $r = row_by('lrn_rooms', 'room_id', $roomId);
    if (!$r) {
        return null;
    }
    $r['building'] = row_by('lrn_buildings', 'building_id', $r['building_id']);
    return $r;
}

/** Cities and municipalities of Pampanga with an approximate center (delivery is limited to Pampanga). */
function pampanga_places(): array
{
    return [
        'Angeles City' => [15.1450, 120.5887], 'City of San Fernando' => [15.0286, 120.6898], 'Mabalacat City' => [15.2234, 120.5717],
        'Apalit' => [14.9497, 120.7585], 'Arayat' => [15.1500, 120.7697], 'Bacolor' => [14.9978, 120.6528], 'Candaba' => [15.0939, 120.8278],
        'Floridablanca' => [14.9744, 120.5283], 'Guagua' => [14.9653, 120.6328], 'Lubao' => [14.9389, 120.6011], 'Macabebe' => [14.9083, 120.7153],
        'Magalang' => [15.2147, 120.6608], 'Masantol' => [14.8964, 120.7094], 'Mexico' => [15.0647, 120.7197], 'Minalin' => [14.9675, 120.6831],
        'Porac' => [15.0719, 120.5419], 'San Luis' => [15.0400, 120.7914], 'San Simon' => [14.9981, 120.7800], 'Santa Ana' => [15.0950, 120.7669],
        'Santa Rita' => [14.9953, 120.6150], 'Santo Tomas' => [14.9867, 120.7058], 'Sasmuan' => [14.9394, 120.6194],
    ];
}

/** Rough box around Pampanga, used to reject pins far outside the province when there is no Google key. */
function in_pampanga_box(float $lat, float $lng): bool
{
    return $lat >= 14.78 && $lat <= 15.33 && $lng >= 120.40 && $lng <= 120.95;
}

// ───────────────────────────── orders ─────────────────────────────

/** Label of the third step, which depends on how the customer gets the order. */
function ready_label(string $type): string
{
    return ['DELIVERY' => 'Out for delivery', 'PICKUP' => 'Ready for pickup', 'DINE_IN' => 'Ready to serve'][$type] ?? 'Ready';
}

/** Status name as the customer reads it for this order. */
function status_label(array $order): string
{
    $code = status_code((int) $order['status_id']);
    return $code === 'READY' ? ready_label($order['order_type']) : (statuses_by_id()[$order['status_id']]['status_name'] ?? $code);
}

function status_tone(string $code): string
{
    return ['AWAITING_PAYMENT' => 'muted', 'PLACED' => 'warn', 'PREPARING' => 'info', 'READY' => 'teal', 'COMPLETED' => 'ok',
        'RATED' => 'rose', 'CANCELLED' => 'bad'][$code] ?? 'muted';
}

/**
 * The customer's progress steps: Order placed → Preparing → Out for delivery / Ready → Complete → Rated (optional).
 * Each step: key, label, state (done|current|todo|optional|skipped), time.
 */
function order_journey(array $order, ?array $history = null): array
{
    $code = status_code((int) $order['status_id']);
    $history ??= rows_where('order_status_history', 'order_id', $order['order_id']);
    $when = [];
    foreach (sort_by($history, 'changed_at') as $h) {
        $when[status_code((int) $h['status_id'])] = $h['changed_at'];
    }
    $steps = [
        ['key' => 'PLACED', 'label' => 'Order placed', 'icon' => 'receipt'],
        ['key' => 'PREPARING', 'label' => 'Preparing', 'icon' => 'flame'],
        ['key' => 'READY', 'label' => ready_label($order['order_type']), 'icon' => type_icon($order['order_type']), 'who' => $order['runner_name'] ?? null],
        ['key' => 'COMPLETED', 'label' => 'Complete', 'icon' => 'check'],
        ['key' => 'RATED', 'label' => 'Rated', 'icon' => 'star'],
    ];
    $order_idx = ['AWAITING_PAYMENT' => -1, 'PLACED' => 0, 'PREPARING' => 1, 'READY' => 2, 'COMPLETED' => 3, 'RATED' => 4];
    $cur = $order_idx[$code] ?? -1;
    if ($code === 'CANCELLED') {
        $last = -1;
        foreach (['PLACED', 'PREPARING', 'READY'] as $i => $c) {
            if (isset($when[$c])) {
                $last = $i;
            }
        }
        $cur = $last;
    }
    foreach ($steps as $i => &$s) {
        $s['time'] = $when[$s['key']] ?? null;
        if ($code === 'CANCELLED') {
            $s['state'] = $i <= $cur ? 'done' : 'skipped';
        } elseif ($i < $cur || ($i === $cur && in_array($code, ['COMPLETED', 'RATED'], true))) {
            $s['state'] = 'done';
        } elseif ($i === $cur) {
            $s['state'] = 'current';
        } elseif ($s['key'] === 'RATED') {
            $s['state'] = 'optional';
        } else {
            $s['state'] = 'todo';
        }
    }
    unset($s);
    return $steps;
}

/** One order with everything the detail views need. */
function order_full(int $orderId): ?array
{
    $o = row_by('orders', 'order_id', $orderId);
    if (!$o) {
        return null;
    }
    $o['status_code'] = status_code((int) $o['status_id']);
    $o['status_label'] = status_label($o);
    $addons = group_by(rows('order_item_addons'), 'order_item_id');
    $items = sort_by(rows_where('order_items', 'order_id', $orderId), 'order_item_id');
    foreach ($items as &$it) {
        $it['addons'] = $addons[$it['order_item_id']] ?? [];
    }
    unset($it);
    $o['items'] = $items;
    $o['delivery'] = row_by('order_deliveries', 'order_id', $orderId);
    if ($o['delivery'] && $o['delivery']['room_id']) {
        $o['delivery']['room'] = room_full((int) $o['delivery']['room_id']);
    }
    $o['payments'] = sort_by(rows_where('payments', 'order_id', $orderId), 'payment_id');
    $o['payment'] = end($o['payments']) ?: null;
    $o['history'] = sort_by(rows_where('order_status_history', 'order_id', $orderId), 'changed_at');
    $o['rating'] = row_by('order_ratings', 'order_id', $orderId);
    $o['customer'] = $o['customer_id'] ? (users_by_id()[$o['customer_id']] ?? null) : null;
    $o['runner_name'] = $o['delivery'] && $o['delivery']['runner_id'] ? user_name((int) $o['delivery']['runner_id']) : null;
    $o['journey'] = order_journey($o, $o['history']);
    $o['frozen_pieces'] = array_sum(array_map(fn ($i) => (int) $i['from_frozen_qty'], $items));
    return $o;
}

/** A short line like "2× Butter croissant, Café latte +1 more". */
function items_summary(array $items, int $show = 2): string
{
    $parts = [];
    foreach (array_slice($items, 0, $show) as $it) {
        $parts[] = ((int) $it['quantity'] > 1 ? $it['quantity'] . '× ' : '') . $it['product_name'];
    }
    $more = count($items) - $show;
    return implode(', ', $parts) . ($more > 0 ? " +{$more} more" : '');
}

/** Unread chat messages for a reader: messages from the other side after their last read mark. */
function unread_map(int $userId, string $mySide): array
{
    $reads = [];
    foreach (rows('order_message_reads') as $r) {
        if ((int) $r['user_id'] === $userId) {
            $reads[(int) $r['order_id']] = (int) ($r['last_read_message_id'] ?? 0);
        }
    }
    $out = [];
    foreach (rows('order_messages') as $m) {
        if ($m['sender_side'] === $mySide || (int) $m['sender_id'] === $userId) {
            continue;
        }
        $oid = (int) $m['order_id'];
        if ((int) $m['message_id'] > ($reads[$oid] ?? 0)) {
            $out[$oid] = ($out[$oid] ?? 0) + 1;
        }
    }
    return $out;
}

function order_messages(int $orderId, int $afterId = 0): array
{
    $out = [];
    foreach (rows_where('order_messages', 'order_id', $orderId) as $m) {
        if ((int) $m['message_id'] <= $afterId) {
            continue;
        }
        $out[] = [
            'id' => (int) $m['message_id'], 'side' => $m['sender_side'], 'sender_id' => (int) $m['sender_id'],
            'name' => user_name((int) $m['sender_id']), 'body' => $m['body'], 'at' => $m['sent_at'],
            'time' => fmt_datetime($m['sent_at']),
        ];
    }
    usort($out, fn ($a, $b) => $a['id'] <=> $b['id']);
    return $out;
}

/** The customer's orders, newest first, split into ongoing and past. */
function customer_orders(int $userId): array
{
    $mine = array_values(array_filter(rows('orders'), fn ($o) => (int) $o['customer_id'] === $userId));
    usort($mine, fn ($a, $b) => strcmp($b['created_at'], $a['created_at']));
    $items = group_by(rows('order_items'), 'order_id');
    $hist = group_by(rows('order_status_history'), 'order_id');
    $ratings = index_by(rows('order_ratings'), 'order_id');
    $deliv = index_by(rows('order_deliveries'), 'order_id');
    $unread = unread_map($userId, 'CUSTOMER');
    $ongoing = [];
    $past = [];
    foreach ($mine as $o) {
        $o['status_code'] = status_code((int) $o['status_id']);
        $o['status_label'] = status_label($o);
        $o['items'] = sort_by($items[$o['order_id']] ?? [], 'order_item_id');
        $d = $deliv[$o['order_id']] ?? null;
        $o['runner_name'] = $d && $d['runner_id'] ? user_name((int) $d['runner_id']) : null;
        $o['journey'] = order_journey($o, $hist[$o['order_id']] ?? []);
        $o['rating'] = $ratings[$o['order_id']] ?? null;
        $o['unread'] = $unread[(int) $o['order_id']] ?? 0;
        if (in_array($o['status_code'], ['AWAITING_PAYMENT', 'PLACED', 'PREPARING', 'READY'], true)) {
            $ongoing[] = $o;
        } else {
            $past[] = $o;
        }
    }
    return ['ongoing' => $ongoing, 'past' => $past];
}

/** Orders for the staff board: active ones plus today's finished ones. */
function staff_queue(int $staffId): array
{
    $today = today();
    $items = group_by(rows('order_items'), 'order_id');
    $addons = group_by(rows('order_item_addons'), 'order_item_id');
    $deliv = index_by(rows('order_deliveries'), 'order_id');
    $pays = group_by(rows('payments'), 'order_id');
    $unread = unread_map($staffId, 'STAFF');
    $lastMsg = [];
    foreach (rows('order_messages') as $m) {
        $lastMsg[(int) $m['order_id']] = max($lastMsg[(int) $m['order_id']] ?? 0, (int) $m['message_id']);
    }
    $cols = ['PLACED' => [], 'PREPARING' => [], 'READY' => [], 'DONE' => []];
    foreach (rows('orders') as $o) {
        $code = status_code((int) $o['status_id']);
        if ($code === 'AWAITING_PAYMENT') {
            continue;
        }
        $active = in_array($code, ['PLACED', 'PREPARING', 'READY'], true);
        $finishedToday = !$active && substr($o['updated_at'] ?? $o['placed_at'] ?? '', 0, 10) === $today;
        if (!$active && !$finishedToday) {
            continue;
        }
        $o['status_code'] = $code;
        $o['status_label'] = status_label($o);
        $o['items'] = sort_by($items[$o['order_id']] ?? [], 'order_item_id');
        foreach ($o['items'] as &$it) {
            $it['addons'] = $addons[$it['order_item_id']] ?? [];
        }
        unset($it);
        $o['frozen_pieces'] = array_sum(array_map(fn ($i) => (int) $i['from_frozen_qty'], $o['items']));
        $o['delivery'] = $deliv[$o['order_id']] ?? null;
        if ($o['delivery'] && $o['delivery']['room_id']) {
            $o['delivery']['room'] = room_full((int) $o['delivery']['room_id']);
        }
        $p = $pays[$o['order_id']] ?? [];
        $o['payment'] = end($p) ?: null;
        $o['unread'] = $unread[(int) $o['order_id']] ?? 0;
        $o['has_chat'] = isset($lastMsg[(int) $o['order_id']]);
        $cols[$active ? $code : 'DONE'][] = $o;
    }
    foreach (['PLACED', 'PREPARING', 'READY'] as $k) {
        usort($cols[$k], fn ($a, $b) => strcmp($a['placed_at'], $b['placed_at']));
    }
    usort($cols['DONE'], fn ($a, $b) => strcmp($b['updated_at'] ?? '', $a['updated_at'] ?? ''));
    return $cols;
}

/**
 * Order history: finished orders (complete, rated, cancelled) from every channel, online and POS, newest first.
 * $f: from, to (Y-m-d, by the day the order was placed), source ('' | ONLINE | POS), status ('' | DONE | CANCELLED),
 * type ('' | DELIVERY | PICKUP | DINE_IN), q (order number, name, phone).
 * Returns the matching orders and totals for them.
 */
function order_history(array $f): array
{
    $pays = group_by(rows('payments'), 'order_id');
    $items = group_by(rows('order_items'), 'order_id');
    $q = mb_strtolower(trim((string) ($f['q'] ?? '')));
    $out = [];
    $sales = 0.0;
    $cancelled = 0;
    foreach (rows('orders') as $o) {
        $code = status_code((int) $o['status_id']);
        if (!in_array($code, ['COMPLETED', 'RATED', 'CANCELLED'], true)) {
            continue;
        }
        $day = substr($o['placed_at'] ?? $o['created_at'], 0, 10);
        if (($f['from'] && $day < $f['from']) || ($f['to'] && $day > $f['to'])) {
            continue;
        }
        $pos = $o['order_channel'] !== 'ONLINE';
        if (($f['source'] === 'ONLINE' && $pos) || ($f['source'] === 'POS' && !$pos)) {
            continue;
        }
        if (($f['status'] === 'DONE' && $code === 'CANCELLED') || ($f['status'] === 'CANCELLED' && $code !== 'CANCELLED')) {
            continue;
        }
        if ($f['type'] && $o['order_type'] !== $f['type']) {
            continue;
        }
        if ($q !== '' && !str_contains(mb_strtolower($o['order_number'] . ' ' . $o['customer_first_name'] . ' ' . $o['customer_last_name'] . ' ' . $o['contact_number']), $q)) {
            continue;
        }
        $o['status_code'] = $code;
        $o['status_label'] = status_label($o);
        $o['items'] = sort_by($items[$o['order_id']] ?? [], 'order_item_id');
        $p = $pays[$o['order_id']] ?? [];
        $o['payment'] = end($p) ?: null;
        $o['day'] = $day;
        $out[] = $o;
        if ($code === 'CANCELLED') {
            $cancelled++;
        } else {
            $sales += (float) $o['total_amount'];
        }
    }
    usort($out, fn ($a, $b) => strcmp($b['placed_at'] ?? $b['created_at'], $a['placed_at'] ?? $a['created_at']));
    return ['orders' => $out, 'sales' => $sales, 'cancelled' => $cancelled];
}

/**
 * Staff who can take a delivery, for the "Who's taking it?" question on the board: those on the Runner station
 * today first, then the others on duty today, then everyone else with the Staff role.
 */
function delivery_runners(): array
{
    $today = today();
    $runnerStations = [];
    foreach (live_rows('stations') as $s) {
        if (stripos($s['station_name'] . ' ' . $s['short_name'], 'runner') !== false) {
            $runnerStations[(int) $s['station_id']] = true;
        }
    }
    $links = group_by(live_rows('duty_assignment_stations'), 'assignment_id');
    $rank = [];
    foreach (live_rows('duty_assignments') as $a) {
        if ($a['duty_date'] !== $today || $a['duty_type'] !== 'WORK') {
            continue;
        }
        $isRunner = false;
        foreach ($links[$a['assignment_id']] ?? [] as $l) {
            $isRunner = $isRunner || isset($runnerStations[(int) $l['station_id']]);
        }
        $rank[(int) $a['staff_id']] = $isRunner ? 0 : 1;
    }
    $out = [];
    foreach (staff_members() as $s) {
        $r = $rank[(int) $s['user_id']] ?? 2;
        $out[] = ['id' => (int) $s['user_id'], 'name' => $s['name'], 'note' => [0 => 'Runner today', 1 => 'On duty today', 2 => ''][$r], 'rank' => $r];
    }
    usort($out, fn ($a, $b) => [$a['rank'], $a['name']] <=> [$b['rank'], $b['name']]);
    return $out;
}

/** A fingerprint of everything on the staff board, so the page can refresh only when something changed. */
function queue_version(): string
{
    $h = 0;
    foreach (rows('order_status_history') as $r) {
        $h = max($h, (int) $r['history_id']);
    }
    $m = 0;
    foreach (rows('order_messages') as $r) {
        $m = max($m, (int) $r['message_id']);
    }
    return $h . '-' . $m . '-' . count(rows('orders'));
}

/** Orders still waiting for a PayMongo payment (online checkouts and POS QR codes), oldest first. */
function awaiting_orders(): array
{
    $pays = group_by(rows('payments'), 'order_id');
    $out = [];
    foreach (rows('orders') as $o) {
        if (status_code((int) $o['status_id']) !== 'AWAITING_PAYMENT') {
            continue;
        }
        $p = $pays[$o['order_id']] ?? [];
        $o['payment'] = end($p) ?: null;
        $o['status_code'] = 'AWAITING_PAYMENT';
        $out[] = $o;
    }
    usort($out, fn ($a, $b) => strcmp($a['created_at'], $b['created_at']));
    return $out;
}

// ───────────────────────────── inventory ─────────────────────────────

/** Products stocked in batches, each with its batches, totals and availability. */
function inventory_overview(): array
{
    $now = now();
    $soon = date('Y-m-d H:i:s', strtotime('+6 hours'));
    $byProduct = [];
    foreach (rows('inventory_batches') as $b) {
        if (is_removed($b)) {
            continue;
        }
        if ((int) $b['quantity_on_hand'] <= 0 && $b['created_at'] < date('Y-m-d H:i:s', strtotime('-2 days'))) {
            continue;   // old empty batches stay in the history only
        }
        $b['is_expired'] = $b['expires_at'] <= $now && (int) $b['quantity_on_hand'] > 0;
        $b['is_expiring'] = !$b['is_expired'] && $b['batch_state'] === 'READY' && $b['expires_at'] <= $soon && (int) $b['quantity_on_hand'] > 0;
        $b['is_empty'] = (int) $b['quantity_on_hand'] <= 0;
        $byProduct[(int) $b['product_id']][] = $b;
    }
    $out = [];
    foreach (catalog() as $p) {
        if ($p['stock_mode'] !== 'BATCHES') {
            continue;
        }
        $bs = $byProduct[(int) $p['product_id']] ?? [];
        usort($bs, fn ($a, $b) => [$a['is_empty'], $a['batch_state'] === 'FROZEN', $a['expires_at']] <=> [$b['is_empty'], $b['batch_state'] === 'FROZEN', $b['expires_at']]);
        $p['batches'] = $bs;
        $s = stock_summary()[(int) $p['product_id']] ?? ['ready' => 0, 'frozen' => 0, 'expired' => 0, 'expiring' => 0, 'next_expiry' => null];
        $p['stock'] = $s;
        $p['low'] = $p['low_stock_level'] !== null && (int) $s['ready'] > 0 && (int) $s['ready'] < (int) $p['low_stock_level'];
        $out[] = $p;
    }
    return $out;
}

function recent_movements(int $limit = 80): array
{
    $batches = index_by(rows('inventory_batches'), 'batch_id');
    $products = index_by(rows('products'), 'product_id');
    $items = index_by(rows('order_items'), 'order_item_id');
    $orders = index_by(rows('orders'), 'order_id');
    $mv = rows('inventory_movements');
    usort($mv, fn ($a, $b) => (int) $b['movement_id'] <=> (int) $a['movement_id']);
    $out = [];
    foreach (array_slice($mv, 0, $limit) as $m) {
        $b = $batches[$m['batch_id']] ?? null;
        $m['batch_code'] = $b['batch_code'] ?? '';
        $m['batch_state'] = $b['batch_state'] ?? '';
        $m['product_name'] = $b ? ($products[$b['product_id']]['product_name'] ?? '') : '';
        $oi = $m['order_item_id'] ? ($items[$m['order_item_id']] ?? null) : null;
        $m['order_number'] = $oi ? ($orders[$oi['order_id']]['order_number'] ?? null) : null;
        $m['order_id'] = $oi ? (int) $oi['order_id'] : null;
        $m['by'] = user_name($m['performed_by'] ? (int) $m['performed_by'] : null) ?: 'System';
        $out[] = $m;
    }
    return $out;
}

// ───────────────────────────── staff & schedule ─────────────────────────────

/** Users who hold the Staff role now, with their scholar details. */
function staff_members(bool $includeArchived = false): array
{
    $staffRole = (int) (row_by('roles', 'role_code', 'STAFF')['role_id'] ?? 2);
    $ids = [];
    foreach (rows('user_roles') as $ur) {
        if ((int) $ur['role_id'] === $staffRole && !is_removed($ur)) {
            $ids[(int) $ur['user_id']] = true;
        }
    }
    $scholars = index_by(live_rows('scholars'), 'user_id');
    $batches = index_by(rows('scholar_batches'), 'batch_id');
    $out = [];
    foreach (rows('users') as $u) {
        if (!isset($ids[(int) $u['user_id']]) || (!$includeArchived && is_removed($u))) {
            continue;
        }
        $s = $scholars[$u['user_id']] ?? null;
        if ($s) {
            $s['batch'] = $batches[$s['batch_id']] ?? null;
        }
        $u['scholar'] = $s;
        $u['name'] = full_name($u);
        $out[] = $u;
    }
    usort($out, fn ($a, $b) => [$a['scholar'] ? 0 : 1, $a['first_name']] <=> [$b['scholar'] ? 0 : 1, $b['first_name']]);
    return $out;
}

/** Monday of the week that contains $date. */
function week_start(string $date): string
{
    $ts = strtotime($date);
    return date('Y-m-d', strtotime('-' . ((int) date('N', $ts) - 1) . ' days', $ts));
}

/** Has this duty's shift ended (so it can be graded)? */
/**
 * The hours a duty runs: its shift, or for custom hours (no shift picked) a stand-in shift named "Custom"
 * with the duty's own start and end. Null on leave. $shifts = index_by(rows('shifts'), 'shift_id') when at hand.
 */
function duty_shift(array $a, ?array $shifts = null): ?array
{
    if ($a['duty_type'] !== 'WORK') {
        return null;
    }
    if (!empty($a['shift_id'])) {
        return $shifts !== null ? ($shifts[$a['shift_id']] ?? null) : row_by('shifts', 'shift_id', (int) $a['shift_id']);
    }
    if (!empty($a['is_whole_day'])) {
        // the café's hours on that date (a half day or special hours count); the saved hours if it's closed now
        $day = cafe_day($a['duty_date']);
        $from = $day['open'] ? substr((string) $day['from'], 0, 5) . ':00' : $a['start_time'];
        $to = $day['open'] ? substr((string) $day['to'], 0, 5) . ':00' : $a['end_time'];
        return $from && $to ? ['shift_id' => null, 'shift_name' => 'Whole day', 'start_time' => $from, 'end_time' => $to, 'is_custom' => true, 'is_whole_day' => true] : null;
    }
    if (!empty($a['start_time']) && !empty($a['end_time'])) {
        return ['shift_id' => null, 'shift_name' => 'Custom', 'start_time' => $a['start_time'], 'end_time' => $a['end_time'], 'is_custom' => true];
    }
    return null;
}

function shift_ended(array $a, ?array $shift): bool
{
    if ($a['duty_type'] !== 'WORK' || !$shift) {
        return false;
    }
    return $a['duty_date'] . ' ' . $shift['end_time'] <= now();
}

/**
 * One week of the schedule: rows = staff, columns = days.
 * Each cell: null (off) or the duty with shift, stations, grade and whether it can be graded.
 */
function schedule_week(string $monday, ?int $onlyUser = null): array
{
    $days = [];
    for ($i = 0; $i < 7; $i++) {
        $days[] = date('Y-m-d', strtotime("$monday +$i days"));
    }
    $staff = staff_members();
    if ($onlyUser) {
        $staff = array_values(array_filter($staff, fn ($s) => (int) $s['user_id'] === $onlyUser));
    }
    $shifts = index_by(rows('shifts'), 'shift_id');
    $stations = index_by(rows('stations'), 'station_id');
    $links = group_by(live_rows('duty_assignment_stations'), 'assignment_id');
    $grades = index_by(rows('duty_grades'), 'assignment_id');
    $cells = [];
    foreach (live_rows('duty_assignments') as $a) {
        if ($a['duty_date'] < $days[0] || $a['duty_date'] > $days[6]) {
            continue;
        }
        $a['shift'] = duty_shift($a, $shifts);
        $sts = [];
        foreach ($links[$a['assignment_id']] ?? [] as $l) {
            if (isset($stations[$l['station_id']])) {
                $sts[] = $stations[$l['station_id']];
            }
        }
        usort($sts, fn ($x, $y) => (int) $x['sort_order'] <=> (int) $y['sort_order']);
        $a['stations'] = $sts;
        $a['grade'] = $grades[$a['assignment_id']] ?? null;
        $a['ended'] = shift_ended($a, $a['shift']);
        $a['grader'] = $a['grade'] ? user_name((int) $a['grade']['graded_by']) : null;
        $cells[(int) $a['staff_id']][$a['duty_date']] = $a;
    }
    $rows_ = [];
    foreach ($staff as $s) {
        $graded = array_filter($cells[(int) $s['user_id']] ?? [], fn ($c) => $c['grade']);
        $rows_[] = [
            'user' => $s,
            'cells' => $cells[(int) $s['user_id']] ?? [],
            'week_avg' => $graded ? round(array_sum(array_map(fn ($c) => (int) $c['grade']['grade'], $graded)) / count($graded)) : null,
        ];
    }
    $auto = [];
    foreach (rows('schedule_days') as $sd) {
        if ((int) $sd['is_automatic'] && in_array($sd['duty_date'], $days, true)) {
            $auto[$sd['duty_date']] = true;
        }
    }
    return ['days' => $days, 'rows' => $rows_, 'auto' => $auto];
}

/** A staff member's grades, newest first, with the average. */
function staff_grades(int $userId, int $limit = 30): array
{
    $duties = index_by(array_values(array_filter(live_rows('duty_assignments'), fn ($a) => (int) $a['staff_id'] === $userId)), 'assignment_id');
    $out = [];
    foreach (rows('duty_grades') as $g) {
        if (isset($duties[$g['assignment_id']])) {
            $g['duty_date'] = $duties[$g['assignment_id']]['duty_date'];
            $g['grader'] = user_name((int) $g['graded_by']);
            $out[] = $g;
        }
    }
    usort($out, fn ($a, $b) => strcmp($b['duty_date'], $a['duty_date']));
    $avg = $out ? round(array_sum(array_map(fn ($g) => (int) $g['grade'], $out)) / count($out), 1) : null;
    return ['grades' => array_slice($out, 0, $limit), 'average' => $avg, 'count' => count($out)];
}

/**
 * One staff member's grade summary for the pop-up on Schedule & grades.
 * Filters ($f): period = all | month | range; month = YYYY-MM; from / to = YYYY-MM-DD;
 * station_id (shifts that included that station), shift_id.
 * Returns the overall numbers, a trend (by month, or by day inside one month), averages per station and per shift,
 * the café average for the same filters, and every graded shift newest first.
 */
function staff_grade_summary(int $userId, array $f = []): array
{
    $user = null;
    foreach (staff_members(true) as $s) {
        if ((int) $s['user_id'] === $userId) {
            $user = $s;
        }
    }
    if (!$user) {
        throw new UserError('That staff member was not found.');
    }

    // which dates the filter covers
    $period = in_array($f['period'] ?? '', ['month', 'range'], true) ? $f['period'] : 'all';
    $from = null;
    $to = null;
    $month = null;
    if ($period === 'month') {
        $month = preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', (string) ($f['month'] ?? '')) ? $f['month'] : date('Y-m');
        $from = $month . '-01';
        $to = date('Y-m-t', strtotime($from));
    } elseif ($period === 'range') {
        $isDate = fn ($v) => is_string($v) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $v) && strtotime($v);
        $from = $isDate($f['from'] ?? null) ? $f['from'] : null;
        $to = $isDate($f['to'] ?? null) ? $f['to'] : null;
        if ($from && $to && $from > $to) {
            [$from, $to] = [$to, $from];
        }
    }
    $stationId = (int) ($f['station_id'] ?? 0);
    $shiftId = (int) ($f['shift_id'] ?? 0);

    $shifts = index_by(rows('shifts'), 'shift_id');
    $stations = index_by(rows('stations'), 'station_id');
    $links = group_by(live_rows('duty_assignment_stations'), 'assignment_id');
    $grades = index_by(rows('duty_grades'), 'assignment_id');
    $inDates = fn (string $d) => (!$from || $d >= $from) && (!$to || $d <= $to);

    $mine = [];       // this person's graded shifts that match every filter
    $cafe = [];       // everyone's grades that match the same filters (for comparison)
    $months = [];     // months in which this person has any grade (for the month picker)
    $ungraded = 0;
    $leave = 0;
    $worked = 0;
    foreach (live_rows('duty_assignments') as $a) {
        $own = (int) $a['staff_id'] === $userId;
        $g = $grades[$a['assignment_id']] ?? null;
        if ($own && $g) {
            $months[substr($a['duty_date'], 0, 7)] = true;
        }
        if (!$inDates($a['duty_date'])) {
            continue;
        }
        if ($a['duty_type'] === 'LEAVE') {
            $leave += $own && !$stationId && !$shiftId ? 1 : 0;
            continue;
        }
        $stIds = array_map(fn ($l) => (int) $l['station_id'], $links[$a['assignment_id']] ?? []);
        if (($stationId && !in_array($stationId, $stIds, true)) || ($shiftId && (int) $a['shift_id'] !== $shiftId)) {
            continue;
        }
        $shift = duty_shift($a, $shifts);
        if ($g) {
            $cafe[] = (int) $g['grade'];
        }
        if (!$own) {
            continue;
        }
        if (!shift_ended($a, $shift)) {
            continue;
        }
        $worked++;
        if (!$g) {
            $ungraded++;
            continue;
        }
        $sts = [];
        foreach ($stIds as $sid) {
            if (isset($stations[$sid])) {
                $sts[] = $stations[$sid];
            }
        }
        usort($sts, fn ($x, $y) => (int) $x['sort_order'] <=> (int) $y['sort_order']);
        $mine[] = [
            'assignment_id' => (int) $a['assignment_id'],
            'date' => $a['duty_date'],
            'grade' => (int) $g['grade'],
            'remarks' => (string) ($g['remarks'] ?? ''),
            'grader' => user_name((int) $g['graded_by']),
            'shift_id' => $shift ? ($shift['shift_id'] ? (int) $shift['shift_id'] : (!empty($shift['is_whole_day']) ? 'whole' : 'custom')) : null,
            'shift' => $shift['shift_name'] ?? '',
            'stations' => array_map(fn ($s) => ['id' => (int) $s['station_id'], 'name' => $s['station_name'], 'short' => $s['short_name'], 'color' => $s['color_hex']], $sts),
        ];
    }
    usort($mine, fn ($x, $y) => strcmp($y['date'], $x['date']));

    $avg = fn (array $n) => $n ? round(array_sum($n) / count($n), 1) : null;
    $values = array_column($mine, 'grade');

    // trend: by day inside one month, otherwise by month
    $trend = [];
    if ($period === 'month') {
        foreach (array_reverse($mine) as $m) {
            $trend[] = ['key' => $m['date'], 'label' => fmt_date($m['date'], 'j'), 'title' => fmt_date($m['date'], 'D, M j'), 'avg' => $m['grade'], 'count' => 1];
        }
    } else {
        $byMonth = [];
        foreach ($mine as $m) {
            $byMonth[substr($m['date'], 0, 7)][] = $m['grade'];
        }
        ksort($byMonth);
        foreach ($byMonth as $k => $n) {
            $trend[] = ['key' => $k, 'label' => fmt_date($k . '-01', 'M'), 'title' => fmt_date($k . '-01', 'F Y'),
                'avg' => $avg($n), 'count' => count($n), 'min' => min($n), 'max' => max($n)];
        }
    }

    $group = function (callable $keys) use ($mine, $avg) {
        $out = [];
        foreach ($mine as $m) {
            foreach ($keys($m) as $k => $meta) {
                $out[$k] = ($out[$k] ?? $meta) + ['grades' => []];
                $out[$k]['grades'][] = $m['grade'];
            }
        }
        foreach ($out as &$o) {
            $o['avg'] = $avg($o['grades']);
            $o['count'] = count($o['grades']);
            unset($o['grades']);
        }
        unset($o);
        usort($out, fn ($a, $b) => $b['avg'] <=> $a['avg']);
        return $out;
    };
    $byStation = $group(function ($m) {
        $k = [];
        foreach ($m['stations'] as $s) {
            $k[$s['id']] = ['name' => $s['name'], 'color' => $s['color']];
        }
        return $k;
    });
    $byShift = $group(fn ($m) => $m['shift_id'] ? [$m['shift_id'] => ['name' => $m['shift']]] : []);

    $bands = ['ok' => 0, 'info' => 0, 'warn' => 0, 'bad' => 0];
    foreach ($values as $v) {
        $bands[grade_tone($v)]++;
    }

    $monthList = array_keys($months);
    rsort($monthList);
    $sc = $user['scholar'];
    return [
        'staff' => [
            'id' => $userId,
            'name' => $user['name'],
            'initials' => initials($user['name']),
            'sub' => $sc ? trim(($sc['batch']['batch_name'] ?? 'Scholar') . ' · ' . $sc['scholar_no']) : 'Staff',
            'training' => $sc ? fmt_date($sc['training_start']) . ' to ' . fmt_date($sc['training_end']) : null,
        ],
        'filter' => ['period' => $period, 'month' => $month, 'from' => $from, 'to' => $to, 'station_id' => $stationId ?: null, 'shift_id' => $shiftId ?: null],
        'period_label' => $period === 'month' ? fmt_date($from, 'F Y')
            : ($period === 'range' && ($from || $to) ? ($from ? fmt_date($from) : 'Start') . ' – ' . ($to ? fmt_date($to) : 'today') : 'All time'),
        'months' => array_map(fn ($m) => ['value' => $m, 'label' => fmt_date($m . '-01', 'F Y')], $monthList),
        'summary' => [
            'average' => $avg($values),
            'count' => count($values),
            'highest' => $values ? max($values) : null,
            'lowest' => $values ? min($values) : null,
            'ungraded' => $ungraded,
            'worked' => $worked,
            'leave' => $leave,
            'cafe_average' => $avg($cafe),
        ],
        'bands' => $bands,
        'trend' => $trend,
        'trend_by' => $period === 'month' ? 'day' : 'month',
        'by_station' => $byStation,
        'by_shift' => $byShift,
        'grades' => $mine,
    ];
}

/** Training progress of a scholar, 0–1, by date. */
function training_progress(?array $scholar): ?float
{
    if (!$scholar) {
        return null;
    }
    $s = strtotime($scholar['training_start']);
    $e = strtotime($scholar['training_end']);
    return max(0, min(1, (time() - $s) / max(1, $e - $s)));
}

// ───────────────────────────── home page ─────────────────────────────

function site_sections(bool $withArchived = false): array
{
    $rows = rows('site_sections');
    if (!$withArchived) {
        $rows = live($rows);
    }
    usort($rows, fn ($a, $b) => (int) $a['display_order'] <=> (int) $b['display_order']);
    foreach ($rows as &$r) {
        $r['settings'] = $r['settings_json'] ? (json_decode($r['settings_json'], true) ?: []) : [];
    }
    unset($r);
    return $rows;
}

function carousel_slides(bool $withArchived = false, bool $visibleOnly = false): array
{
    $buttons = group_by(live_rows('carousel_slide_buttons'), 'slide_id');
    $cat = catalog();
    $out = [];
    foreach (rows('carousel_slides') as $s) {
        if (!$withArchived && is_removed($s)) {
            continue;
        }
        if ($visibleOnly && !(int) $s['is_visible']) {
            continue;
        }
        $s['buttons'] = sort_by($buttons[$s['slide_id']] ?? [], 'sort_order');
        $s['product'] = $s['product_id'] ? ($cat[(int) $s['product_id']] ?? null) : null;
        if ($visibleOnly && $s['slide_type'] === 'PRODUCT' && !$s['product']) {
            continue;
        }
        $out[] = $s;
    }
    usort($out, fn ($a, $b) => (int) $a['display_order'] <=> (int) $b['display_order']);
    return $out;
}

function site_events(bool $upcomingOnly = true, bool $withArchived = false): array
{
    $rows = $withArchived ? rows('site_events') : live_rows('site_events');
    if ($upcomingOnly) {
        $rows = array_filter($rows, fn ($e) => (int) $e['is_visible'] && ($e['ends_at'] ?? $e['starts_at']) >= now());
    }
    return sort_by(array_values($rows), 'starts_at');
}

function gallery_photos(): array
{
    return sort_by(live_rows('gallery_photos'), 'display_order');
}

/** Ratings customers allowed on the home page, best and newest first. */
function home_reviews(int $minRating = 4, int $count = 3): array
{
    $orders = index_by(rows('orders'), 'order_id');
    $items = group_by(rows('order_items'), 'order_id');
    $out = [];
    foreach (rows('order_ratings') as $r) {
        if ((int) $r['rating'] < $minRating || !(int) $r['show_on_home'] || !trim((string) $r['comment'])) {
            continue;
        }
        $o = $orders[$r['order_id']] ?? null;
        if (!$o) {
            continue;
        }
        $r['name'] = $o['customer_first_name'] . ' ' . mb_substr($o['customer_last_name'], 0, 1) . '.';
        $r['items'] = items_summary($items[$o['order_id']] ?? [], 2);
        $out[] = $r;
    }
    usort($out, fn ($a, $b) => [(int) $b['rating'], $b['rated_at']] <=> [(int) $a['rating'], $a['rated_at']]);
    $seen = [];
    $out = array_values(array_filter($out, function ($r) use (&$seen) {
        $k = mb_strtolower(trim($r['comment']));
        if (isset($seen[$k])) {
            return false;
        }
        return $seen[$k] = true;
    }));
    return array_slice($out, 0, $count);
}

// ── Opening hours ──
// Settings keep one opening and closing time (cafe_hours: "days text|07:00|19:00") and the usual opening days
// (cafe_open_days: ISO weekdays "1,2,3,4,5,6"). cafe_special_days lists dates that differ: closed all day,
// a half day with its own hours, or open on a usual day off. Orders can be placed while the café is closed; they are prepared from
// the next opening.

const WEEKDAY_NAMES = [1 => 'Mon', 2 => 'Tue', 3 => 'Wed', 4 => 'Thu', 5 => 'Fri', 6 => 'Sat', 7 => 'Sun'];

/** The usual opening days, as ISO weekday numbers (1 = Monday … 7 = Sunday). */
function cafe_open_weekdays(): array
{
    static $days = null;
    if ($days !== null) {
        return $days;
    }
    $raw = setting('cafe_open_days', null);
    if ($raw === null || $raw === '') {
        // older data: read the days text of cafe_hours, e.g. "Mon–Sat" or "Mon–Fri, Sun"
        $text = explode('|', (string) setting('cafe_hours', 'Mon–Sun|07:00|19:00'))[0];
        $days = [];
        $idx = array_flip(WEEKDAY_NAMES);
        foreach (preg_split('/\s*,\s*/', $text) as $part) {
            $ends = preg_split('/\s*[–-]\s*/u', trim($part));
            $a = $idx[mb_substr($ends[0] ?? '', 0, 3)] ?? null;
            $b = $idx[mb_substr($ends[1] ?? $ends[0] ?? '', 0, 3)] ?? $a;
            if ($a) {
                for ($d = $a; ; $d = $d % 7 + 1) {
                    $days[] = $d;
                    if ($d === $b) {
                        break;
                    }
                }
            }
        }
        $days = $days ? array_values(array_unique($days)) : [1, 2, 3, 4, 5, 6, 7];
    } else {
        $days = array_values(array_filter(array_map('intval', explode(',', (string) $raw)), fn ($d) => $d >= 1 && $d <= 7));
    }
    sort($days);
    return $days;
}

/** "Mon–Sun" becomes "Every day"; "Mon–Sat"; "Mon–Fri, Sun"; "Closed" for none. */
function weekdays_text(array $days): string
{
    sort($days);
    if (count($days) === 7) {
        return 'Every day';
    }
    if (!$days) {
        return 'Closed';
    }
    $parts = [];
    $run = [$days[0]];
    for ($i = 1, $n = count($days); $i <= $n; $i++) {
        if ($i < $n && $days[$i] === end($run) + 1) {
            $run[] = $days[$i];
            continue;
        }
        $parts[] = count($run) >= 3 ? WEEKDAY_NAMES[$run[0]] . '–' . WEEKDAY_NAMES[end($run)] : implode(', ', array_map(fn ($d) => WEEKDAY_NAMES[$d], $run));
        $run = $i < $n ? [$days[$i]] : [];
    }
    return implode(', ', $parts);
}

const SPECIAL_DAY_REASONS = ['PRIVATE_EVENT' => 'Private event', 'HOLIDAY' => 'Holiday', 'STAFF_TRAINING' => 'Staff training',
    'MAINTENANCE' => 'Maintenance', 'OTHER' => 'Other'];

/**
 * Dates that differ from the usual days: date => [type CLOSED|HALF_DAY|OPEN, open (bool), from, to ('07:00'),
 * reason, reason_label, note, id].
 */
function cafe_special_days(): array
{
    $out = [];
    [$usualOpen, $usualClose] = cafe_times();
    foreach (sort_by(live_rows('cafe_special_days'), 'special_day_id') as $d) {
        $type = $d['day_type'] ?? 'CLOSED';
        $from = !empty($d['open_time']) ? substr($d['open_time'], 0, 5) : $usualOpen;
        $to = !empty($d['close_time']) ? substr($d['close_time'], 0, 5) : $usualClose;
        $out[$d['special_date']] = ['id' => (int) $d['special_day_id'], 'type' => $type, 'open' => $type !== 'CLOSED',
            'from' => $type === 'CLOSED' ? null : $from, 'to' => $type === 'CLOSED' ? null : $to,
            'reason' => $d['reason'] ?: null, 'reason_label' => SPECIAL_DAY_REASONS[$d['reason'] ?? ''] ?? null, 'note' => $d['note']];
    }
    return $out;
}

/**
 * The café's day on $date (Y-m-d): open at all, its hours (from/to), and for a special date its type, reason and note.
 */
function cafe_day(string $date): array
{
    $special = cafe_special_days()[$date] ?? null;
    if ($special) {
        return $special + ['special' => true];
    }
    [$open, $close] = cafe_times();
    $isOpen = in_array((int) date('N', strtotime($date)), cafe_open_weekdays(), true);
    return ['type' => $isOpen ? 'USUAL' : 'DAY_OFF', 'open' => $isOpen, 'from' => $isOpen ? $open : null, 'to' => $isOpen ? $close : null,
        'reason' => null, 'reason_label' => null, 'note' => null, 'special' => false];
}

/** The usual opening and closing time ('07:00', '19:00'). */
function cafe_times(): array
{
    [, $open, $close] = array_pad(explode('|', (string) setting('cafe_hours', 'Mon–Sun|07:00|19:00')), 3, '');
    return [$open ?: '07:00', $close ?: '19:00'];
}

/** Is the café open at $at (Y-m-d H:i:s)? Half days use their own hours. */
function cafe_open_at(string $at): bool
{
    $day = cafe_day(substr($at, 0, 10));
    $t = substr($at, 11, 5);
    return $day['open'] && $t >= $day['from'] && $t < $day['to'];
}

/** The next time the café opens at or after $from (Y-m-d H:i:s), or null when nothing in the next 60 days. */
function next_opening(string $from): ?string
{
    if (cafe_open_at($from)) {
        return $from;
    }
    $date = substr($from, 0, 10);
    for ($i = 0; $i <= 60; $i++) {
        $d = date('Y-m-d', strtotime("$date +$i days"));
        $day = cafe_day($d);
        if (!$day['open']) {
            continue;
        }
        $at = $d . ' ' . $day['from'] . ':00';
        if ($at >= $from) {
            return $at;
        }
    }
    return null;
}

/** "today at 7:00 AM", "tomorrow at 7:00 AM", "Wed, Dec 3 at 7:00 AM" */
function when_text(string $at): string
{
    $d = substr($at, 0, 10);
    $time = date('g:i A', strtotime($at));
    if ($d === today()) {
        return 'today at ' . $time;
    }
    if ($d === date('Y-m-d', strtotime(today() . ' +1 day'))) {
        return 'tomorrow at ' . $time;
    }
    return date('D, M j', strtotime($d)) . ' at ' . $time;
}

/**
 * Opening hours for the site: days text, times, whether it's open now, and when it opens next
 * (next_open, next_open_text) plus today's special note (e.g. closed for Christmas).
 */
function cafe_hours(): array
{
    static $h = null;
    if ($h !== null) {
        return $h;
    }
    [$open, $close] = cafe_times();
    $days = weekdays_text(cafe_open_weekdays());
    $now = now();
    $isOpen = cafe_open_at($now);
    $next = $isOpen ? null : next_opening($now);
    $today = cafe_day(today());
    $why = $today['note'] ?: $today['reason_label'];
    return $h = [
        'days' => $days, 'open' => $open, 'close' => $close, 'is_open' => $isOpen,
        'text' => $days . ', ' . date('g:i A', strtotime($open)) . ' – ' . date('g:i A', strtotime($close)),
        'next_open' => $next, 'next_open_text' => $next ? when_text($next) : null,
        'today' => $today,
        // today's hours (a half day closes early): what "open until" uses
        'today_open' => $today['from'], 'today_close' => $today['to'],
        'today_note' => !$today['open'] ? $why : ($today['type'] === 'HALF_DAY'
            ? 'Half day today: open ' . date('g:i A', strtotime($today['from'])) . ' – ' . date('g:i A', strtotime($today['to'])) . ($why ? " ({$why})" : '')
            : null),
    ];
}

/**
 * When the café should start on an order: when it was placed, or the next opening if it was placed while
 * the café was closed.
 */
function order_start_at(array $o): string
{
    $placed = $o['placed_at'] ?? $o['created_at'];
    if (($o['order_channel'] ?? 'ONLINE') !== 'ONLINE' || cafe_open_at($placed)) {
        return $placed;
    }
    return next_opening($placed) ?? $placed;
}

// ───────────────────────────── favorites ─────────────────────────────

/** Product ids the customer starred (still in use), newest first. */
function favorite_product_ids(int $userId): array
{
    $mine = array_filter(live_rows('customer_favorites'), fn ($f) => (int) $f['user_id'] === $userId);
    usort($mine, fn ($a, $b) => strcmp($b['created_at'], $a['created_at']) ?: (int) $b['favorite_id'] <=> (int) $a['favorite_id']);
    return array_values(array_unique(array_map(fn ($f) => (int) $f['product_id'], $mine)));
}

// ───────────────────────────── notifications ─────────────────────────────

function my_notifications(int $userId, int $limit = 8): array
{
    $mine = array_values(array_filter(rows('notifications'), fn ($n) => (int) $n['user_id'] === $userId));
    usort($mine, fn ($a, $b) => strcmp($b['created_at'], $a['created_at']));
    return array_slice($mine, 0, $limit);
}

function unread_notifications(int $userId): int
{
    return count(array_filter(rows('notifications'), fn ($n) => (int) $n['user_id'] === $userId && !(int) $n['is_read']));
}

// ───────────────────────────── users ─────────────────────────────

function users_full(): array
{
    $roles = index_by(rows('roles'), 'role_id');
    $links = group_by(rows('user_roles'), 'user_id');
    $scholars = index_by(live_rows('scholars'), 'user_id');
    $batches = index_by(rows('scholar_batches'), 'batch_id');
    $out = [];
    foreach (rows('users') as $u) {
        $u['roles'] = [];
        foreach ($links[$u['user_id']] ?? [] as $l) {
            if (!is_removed($l) && isset($roles[$l['role_id']])) {
                $u['roles'][] = $roles[$l['role_id']]['role_code'];
            }
        }
        usort($u['roles'], fn ($a, $b) => array_search($a, array_keys(ROLE_LABELS)) <=> array_search($b, array_keys(ROLE_LABELS)));
        $s = $scholars[$u['user_id']] ?? null;
        if ($s) {
            $s['batch'] = $batches[$s['batch_id']] ?? null;
        }
        $u['scholar'] = $s;
        $u['name'] = full_name($u);
        $out[] = $u;
    }
    usort($out, fn ($a, $b) => strcmp($a['first_name'] . $a['last_name'], $b['first_name'] . $b['last_name']));
    return $out;
}

// ───────────────────────────── analytics ─────────────────────────────

/** Numbers for the Analytics page over the last $days days (today included). */
function analytics(int $days = 30): array
{
    $end = today();
    $start = date('Y-m-d', strtotime("-" . ($days - 1) . " days"));
    $prevStart = date('Y-m-d', strtotime("$start -$days days"));
    $orders = rows('orders');
    $items = group_by(rows('order_items'), 'order_id');
    $ratings = index_by(rows('order_ratings'), 'order_id');
    $hist = group_by(rows('order_status_history'), 'order_id');
    $deliv = index_by(rows('order_deliveries'), 'order_id');
    $cancel = status_id('CANCELLED');
    $series = [];
    for ($d = $start; $d <= $end; $d = date('Y-m-d', strtotime("$d +1 day"))) {
        $series[$d] = ['date' => $d, 'revenue' => 0.0, 'orders' => 0, 'ONLINE' => 0.0, 'WALK_IN' => 0.0, 'PHONE' => 0.0];
    }
    $k = ['revenue' => 0.0, 'orders' => 0, 'cancelled' => 0, 'items' => 0];
    $prev = ['revenue' => 0.0, 'orders' => 0];
    $byType = ['DINE_IN' => 0, 'PICKUP' => 0, 'DELIVERY' => 0];
    $byChannel = ['ONLINE' => 0.0, 'WALK_IN' => 0.0, 'PHONE' => 0.0];
    $byArea = ['LRN' => 0, 'MAP' => 0];
    $byHour = array_fill(7, 12, 0);
    $byProduct = [];
    $byMethod = ['CASH' => 0, 'PAYMONGO' => 0];
    $prepMinutes = [];
    $rated = [];
    $pays = group_by(rows('payments'), 'order_id');
    foreach ($orders as $o) {
        if (!$o['placed_at']) {
            continue;
        }
        $d = substr($o['placed_at'], 0, 10);
        if ($d >= $prevStart && $d < $start && (int) $o['status_id'] !== $cancel) {
            $prev['revenue'] += (float) $o['total_amount'];
            $prev['orders']++;
        }
        if ($d < $start || $d > $end) {
            continue;
        }
        if ((int) $o['status_id'] === $cancel) {
            $k['cancelled']++;
            continue;
        }
        $k['revenue'] += (float) $o['total_amount'];
        $k['orders']++;
        $series[$d]['revenue'] += (float) $o['total_amount'];
        $series[$d]['orders']++;
        $series[$d][$o['order_channel']] += (float) $o['total_amount'];
        $byType[$o['order_type']]++;
        $byChannel[$o['order_channel']] += (float) $o['total_amount'];
        if (isset($deliv[$o['order_id']])) {
            $byArea[$deliv[$o['order_id']]['delivery_area']]++;
        }
        $h = (int) substr($o['placed_at'], 11, 2);
        if (isset($byHour[$h])) {
            $byHour[$h]++;
        }
        $p = $pays[$o['order_id']] ?? [];
        $last = end($p);
        if ($last) {
            $byMethod[$last['payment_method']]++;
        }
        foreach ($items[$o['order_id']] ?? [] as $it) {
            $pid = (int) $it['product_id'];
            $byProduct[$pid] ??= ['name' => $it['product_name'], 'qty' => 0, 'revenue' => 0.0];
            $byProduct[$pid]['qty'] += (int) $it['quantity'];
            $byProduct[$pid]['revenue'] += (float) $it['line_total'];
            $k['items'] += (int) $it['quantity'];
        }
        $placed = null;
        $ready = null;
        foreach ($hist[$o['order_id']] ?? [] as $hh) {
            $c = status_code((int) $hh['status_id']);
            if ($c === 'PLACED') {
                $placed = $hh['changed_at'];
            }
            if ($c === 'READY') {
                $ready = $hh['changed_at'];
            }
        }
        if ($placed && $ready) {
            $prepMinutes[] = (strtotime($ready) - strtotime($placed)) / 60;
        }
        if (isset($ratings[$o['order_id']])) {
            $rated[] = (int) $ratings[$o['order_id']]['rating'];
        }
    }
    uasort($byProduct, fn ($a, $b) => $b['revenue'] <=> $a['revenue']);
    // waste: expired and wasted pieces per product in the range
    $batches = index_by(rows('inventory_batches'), 'batch_id');
    $products = index_by(rows('products'), 'product_id');
    $waste = [];
    $soldPieces = 0;
    foreach (rows('inventory_movements') as $m) {
        $d = substr($m['moved_at'], 0, 10);
        if ($d < $start || $d > $end) {
            continue;
        }
        if (in_array($m['movement_type'], ['EXPIRED', 'WASTED'], true)) {
            $pid = (int) ($batches[$m['batch_id']]['product_id'] ?? 0);
            $waste[$pid] ??= ['name' => $products[$pid]['product_name'] ?? '', 'qty' => 0];
            $waste[$pid]['qty'] += -(int) $m['quantity_change'];
        } elseif ($m['movement_type'] === 'SOLD') {
            $soldPieces += -(int) $m['quantity_change'];
        }
    }
    uasort($waste, fn ($a, $b) => $b['qty'] <=> $a['qty']);
    $wastePieces = array_sum(array_column($waste, 'qty'));
    // grades
    $gradeRows = [];
    $duties = index_by(rows('duty_assignments'), 'assignment_id');
    foreach (rows('duty_grades') as $g) {
        $a = $duties[$g['assignment_id']] ?? null;
        if (!$a || $a['duty_date'] < $start || $a['duty_date'] > $end) {
            continue;
        }
        $gradeRows[(int) $a['staff_id']][] = (int) $g['grade'];
    }
    $grades = [];
    foreach ($gradeRows as $uid => $gs) {
        $grades[] = ['name' => user_name($uid), 'avg' => round(array_sum($gs) / count($gs), 1), 'n' => count($gs)];
    }
    usort($grades, fn ($a, $b) => $b['avg'] <=> $a['avg']);
    $stars = array_fill(1, 5, 0);
    foreach ($rated as $r) {
        $stars[$r]++;
    }
    sort($prepMinutes);
    return [
        'start' => $start, 'end' => $end, 'days' => $days,
        'revenue' => $k['revenue'], 'orders' => $k['orders'], 'cancelled' => $k['cancelled'], 'items' => $k['items'],
        'aov' => $k['orders'] ? $k['revenue'] / $k['orders'] : 0,
        'prev_revenue' => $prev['revenue'], 'prev_orders' => $prev['orders'],
        'avg_rating' => $rated ? round(array_sum($rated) / count($rated), 2) : null, 'ratings' => count($rated), 'stars' => $stars,
        'median_prep' => $prepMinutes ? round($prepMinutes[intdiv(count($prepMinutes), 2)]) : null,
        'series' => array_values($series), 'by_type' => $byType, 'by_channel' => $byChannel, 'by_area' => $byArea,
        'by_hour' => $byHour, 'by_method' => $byMethod, 'top_products' => array_slice(array_values($byProduct), 0, 8),
        'waste' => array_slice(array_values($waste), 0, 6), 'waste_pieces' => $wastePieces, 'sold_pieces' => $soldPieces,
        'grades' => $grades,
    ];
}

// ───────────────────────────── wizard ─────────────────────────────

/** Data the ordering wizard needs (customer Order page or staff POS). */
function wizard_data(array $me, string $mode): array
{
    $data = [
        'mode' => $mode,
        'api' => $mode === 'pos' ? 'api/pos.php' : 'api/orders.php',
        'fees' => ['outside' => (float) setting('delivery_fee_outside', 49), 'lrn' => (float) setting('delivery_fee_lrn', 0),
            'min_outside' => (float) setting('delivery_min_outside', 0),
            'lrn_on' => (bool) (int) setting('delivery_lrn_enabled', 1), 'outside_on' => (bool) (int) setting('delivery_outside_enabled', 1)],
        'lrn' => lrn_map(),
        'places' => pampanga_places(),
        'center' => [(float) setting('cafe_lat', 15.0286), (float) setting('cafe_lng', 120.6898)],
        'orderUrl' => url('pages/customer/orders.php?id='),
        'ordersUrl' => url('pages/staff/orders.php?id='),
        'receiptUrl' => url('pages/receipt.php?id='),
        'myOrdersUrl' => url('pages/customer/orders.php?id='),
        'testPay' => !paymongo_live(),
    ];
    if ($mode === 'online') {
        $data['me'] = ['first_name' => $me['first_name'], 'last_name' => $me['last_name'], 'contact_number' => $me['contact_number']];
        // closed now: orders placed are prepared from the next opening
        $hours = cafe_hours();
        $data['closed'] = $hours['is_open'] ? null : ['when' => $hours['next_open_text'], 'note' => $hours['today_note']];
        // start from the customer's last delivery inside La Rose Noire, if any
        $mine = array_values(array_filter(rows('orders'), fn ($o) => (int) $o['customer_id'] === (int) $me['user_id'] && $o['order_type'] === 'DELIVERY'));
        usort($mine, fn ($a, $b) => strcmp($b['created_at'], $a['created_at']));
        foreach ($mine as $i => $o) {
            $d = row_by('order_deliveries', 'order_id', $o['order_id']);
            if (!$d) {
                continue;
            }
            if (!isset($data['defaultArea'])) {
                $data['defaultArea'] = $d['delivery_area'];   // the area of their latest delivery
            }
            if ($d['delivery_area'] === 'LRN' && ($room = room_full((int) $d['room_id']))) {
                $data['lrnDefault'] = ['building' => (int) $room['building_id'], 'room' => (int) $room['room_id'], 'department' => $d['department']];
                break;
            }
        }
    }
    return $data;
}
