<?php
/**
 * Writes. Each function validates its input, then changes the data inside one Store transaction
 * (one SQL transaction when switched to SQL Server) and writes an audit entry.
 * Nothing is ever deleted: "remove" means archive (archived_at), and archived rows can be restored.
 */

/** An error the user can fix; the message is shown on screen. */
class UserError extends RuntimeException
{
}

/** The row in use (not archived or deleted) matching $filter, or null. */
function live_find(StoreTx $tx, string $table, array $filter): ?array
{
    foreach ($tx->where($table, $filter) as $r) {
        if (!is_removed($r)) {
            return $r;
        }
    }
    return null;
}

function fail(string $message): void
{
    throw new UserError($message);
}

function clean_text($v, int $max = 255): string
{
    $v = trim(preg_replace('/\s+/u', ' ', (string) ($v ?? '')));
    return mb_substr($v, 0, $max);
}

// ───── input rules (the browser checks the same in scripts/app.js, App.check) ─────

/**
 * A person's first or last name: letters (any language, ñ and accents included), spaces, hyphens, apostrophes and
 * periods, like "Ma. Cristina", "Dela Cruz-Santos" or "O'Neil". No numbers or other symbols. 2 to 50 characters.
 */
function clean_name($v, string $label = 'name'): string
{
    $v = clean_text($v, 50);
    if ($v === '') {
        fail('Enter the ' . $label . '.');
    }
    if (preg_match('/\d/u', $v)) {
        fail('The ' . $label . ' can\'t have numbers.');
    }
    if (!preg_match("/^[\\p{L}\\p{M}][\\p{L}\\p{M} .'\x{2019}-]*$/u", $v)) {
        fail('The ' . $label . ' can only have letters, spaces, hyphens (-), apostrophes (\') and periods (.).');
    }    if (preg_match_all('/\p{L}/u', $v) < 2) {
        fail('The ' . $label . ' needs at least 2 letters.');
    }

    return $v;
}

/** An e-mail address, trimmed and in lower case. */
function clean_email($v): string
{
    $v = strtolower(trim((string) $v));
    if ($v === '') {
        fail('Enter the e-mail address.');
    }
    if (strlen($v) > 150 || !filter_var($v, FILTER_VALIDATE_EMAIL) || !preg_match('/@[^@]+\.[a-z]{2,}$/', $v)) {
        fail('Enter a valid e-mail address, like name@example.com.');
    }
    return $v;
}

/**
 * A Philippine mobile number: 09XX XXX XXXX, also accepted as +63 9XX XXX XXXX or 639XXXXXXXXX.
 * Spaces, dashes, dots and brackets are fine; letters are not. Saved as "0917 555 0100".
 * $landline also allows landlines with an area code, like (045) 123 4567 (the café's own phone).
 */
function clean_phone($v, bool $landline = false): string
{
    $raw = trim((string) $v);
    if ($raw === '') {
        fail($landline ? 'Enter the phone number.' : 'Enter a mobile number, like 0917 555 0100.');
    }
    if (preg_match('/[^0-9+\s().-]/', $raw) || substr_count($raw, '+') > 1 || (str_contains($raw, '+') && $raw[0] !== '+')) {
        fail('The number can only have digits, spaces and dashes (and + at the start), like 0917 555 0100.');
    }
    $d = preg_replace('/\D/', '', $raw);
    if (str_starts_with($d, '63') && strlen($d) === 12) {
        $d = '0' . substr($d, 2);
    }
    if (preg_match('/^09\d{9}$/', $d)) {
        return substr($d, 0, 4) . ' ' . substr($d, 4, 3) . ' ' . substr($d, 7);
    }
    if ($landline && preg_match('/^0[2-8]\d{6,9}$/', $d)) {
        return $raw;
    }
    fail($landline ? 'Enter a mobile number (0917 555 0100) or a landline with its area code ((045) 123 4567).'
        : 'Enter a Philippine mobile number with 11 digits starting with 09, like 0917 555 0100.');
}

function require_password_rules(string $pw): void
{
    if (strlen($pw) < 8 || !preg_match('/[A-Za-z]/', $pw) || !preg_match('/\d/', $pw)) {
        fail('Use at least 8 characters with a letter and a number.');
    }
}

function email_taken(string $email, ?int $exceptId = null): bool
{
    foreach (kept_rows('users') as $u) {   // an archived account keeps its e-mail (it can be restored); a deleted one frees it
        if (strtolower($u['email']) === strtolower($email) && (int) $u['user_id'] !== (int) $exceptId) {
            return true;
        }
    }
    return false;
}

function role_id_of(string $code): int
{
    return (int) (row_by('roles', 'role_code', $code)['role_id'] ?? 0);
}

// ───────────────────────────── account ─────────────────────────────

/**
 * Check a sign-up form. Returns the cleaned details, with the password already hashed (so the plain password
 * never sits in the session while the e-mail code is waiting).
 */
function signup_check(array $in): array
{
    $first = clean_name($in['first_name'] ?? '', 'first name');
    $last = clean_name($in['last_name'] ?? '', 'last name');
    $email = clean_email($in['email'] ?? '');
    $pw = (string) ($in['password'] ?? '');
    if (email_taken($email)) {
        foreach (kept_rows('users') as $u) {
            if (strtolower($u['email']) === strtolower($email) && is_archived($u)) {
                fail('That e-mail belongs to an account the café archived. Ask the café to restore it.');
            }
        }
        fail('That e-mail already has an account. Sign in instead.');
    }
    $phone = clean_phone($in['contact_number'] ?? '');
    require_password_rules($pw);
    if ($pw !== (string) ($in['password_confirm'] ?? '')) {
        fail('The two passwords don\'t match.');
    }
    return ['first_name' => $first, 'last_name' => $last, 'email' => $email, 'contact_number' => $phone, 'password_hash' => password_hash($pw, PASSWORD_DEFAULT)];
}

/** Create the customer account from signup_check()'s details (after the e-mail code, when Gmail is set up). */
function signup_create(array $d): array
{
    if (email_taken($d['email'])) {
        fail('That e-mail already has an account. Sign in instead.');   // someone else finished first
    }
    ['first_name' => $first, 'last_name' => $last, 'email' => $email, 'contact_number' => $phone] = $d;
    return Store::transaction(function (StoreTx $tx) use ($d, $first, $last, $email, $phone) {
        $u = $tx->insert('users', ['first_name' => $first, 'last_name' => $last, 'email' => $email, 'contact_number' => $phone,
            'password_hash' => $d['password_hash'], 'account_status' => 'ACTIVE', 'created_by' => null]);
        $tx->insert('user_roles', ['user_id' => $u['user_id'], 'role_id' => role_id_of('CUSTOMER'), 'assigned_by' => null, 'assigned_at' => now()]);
        audit_tx($tx, 'CREATE', 'Account', 'users', $u['user_id'], "{$first} {$last} signed up" . (!empty($d['verified']) ? ' (e-mail confirmed with a code)' : ''), null, ['email' => $email], (int) $u['user_id']);
        return $u;
    });
}

function save_profile(array $me, array $in): void
{
    $first = clean_name($in['first_name'] ?? '', 'first name');
    $last = clean_name($in['last_name'] ?? '', 'last name');
    $phone = clean_phone($in['contact_number'] ?? '');
    $pw = (string) ($in['new_password'] ?? '');
    if ($pw !== '') {
        if (!password_verify((string) ($in['current_password'] ?? ''), $me['password_hash'])) {
            fail('Your current password is not right.');
        }
        require_password_rules($pw);
    }
    Store::transaction(function (StoreTx $tx) use ($me, $first, $last, $phone, $pw) {
        $changes = ['first_name' => $first, 'last_name' => $last, 'contact_number' => $phone, 'updated_at' => now()];
        if ($pw !== '') {
            $changes['password_hash'] = password_hash($pw, PASSWORD_DEFAULT);
        }
        [$old, $new] = diff_rows($me, $changes);
        $tx->update('users', ['user_id' => $me['user_id']], $changes);
        audit_tx($tx, 'UPDATE', 'Account', 'users', $me['user_id'], full_name($me) . ' updated their account' . ($pw !== '' ? ' and password' : ''), $old, $new);
    });
}

function read_notifications(int $userId): void
{
    Store::transaction(function (StoreTx $tx) use ($userId) {
        $tx->update('notifications', fn ($n) => (int) $n['user_id'] === $userId && !(int) $n['is_read'], ['is_read' => 1]);
    });
}

function notify_tx(StoreTx $tx, int $userId, ?int $orderId, string $title, string $message): void
{
    $tx->insert('notifications', ['user_id' => $userId, 'order_id' => $orderId, 'title' => mb_substr($title, 0, 100),
        'message' => mb_substr($message, 0, 255), 'is_read' => 0, 'created_at' => now()]);
}

// ───────────────────────────── cart pricing & stock ─────────────────────────────

/**
 * Check every cart line against the live menu and stock, and price it.
 * Line: { product_id, size_id?, addon_ids[], qty, note? }. Returns priced lines.
 */
function price_cart(array $lines): array
{
    $cat = catalog();
    if (!$lines) {
        fail('Your cart is empty.');
    }
    $need = [];
    $out = [];
    foreach ($lines as $l) {
        $pid = (int) ($l['product_id'] ?? 0);
        $qty = (int) ($l['qty'] ?? 0);
        $p = $cat[$pid] ?? null;
        if (!$p) {
            fail('One of the items is no longer on the menu. Remove it from the cart.');
        }
        if ($qty < 1 || $qty > 50) {
            fail("Choose between 1 and 50 of {$p['product_name']}.");
        }
        if ($p['availability']['code'] === 'UNAVAILABLE') {
            fail("{$p['product_name']} is unavailable right now. Remove it from the cart.");
        }
        $size = null;
        if ($p['sizes']) {
            $size = current(array_filter($p['sizes'], fn ($s) => (int) $s['size_id'] === (int) ($l['size_id'] ?? 0))) ?: null;
            if (!$size) {
                $size = current(array_filter($p['sizes'], fn ($s) => (int) $s['is_default'])) ?: $p['sizes'][0];
            }
        }
        $chosen = array_map('intval', (array) ($l['addon_ids'] ?? []));
        $addons = [];
        foreach ($p['addon_groups'] as $g) {
            $picked = array_values(array_filter($g['options'], fn ($a) => in_array((int) $a['addon_id'], $chosen, true)));
            if ((int) $g['is_required'] && !$picked) {
                fail("Choose a {$g['group_name']} for {$p['product_name']}.");
            }
            if ($g['selection_type'] === 'SINGLE' && count($picked) > 1) {
                $picked = [$picked[0]];
            }
            if ($g['max_selections'] && count($picked) > (int) $g['max_selections']) {
                fail("Pick up to {$g['max_selections']} {$g['group_name']} for {$p['product_name']}.");
            }
            $addons = array_merge($addons, $picked);
        }
        $unit = (float) $p['base_price'] + ($size ? (float) $size['price_adjustment'] : 0) + array_sum(array_map(fn ($a) => (float) $a['price'], $addons));
        $need[$pid] = ($need[$pid] ?? 0) + $qty;
        $out[] = ['product' => $p, 'size' => $size, 'addons' => $addons, 'qty' => $qty, 'unit' => round($unit, 2),
            'total' => round($unit * $qty, 2), 'note' => clean_text($l['note'] ?? '', 255) ?: null];
    }
    foreach ($need as $pid => $q) {
        $p = $cat[$pid];
        if ($p['stock_mode'] === 'BATCHES' && $q > (int) $p['availability']['max']) {
            $left = (int) $p['availability']['max'];
            fail("Only {$left} {$p['product_name']} left. Lower the quantity in your cart.");
        }
    }
    // made-to-order items with a recipe: all the lines together must fit the ingredients left (a latte and a mocha
    // share the beans and the cups). Each line keeps what it uses, so place_order() can take exactly that.
    $use = [];
    foreach ($out as $i => $l) {
        if ($l['product']['stock_mode'] !== 'MADE_TO_ORDER') {
            continue;
        }
        $out[$i]['ingredients'] = recipe_need((int) $l['product']['product_id'], $l['size'] ? (int) $l['size']['size_id'] : null, $l['addons'], $l['qty']);
        foreach ($out[$i]['ingredients'] as $iid => $amt) {
            $use[$iid] = ($use[$iid] ?? 0) + $amt;
        }
    }
    $ings = ingredients_live();
    foreach ($use as $iid => $amt) {
        $left = (float) $ings[$iid]['stock_on_hand'];
        if ($amt <= $left + 0.001) {
            continue;
        }
        $ing = mb_strtolower($ings[$iid]['ingredient_name']);
        $users = array_values(array_filter($out, fn ($l) => !empty($l['ingredients'][$iid])));
        $l = $users[0];
        $can = (int) floor($left / ($l['ingredients'][$iid] / $l['qty']) + 1e-9);
        $what = $l['product']['product_name'] . ($l['size'] ? " ({$l['size']['size_name']})" : '');
        if ($can <= 0) {
            fail("{$what} can't be made right now: we've run out of {$ing}. Remove it, or pick another size or choice.");
        }
        if (count($users) > 1 && $l['ingredients'][$iid] <= $left + 0.001) {   // each line fits, but not all of them together
            fail("We're running low on {$ing}: your cart needs more than the " . ingredient_amount($left, $ings[$iid]['unit']) . ' left. Lower some quantities in your cart.');
        }
        fail("We only have enough {$ing} left for {$can} more {$what}. Lower the quantity in your cart.");
    }
    return $out;
}

/** Take stock for an order line: ready batches first (soonest expiry), then frozen. Returns pieces taken from frozen. */
function take_stock_tx(StoreTx $tx, int $productId, int $qty, int $orderItemId, ?int $by): int
{
    $now = now();
    $batches = array_values(array_filter($tx->all('inventory_batches'), fn ($b) => (int) $b['product_id'] === $productId && batch_sellable($b, $now)));
    usort($batches, fn ($a, $b) => [$a['batch_state'] === 'FROZEN', $a['expires_at']] <=> [$b['batch_state'] === 'FROZEN', $b['expires_at']]);
    $need = $qty;
    $frozen = 0;
    foreach ($batches as $b) {
        if ($need <= 0) {
            break;
        }
        $take = min($need, (int) $b['quantity_on_hand']);
        move_stock_tx($tx, (int) $b['batch_id'], 'SOLD', -$take, $by, $orderItemId);
        $need -= $take;
        if ($b['batch_state'] === 'FROZEN') {
            $frozen += $take;
        }
    }
    if ($need > 0) {
        fail('Someone just ordered the last pieces. Check your cart and try again.');
    }
    return $frozen;
}

function move_stock_tx(StoreTx $tx, int $batchId, string $type, int $change, ?int $by, ?int $orderItemId = null, ?string $remarks = null): void
{
    $b = $tx->find('inventory_batches', ['batch_id' => $batchId]);
    $new = (int) $b['quantity_on_hand'] + $change;
    if ($new < 0) {
        fail("Batch {$b['batch_code']} only has {$b['quantity_on_hand']} left.");
    }
    $tx->update('inventory_batches', ['batch_id' => $batchId], ['quantity_on_hand' => $new]);
    $tx->insert('inventory_movements', ['batch_id' => $batchId, 'movement_type' => $type, 'quantity_change' => $change,
        'order_item_id' => $orderItemId, 'performed_by' => $by, 'remarks' => $remarks, 'moved_at' => now()]);
}

/** Put stock back from a cancelled or unpaid order (unexpired batches only). */
function return_stock_tx(StoreTx $tx, int $orderId, ?int $by, string $why): void
{
    $itemIds = array_map(fn ($i) => (int) $i['order_item_id'], $tx->where('order_items', ['order_id' => $orderId]));
    $now = now();
    foreach ($tx->all('inventory_movements') as $m) {
        if ($m['movement_type'] !== 'SOLD' || !in_array((int) $m['order_item_id'], $itemIds, true)) {
            continue;
        }
        $b = $tx->find('inventory_batches', ['batch_id' => $m['batch_id']]);
        if ($b && $b['expires_at'] > $now) {
            move_stock_tx($tx, (int) $m['batch_id'], 'RETURNED', -(int) $m['quantity_change'], $by, (int) $m['order_item_id'], $why);
        }
    }
    // ingredients the order used go back too (not for an ingredient deleted since)
    foreach ($tx->all('ingredient_movements') as $m) {
        if ($m['movement_type'] === 'USED' && in_array((int) $m['order_item_id'], $itemIds, true)) {
            $ing = $tx->find('ingredients', ['ingredient_id' => $m['ingredient_id']]);
            if ($ing && !is_deleted($ing)) {
                move_ingredient_tx($tx, (int) $m['ingredient_id'], 'RETURNED', -(float) $m['quantity_change'], $by, (int) $m['order_item_id'], $why);
            }
        }
    }
}

/** Take what an order line uses from each ingredient. Fails if someone else just took the last of one. */
function take_ingredients_tx(StoreTx $tx, array $need, int $orderItemId, ?int $by): void
{
    foreach ($need as $iid => $amt) {
        $ing = $tx->find('ingredients', ['ingredient_id' => $iid]);
        if (!$ing || is_removed($ing) || $amt <= 0) {
            continue;
        }
        if ((float) $ing['stock_on_hand'] + 0.001 < $amt) {
            fail('Someone just ordered the last of the ' . mb_strtolower($ing['ingredient_name']) . '. Check your cart and try again.');
        }
        move_ingredient_tx($tx, (int) $iid, 'USED', -$amt, $by, $orderItemId);
    }
}

/** Change an ingredient's stock and log it, with the running balance. Never below zero. */
function move_ingredient_tx(StoreTx $tx, int $ingredientId, string $type, float $change, ?int $by, ?int $orderItemId = null, ?string $remarks = null): array
{
    $ing = $tx->find('ingredients', ['ingredient_id' => $ingredientId]);
    $change = round($change, 2);
    $new = round((float) $ing['stock_on_hand'] + $change, 2);
    if ($new < 0) {
        fail("There's only " . ingredient_amount((float) $ing['stock_on_hand'], $ing['unit']) . " of {$ing['ingredient_name']} left.");
    }
    $tx->update('ingredients', ['ingredient_id' => $ingredientId], ['stock_on_hand' => $new, 'updated_at' => now()]);
    $tx->insert('ingredient_movements', ['ingredient_id' => $ingredientId, 'movement_type' => $type, 'quantity_change' => $change,
        'stock_after' => $new, 'order_item_id' => $orderItemId, 'performed_by' => $by, 'remarks' => $remarks, 'moved_at' => now()]);
    return $ing + ['new' => $new];
}

function next_order_number(StoreTx $tx): string
{
    $prefix = setting('order_prefix', 'PSN') . '-' . date('ymd') . '-';
    $n = 0;
    foreach ($tx->all('orders') as $o) {
        if (str_starts_with($o['order_number'], $prefix)) {
            $n = max($n, (int) substr($o['order_number'], strlen($prefix)));
        }
    }
    return $prefix . str_pad((string) ($n + 1), 4, '0', STR_PAD_LEFT);
}

// ───────────────────────────── placing orders ─────────────────────────────

/**
 * Validate the wizard's details step. Returns [first, last, phone, type, delivery|null, fee].
 * delivery: area MAP (pin in Pampanga) or LRN (room + department).
 */
function check_order_details(array $in, float $subtotal): array
{
    $first = clean_name($in['first_name'] ?? '', 'first name');
    $last = clean_name($in['last_name'] ?? '', 'last name');
    $phone = clean_phone($in['contact_number'] ?? '');
    $type = $in['order_type'] ?? '';
    if (!in_array($type, ['DINE_IN', 'PICKUP', 'DELIVERY'], true)) {
        fail('Choose dine in, pick up or delivery.');
    }
    $delivery = null;
    $fee = 0.0;
    if ($type === 'DELIVERY') {
        $d = (array) ($in['delivery'] ?? []);
        $area = $d['area'] ?? '';
        if ($area === 'LRN') {
            if (!(int) setting('delivery_lrn_enabled', 1)) {
                fail('Delivery inside La Rose Noire is paused right now.');
            }
            $room = room_full((int) ($d['room_id'] ?? 0));
            if (!$room || is_removed($room)) {
                fail('Choose the building and room inside La Rose Noire.');
            }
            $dept = clean_text($d['department'] ?? '', 100);
            if ($dept !== '' && !preg_match('/\p{L}/u', $dept)) {
                fail('Type the department name, like Finance or IT.');
            }
            if ($dept === '') {
                fail('Type your department so the runner knows who to look for.');
            }
            $delivery = ['delivery_area' => 'LRN', 'room_id' => (int) $room['room_id'], 'department' => $dept,
                'address_text' => $room['building']['building_name'] . ', ' . $room['room_name'] . ' (' . $room['floor_label'] . ')',
                'city' => null, 'latitude' => null, 'longitude' => null, 'landmark' => clean_text($d['landmark'] ?? '', 255) ?: null];
            $fee = (float) setting('delivery_fee_lrn', 0);
        } elseif ($area === 'MAP') {
            if (!(int) setting('delivery_outside_enabled', 1)) {
                fail('Deliveries outside La Rose Noire are paused right now.');
            }
            $lat = (float) ($d['latitude'] ?? 0);
            $lng = (float) ($d['longitude'] ?? 0);
            $city = clean_text($d['city'] ?? '', 40);
            $places = pampanga_places();
            if (!$lat || !$lng) {
                fail('Pin your delivery spot on the map.');
            }
            if (($city !== '' && !isset($places[$city])) || !in_pampanga_box($lat, $lng)) {
                fail('We only deliver within Pampanga. Move the pin inside Pampanga or choose pickup.');
            }
            $addr = clean_text($d['address'] ?? '', 255);
            if ($addr === '') {
                fail('Type the house number and street so the runner can find you.');
            }
            if (mb_strlen($addr) < 5 || !preg_match('/\p{L}/u', $addr)) {
                fail('Type the full address: house number, street and barangay.');
            }
            $min = (float) setting('delivery_min_outside', 0);
            if ($subtotal < $min) {
                fail('Deliveries outside La Rose Noire start at ' . money_short($min) . '. Add a little more or choose pickup.');
            }
            $delivery = ['delivery_area' => 'MAP', 'room_id' => null, 'department' => null, 'address_text' => $addr,
                'city' => $city ?: null, 'latitude' => round($lat, 6), 'longitude' => round($lng, 6),
                'landmark' => clean_text($d['landmark'] ?? '', 255) ?: null];
            $fee = (float) setting('delivery_fee_outside', 0);
        } else {
            fail('Choose where to deliver: a pin on the map or a room inside La Rose Noire.');
        }
    }
    return [$first, $last, $phone, $type, $delivery, round($fee, 2)];
}

/**
 * Place an order from the customer wizard (channel ONLINE) or the staff POS (WALK_IN / PHONE).
 * Online + PayMongo waits in Awaiting payment (stock is held) until PayMongo confirms.
 */
function place_order(array $actor, array $in, string $channel): array
{
    $lines = price_cart((array) ($in['items'] ?? []));
    $subtotal = round(array_sum(array_column($lines, 'total')), 2);
    [$first, $last, $phone, $type, $delivery, $fee] = check_order_details($in, $subtotal);
    $method = $in['payment_method'] ?? '';
    $isPos = $channel !== 'ONLINE';
    if ($isPos) {
        if (!in_array($channel, ['WALK_IN', 'PHONE'], true)) {
            fail('Choose walk-in or phone order.');
        }
        if (!in_array($method, ['CASH', 'PAY_LATER', 'PAYMONGO'], true)) {
            fail('Choose how the customer pays.');
        }
    } elseif (!in_array($method, ['CASH', 'PAYMONGO'], true)) {
        fail('Choose cash or online payment.');
    }
    if ($method === 'PAYMONGO' && !(int) setting('online_payment_enabled', 1)) {
        fail('Online payment is paused right now. Choose cash.');
    }
    $total = round($subtotal + $fee, 2);
    $tendered = null;
    if ($isPos && $method === 'CASH') {
        $tendered = round((float) ($in['amount_tendered'] ?? 0), 2);
        if ($tendered < $total) {
            fail('The cash received is less than the total of ' . money($total) . '.');
        }
    }
    $notes = clean_text($in['customer_notes'] ?? '', 500) ?: null;

    return Store::transaction(function (StoreTx $tx) use ($actor, $channel, $isPos, $lines, $subtotal, $fee, $total, $first, $last, $phone, $type, $delivery, $method, $tendered, $notes) {
        $now = now();
        // PayMongo waits for confirmation on both sides: online checkout, or the QR Ph code shown at the POS
        $awaiting = $method === 'PAYMONGO';
        $statusCode = $awaiting ? 'AWAITING_PAYMENT' : 'PLACED';
        $order = $tx->insert('orders', [
            'order_number' => next_order_number($tx), 'customer_id' => $isPos ? null : $actor['user_id'], 'order_channel' => $channel,
            'order_type' => $type, 'status_id' => status_id($statusCode), 'customer_first_name' => $first, 'customer_last_name' => $last,
            'contact_number' => $phone, 'payment_status' => $awaiting ? 'PENDING' : 'UNPAID', 'subtotal' => $subtotal,
            'delivery_fee' => $fee, 'total_amount' => $total, 'customer_notes' => $notes, 'taken_by' => $isPos ? $actor['user_id'] : null,
            'placed_at' => $awaiting ? null : $now, 'created_at' => $now,
        ]);
        $oid = (int) $order['order_id'];
        $frozenTotal = 0;
        foreach ($lines as $l) {
            $it = $tx->insert('order_items', [
                'order_id' => $oid, 'product_id' => $l['product']['product_id'], 'size_id' => $l['size']['size_id'] ?? null,
                'product_name' => $l['product']['product_name'], 'size_name' => $l['size']['size_name'] ?? null,
                'unit_price' => $l['unit'], 'quantity' => $l['qty'], 'line_total' => $l['total'], 'from_frozen_qty' => 0,
                'special_instructions' => $l['note'],
            ]);
            foreach ($l['addons'] as $a) {
                $tx->insert('order_item_addons', ['order_item_id' => $it['order_item_id'], 'addon_id' => $a['addon_id'],
                    'addon_name' => $a['addon_name'], 'addon_price' => $a['price']]);
            }
            if ($l['product']['stock_mode'] === 'BATCHES') {
                $frozen = take_stock_tx($tx, (int) $l['product']['product_id'], $l['qty'], (int) $it['order_item_id'], $isPos ? (int) $actor['user_id'] : null);
                if ($frozen) {
                    $tx->update('order_items', ['order_item_id' => $it['order_item_id']], ['from_frozen_qty' => $frozen]);
                    $frozenTotal += $frozen;
                }
            } elseif (!empty($l['ingredients'])) {
                take_ingredients_tx($tx, $l['ingredients'], (int) $it['order_item_id'], $isPos ? (int) $actor['user_id'] : null);
            }
        }
        if ($delivery) {
            $tx->insert('order_deliveries', $delivery + ['order_id' => $oid]);
        }
        $pay = $tx->insert('payments', [
            'order_id' => $oid, 'payment_method' => $method === 'PAY_LATER' ? 'CASH' : $method,
            'payment_channel' => $method === 'PAYMONGO' ? ($isPos ? 'qrph' : null) : null, 'amount' => $total,
            'payment_status' => 'PENDING', 'created_at' => $now,
        ]);
        $checkoutUrl = null;
        if ($awaiting) {
            $session = 'cs_' . bin2hex(random_bytes(12));
            $checkoutUrl = paymongo_checkout_url($session, $order);
            $tx->update('payments', ['payment_id' => $pay['payment_id']], ['paymongo_checkout_session_id' => $session, 'checkout_url' => $checkoutUrl]);
            $tx->insert('order_status_history', ['order_id' => $oid, 'status_id' => status_id('AWAITING_PAYMENT'), 'changed_by' => $actor['user_id'],
                'remarks' => $isPos ? 'QR Ph code shown at the counter' : 'Waiting for PayMongo', 'changed_at' => $now]);
        } else {
            if ($isPos && $method === 'CASH') {
                $tx->update('payments', ['payment_id' => $pay['payment_id']], [
                    'payment_status' => 'PAID', 'paid_at' => $now, 'updated_at' => $now,
                    'amount_tendered' => $tendered, 'change_given' => round($tendered - $total, 2), 'received_by' => $actor['user_id'],
                ]);
                $tx->update('orders', ['order_id' => $oid], ['payment_status' => 'PAID']);
            }
            $tx->insert('order_status_history', ['order_id' => $oid, 'status_id' => status_id('PLACED'), 'changed_by' => $actor['user_id'],
                'remarks' => $isPos ? ($channel === 'PHONE' ? 'Phone order' : 'Rung up at the POS') : null, 'changed_at' => $now]);
            if (!$isPos) {
                notify_tx($tx, (int) $actor['user_id'], $oid, 'Order placed', "We got {$order['order_number']}. The scholars will start on it soon.");
            }
        }
        if ($isPos) {
            audit_tx($tx, 'CREATE', 'POS', 'orders', $oid, ($channel === 'PHONE' ? 'Phone' : 'Walk-in') . " order {$order['order_number']} rung up: " . money($total));
        }
        return ['order_id' => $oid, 'order_number' => $order['order_number'], 'total' => $total, 'checkout_url' => $isPos ? null : $checkoutUrl,
            'qr_url' => $isPos ? $checkoutUrl : null,
            'change' => $tendered !== null ? round($tendered - $total, 2) : null, 'from_frozen' => $frozenTotal,
            'status' => $statusCode];
    });
}

/**
 * Where the customer pays. With real keys this would be the checkout_url returned by
 * POST https://api.paymongo.com/v1/checkout_sessions; the mock uses a local stand-in page.
 */
function paymongo_checkout_url(string $session, array $order): string
{
    return url('pages/customer/pay.php?session=' . urlencode($session));
}

/**
 * PayMongo's answer for a checkout session (from the webhook, or the mock pay page).
 * Paid: the payment is recorded and the order becomes Order placed. Failed: the order keeps waiting.
 */
function confirm_paymongo(string $session, bool $paid, string $channel = 'gcash', ?string $failure = null): array
{
    return Store::transaction(function (StoreTx $tx) use ($session, $paid, $channel, $failure) {
        $pay = $tx->find('payments', ['paymongo_checkout_session_id' => $session]);
        if (!$pay) {
            fail('That payment session was not found.');
        }
        $order = $tx->find('orders', ['order_id' => $pay['order_id']]);
        if ($pay['payment_status'] === 'PAID') {
            return ['order_id' => (int) $order['order_id'], 'already' => true];
        }
        if (status_code((int) $order['status_id']) !== 'AWAITING_PAYMENT') {
            fail('This order is no longer waiting for payment.');
        }
        $now = now();
        if (!$paid) {
            $tx->update('payments', ['payment_id' => $pay['payment_id']], ['payment_status' => 'FAILED', 'failure_reason' => $failure ?: 'Payment was declined', 'updated_at' => $now]);
            $tx->update('orders', ['order_id' => $order['order_id']], ['payment_status' => 'FAILED', 'updated_at' => $now]);
            audit_tx($tx, 'PAYMENT', 'Orders', 'payments', $pay['payment_id'], "PayMongo payment failed for {$order['order_number']}", null, ['reason' => $failure], null);
            return ['order_id' => (int) $order['order_id'], 'paid' => false];
        }
        $tx->update('payments', ['payment_id' => $pay['payment_id']], ['payment_status' => 'PAID', 'payment_channel' => $channel,
            'paymongo_payment_id' => 'pay_' . bin2hex(random_bytes(10)), 'paid_at' => $now, 'updated_at' => $now]);
        $tx->update('orders', ['order_id' => $order['order_id']], ['payment_status' => 'PAID', 'status_id' => status_id('PLACED'), 'placed_at' => $now, 'updated_at' => $now]);
        $tx->insert('order_status_history', ['order_id' => $order['order_id'], 'status_id' => status_id('PLACED'), 'changed_by' => null,
            'remarks' => 'PayMongo confirmed the payment', 'changed_at' => $now]);
        if ($order['customer_id']) {
            notify_tx($tx, (int) $order['customer_id'], (int) $order['order_id'], 'Payment received', "PayMongo confirmed your payment. {$order['order_number']} is placed.");
        }
        audit_tx($tx, 'PAYMENT', 'Orders', 'payments', $pay['payment_id'], 'PayMongo payment of ' . money($pay['amount']) . " received for {$order['order_number']}", null, null, null);
        return ['order_id' => (int) $order['order_id'], 'paid' => true];
    });
}

/** Start a new PayMongo attempt for an order that is still waiting for payment. */
function retry_payment(array $me, int $orderId): string
{
    return Store::transaction(function (StoreTx $tx) use ($me, $orderId) {
        $o = $tx->find('orders', ['order_id' => $orderId]);
        if (!$o || (int) $o['customer_id'] !== (int) $me['user_id']) {
            fail('That order was not found.');
        }
        if (status_code((int) $o['status_id']) !== 'AWAITING_PAYMENT') {
            fail('This order is not waiting for payment.');
        }
        $session = 'cs_' . bin2hex(random_bytes(12));
        $urlTo = paymongo_checkout_url($session, $o);
        $tx->update('payments', fn ($p) => (int) $p['order_id'] === $orderId && $p['payment_status'] === 'PENDING', ['payment_status' => 'EXPIRED', 'updated_at' => now()]);
        $tx->insert('payments', ['order_id' => $orderId, 'payment_method' => 'PAYMONGO', 'amount' => $o['total_amount'], 'payment_status' => 'PENDING',
            'paymongo_checkout_session_id' => $session, 'checkout_url' => $urlTo, 'created_at' => now()]);
        $tx->update('orders', ['order_id' => $orderId], ['payment_status' => 'PENDING']);
        audit_tx($tx, 'PAYMENT', 'Orders', 'payments', $orderId, "Started a new online payment for {$o['order_number']} (the earlier attempt expired)",
            ['payment_status' => $o['payment_status']], ['payment_status' => 'PENDING']);
        return $urlTo;
    });
}

// ───────────────────────────── moving orders along ─────────────────────────────

const NEXT_STATUS = ['PLACED' => 'PREPARING', 'PREPARING' => 'READY', 'READY' => 'COMPLETED'];

/**
 * Move an order one step along. When a delivery goes out, $runnerId is the staff member taking it
 * (the person pressing the button when not given); the customer sees their name.
 */
function advance_order(array $staff, int $orderId, ?int $runnerId = null): array
{
    if ($runnerId && !in_array($runnerId, array_map(fn ($s) => (int) $s['user_id'], staff_members()), true)) {
        fail('Choose a staff member to take the delivery.');
    }
    $result = Store::transaction(function (StoreTx $tx) use ($staff, $orderId, $runnerId) {
        $o = $tx->find('orders', ['order_id' => $orderId]);
        if (!$o) {
            fail('That order was not found.');
        }
        $code = status_code((int) $o['status_id']);
        $next = NEXT_STATUS[$code] ?? null;
        if (!$next) {
            fail('This order has no next step.');
        }
        $now = now();
        $changes = ['status_id' => status_id($next), 'updated_at' => $now];
        $remark = null;
        $runnerName = null;
        if ($next === 'READY') {
            $remark = ready_label($o['order_type']);
            if ($o['order_type'] === 'DELIVERY') {
                $runner = $runnerId ?: (int) $staff['user_id'];
                $runnerName = user_name($runner);
                $tx->update('order_deliveries', ['order_id' => $orderId], ['runner_id' => $runner, 'dispatched_at' => $now]);
                $remark .= ' with ' . $runnerName;
            }
        }
        if ($next === 'COMPLETED') {
            $changes['completed_at'] = $now;
            $remark = ['DELIVERY' => 'Delivered', 'PICKUP' => 'Picked up', 'DINE_IN' => 'Served'][$o['order_type']];
            if ($o['order_type'] === 'DELIVERY') {
                $tx->update('order_deliveries', ['order_id' => $orderId], ['delivered_at' => $now]);
            }
            if ($o['payment_status'] !== 'PAID') {
                // cash on pickup or delivery is collected when the order is handed over
                $tx->update('payments', fn ($p) => (int) $p['order_id'] === $orderId && $p['payment_status'] === 'PENDING' && $p['payment_method'] === 'CASH',
                    ['payment_status' => 'PAID', 'paid_at' => $now, 'updated_at' => $now, 'received_by' => $staff['user_id']]);
                $changes['payment_status'] = 'PAID';
            }
        }
        $tx->update('orders', ['order_id' => $orderId], $changes);
        $tx->insert('order_status_history', ['order_id' => $orderId, 'status_id' => status_id($next), 'changed_by' => $staff['user_id'], 'remarks' => $remark, 'changed_at' => $now]);
        if ($o['customer_id']) {
            $titles = ['PREPARING' => ['Preparing your order', "{$o['order_number']} is being prepared."],
                'READY' => [ready_label($o['order_type']), $o['order_type'] === 'DELIVERY' ? "{$o['order_number']} is on its way with " . first_word((string) $runnerName) . '.'
                    : "{$o['order_number']} is ready at the counter."],
                'COMPLETED' => ['Order complete', "Enjoy! You can rate {$o['order_number']} now."]];
            notify_tx($tx, (int) $o['customer_id'], $orderId, $titles[$next][0], $titles[$next][1]);
        }
        audit_tx($tx, 'STATUS_CHANGE', 'Orders', 'orders', $orderId, "{$o['order_number']} moved to " . ($next === 'READY' ? ready_label($o['order_type']) : (statuses_by_id()[status_id($next)]['status_name'])));
        return ['status' => $next, 'order_number' => $o['order_number']];
    });
    if ($result['status'] === 'COMPLETED') {
        // the final receipt goes to the customer's e-mail (after saving, so a slow or failed e-mail never undoes the step)
        require_once ROOT_PATH . '/includes/mailer.php';
        $mail = email_receipt($orderId);
        $result['receipt_email'] = $mail;
        if ($mail['sent'] || !empty($mail['failed'])) {
            Store::transaction(fn (StoreTx $tx) => audit_tx($tx, 'UPDATE', 'Orders', 'orders', $orderId, $mail['sent']
                ? "E-mailed the receipt of {$result['order_number']} to {$mail['to']}"
                : "Could not e-mail the receipt of {$result['order_number']}: " . mb_substr($mail['why'], 0, 200)));
        }
    }
    return $result;
}

/** Customers can cancel while the order is placed or waiting for payment; staff until it is out or ready. */
function cancel_order(array $actor, int $orderId, string $side, string $reason): void
{
    $reason = clean_text($reason, 255);
    Store::transaction(function (StoreTx $tx) use ($actor, $orderId, $side, $reason) {
        $o = $tx->find('orders', ['order_id' => $orderId]);
        if (!$o) {
            fail('That order was not found.');
        }
        $code = status_code((int) $o['status_id']);
        if ($side === 'CUSTOMER') {
            if ((int) $o['customer_id'] !== (int) $actor['user_id']) {
                fail('That order was not found.');
            }
            if (!in_array($code, ['AWAITING_PAYMENT', 'PLACED'], true)) {
                fail('The scholars already started on this order, so it can\'t be cancelled here. Message the café in the chat.');
            }
        } else {
            if (!in_array($code, ['AWAITING_PAYMENT', 'PLACED', 'PREPARING'], true)) {
                fail('Only orders that are placed or being prepared can be cancelled.');
            }
            if ($reason === '') {
                fail('Type the reason for cancelling. The customer will see it.');
            }
        }
        $now = now();
        return_stock_tx($tx, $orderId, (int) $actor['user_id'], 'Order cancelled');
        $pays = $tx->where('payments', ['order_id' => $orderId]);
        $refund = false;
        foreach ($pays as $p) {
            if ($p['payment_status'] === 'PAID') {
                $tx->update('payments', ['payment_id' => $p['payment_id']], ['payment_status' => 'REFUNDED', 'updated_at' => $now]);
                $refund = true;
            } elseif ($p['payment_status'] === 'PENDING') {
                $tx->update('payments', ['payment_id' => $p['payment_id']], ['payment_status' => $p['payment_method'] === 'PAYMONGO' ? 'EXPIRED' : 'FAILED', 'failure_reason' => 'Order cancelled', 'updated_at' => $now]);
            }
        }
        $tx->update('orders', ['order_id' => $orderId], ['status_id' => status_id('CANCELLED'), 'cancelled_at' => $now, 'cancelled_by' => $actor['user_id'],
            'cancel_reason' => $reason ?: 'Cancelled by the customer', 'payment_status' => $refund ? 'REFUNDED' : $o['payment_status'], 'updated_at' => $now]);
        $tx->insert('order_status_history', ['order_id' => $orderId, 'status_id' => status_id('CANCELLED'), 'changed_by' => $actor['user_id'],
            'remarks' => $reason ?: 'Cancelled by the customer', 'changed_at' => $now]);
        if ($side === 'STAFF' && $o['customer_id']) {
            notify_tx($tx, (int) $o['customer_id'], $orderId, 'Order cancelled', "{$o['order_number']} was cancelled: {$reason}" . ($refund ? ' Your payment will be refunded.' : ''));
        }
        audit_tx($tx, 'STATUS_CHANGE', 'Orders', 'orders', $orderId, "{$o['order_number']} cancelled" . ($reason ? ": {$reason}" : ''));
    });
}

function rate_order(array $me, int $orderId, int $stars, string $comment, bool $showOnHome): void
{
    if ($stars < 1 || $stars > 5) {
        fail('Choose from 1 to 5 stars.');
    }
    $comment = clean_text($comment, 500);
    Store::transaction(function (StoreTx $tx) use ($me, $orderId, $stars, $comment, $showOnHome) {
        $o = $tx->find('orders', ['order_id' => $orderId]);
        if (!$o || (int) $o['customer_id'] !== (int) $me['user_id']) {
            fail('That order was not found.');
        }
        if (status_code((int) $o['status_id']) !== 'COMPLETED') {
            fail($tx->find('order_ratings', ['order_id' => $orderId]) ? 'You already rated this order.' : 'You can rate an order once it is complete.');
        }
        $now = now();
        $tx->insert('order_ratings', ['order_id' => $orderId, 'rating' => $stars, 'comment' => $comment ?: null, 'show_on_home' => $showOnHome ? 1 : 0, 'rated_at' => $now]);
        $tx->update('orders', ['order_id' => $orderId], ['status_id' => status_id('RATED'), 'updated_at' => $now]);
        $tx->insert('order_status_history', ['order_id' => $orderId, 'status_id' => status_id('RATED'), 'changed_by' => $me['user_id'], 'remarks' => "{$stars} stars", 'changed_at' => $now]);
        audit_tx($tx, 'STATUS_CHANGE', 'Orders', 'order_ratings', $orderId, "Rated {$o['order_number']} {$stars} star" . ($stars === 1 ? '' : 's') . ($showOnHome ? ' (may show on the home page)' : ''),
            null, ['rating' => $stars]);
    });
}

// ───────────────────────────── order chat ─────────────────────────────

/** Can this user use the chat of this order, and as which side? */
function chat_side(array $user, array $order): ?string
{
    if ((int) $order['customer_id'] === (int) $user['user_id'] && has_role('CUSTOMER', $user)) {
        return 'CUSTOMER';
    }
    if (has_role('STAFF', $user) || has_role('SUPERVISOR', $user)) {   // the order pages (board, history) belong to these
        return 'STAFF';
    }
    return null;
}

function chat_send(array $user, int $orderId, string $body): array
{
    $body = trim(preg_replace("/[ \t]+/", ' ', $body));
    if ($body === '') {
        fail('Type a message first.');
    }
    $body = mb_substr($body, 0, 1000);
    return Store::transaction(function (StoreTx $tx) use ($user, $orderId, $body) {
        $o = $tx->find('orders', ['order_id' => $orderId]);
        if (!$o || !$o['customer_id']) {
            fail('This order has no customer account to chat with.');
        }
        $side = chat_side($user, $o);
        if (!$side) {
            fail('That order was not found.');
        }
        $m = $tx->insert('order_messages', ['order_id' => $orderId, 'sender_id' => $user['user_id'], 'sender_side' => $side, 'body' => $body, 'sent_at' => now()]);
        mark_read_tx($tx, $orderId, (int) $user['user_id'], (int) $m['message_id']);
        if ($side === 'STAFF') {
            // one notification per unread burst, not per message
            $already = array_filter($tx->all('notifications'), fn ($n) => (int) $n['order_id'] === $orderId && (int) $n['user_id'] === (int) $o['customer_id'] && !(int) $n['is_read'] && str_starts_with($n['title'], 'New message'));
            if (!$already) {
                notify_tx($tx, (int) $o['customer_id'], $orderId, 'New message about ' . $o['order_number'], full_name($user) . ': ' . mb_substr($body, 0, 120));
            }
        }
        return ['message_id' => (int) $m['message_id']];
    });
}

function mark_read_tx(StoreTx $tx, int $orderId, int $userId, int $lastId): void
{
    $r = $tx->find('order_message_reads', ['order_id' => $orderId, 'user_id' => $userId]);
    if ($r) {
        if ((int) $r['last_read_message_id'] < $lastId) {
            $tx->update('order_message_reads', ['order_id' => $orderId, 'user_id' => $userId], ['last_read_message_id' => $lastId, 'read_at' => now()]);
        }
    } else {
        $tx->insert('order_message_reads', ['order_id' => $orderId, 'user_id' => $userId, 'last_read_message_id' => $lastId, 'read_at' => now()]);
    }
}

function chat_mark_read(array $user, int $orderId): void
{
    $msgs = rows_where('order_messages', 'order_id', $orderId);
    if (!$msgs) {
        return;
    }
    $last = max(array_map(fn ($m) => (int) $m['message_id'], $msgs));
    Store::transaction(function (StoreTx $tx) use ($user, $orderId, $last) {
        mark_read_tx($tx, $orderId, (int) $user['user_id'], $last);
        $tx->update('notifications', fn ($n) => (int) $n['order_id'] === $orderId && (int) $n['user_id'] === (int) $user['user_id'] && str_starts_with($n['title'], 'New message'), ['is_read' => 1]);
    });
}

// ───────────────────────────── inventory ─────────────────────────────

function batch_code(StoreTx $tx, array $product, string $when): string
{
    $prefix = 'BCH-' . date('ymd', strtotime($when)) . '-' . $product['sku'] . '-';
    $n = 0;
    foreach ($tx->all('inventory_batches') as $b) {
        if (str_starts_with($b['batch_code'], $prefix)) {
            $n = max($n, (int) substr($b['batch_code'], strlen($prefix)));
        }
    }
    return $prefix . ($n + 1);
}

/** Log a new batch: FROZEN (into the freezer) or READY (baked fresh). */
function add_batch(array $staff, array $in): array
{
    $p = row_by('products', 'product_id', (int) ($in['product_id'] ?? 0));
    if (!$p || is_removed($p) || $p['stock_mode'] !== 'BATCHES') {
        fail('Choose a product that is stocked in batches.');
    }
    $state = $in['batch_state'] ?? '';
    if (!in_array($state, ['FROZEN', 'READY'], true)) {
        fail('Choose frozen or ready.');
    }
    if ($state === 'FROZEN' && !$p['frozen_shelf_days']) {
        fail("{$p['product_name']} is not kept frozen. Log it as ready.");
    }
    $qty = (int) ($in['quantity'] ?? 0);
    if ($qty < 1 || $qty > 2000) {
        fail('Enter how many pieces, from 1 to 2000.');
    }
    $made = !empty($in['made_at']) ? date('Y-m-d H:i:s', strtotime($in['made_at'])) : now();
    if ($made > now()) {
        fail('The made time can\'t be in the future.');
    }
    $expires = !empty($in['expires_at']) ? date('Y-m-d H:i:s', strtotime($in['expires_at']))
        : ($state === 'FROZEN' ? date('Y-m-d H:i:s', strtotime("$made +{$p['frozen_shelf_days']} days")) : date('Y-m-d H:i:s', strtotime("$made +" . ((int) $p['ready_shelf_hours'] ?: 24) . ' hours')));
    if ($expires <= $made) {
        fail('The expiry must be after the made time.');
    }
    return Store::transaction(function (StoreTx $tx) use ($staff, $p, $state, $qty, $made, $expires, $in) {
        $b = $tx->insert('inventory_batches', ['batch_code' => batch_code($tx, $p, $made), 'product_id' => $p['product_id'], 'batch_state' => $state,
            'parent_batch_id' => null, 'quantity_made' => $qty, 'quantity_on_hand' => 0, 'made_at' => $made, 'expires_at' => $expires,
            'notes' => clean_text($in['notes'] ?? '', 255) ?: null, 'created_by' => $staff['user_id'], 'created_at' => now()]);
        move_stock_tx($tx, (int) $b['batch_id'], 'PRODUCED', $qty, (int) $staff['user_id'], null, $state === 'FROZEN' ? 'Into the freezer' : 'Baked fresh');
        audit_tx($tx, 'CREATE', 'Inventory', 'inventory_batches', $b['batch_id'], "Logged {$b['batch_code']}: {$qty} × {$p['product_name']} (" . strtolower($state) . ')');
        return ['batch_code' => $b['batch_code']];
    });
}

/** Bake pieces from a frozen batch: they move into a new READY batch linked to it. */
function bake_batch(array $staff, int $batchId, int $qty): array
{
    return Store::transaction(function (StoreTx $tx) use ($staff, $batchId, $qty) {
        $b = $tx->find('inventory_batches', ['batch_id' => $batchId]);
        if (!$b || is_removed($b) || $b['batch_state'] !== 'FROZEN') {
            fail('Choose a frozen batch to bake from.');
        }
        if ($b['expires_at'] <= now()) {
            fail('This frozen batch is past its freezer date. Record it as expired instead.');
        }
        if ($qty < 1 || $qty > (int) $b['quantity_on_hand']) {
            fail("Bake from 1 to {$b['quantity_on_hand']} pieces.");
        }
        $p = $tx->find('products', ['product_id' => $b['product_id']]);
        $now = now();
        move_stock_tx($tx, $batchId, 'BAKED_OUT', -$qty, (int) $staff['user_id'], null, 'Baked');
        $r = $tx->insert('inventory_batches', ['batch_code' => batch_code($tx, $p, $now), 'product_id' => $p['product_id'], 'batch_state' => 'READY',
            'parent_batch_id' => $batchId, 'quantity_made' => $qty, 'quantity_on_hand' => 0, 'made_at' => $now,
            'expires_at' => date('Y-m-d H:i:s', strtotime("$now +" . ((int) $p['ready_shelf_hours'] ?: 24) . ' hours')),
            'notes' => "Baked from {$b['batch_code']}", 'created_by' => $staff['user_id'], 'created_at' => $now]);
        move_stock_tx($tx, (int) $r['batch_id'], 'BAKED_IN', $qty, (int) $staff['user_id'], null, "From {$b['batch_code']}");
        audit_tx($tx, 'UPDATE', 'Inventory', 'inventory_batches', $r['batch_id'], "Baked {$qty} × {$p['product_name']} from {$b['batch_code']} into {$r['batch_code']}");
        return ['batch_code' => $r['batch_code']];
    });
}

/** Take pieces out as wasted (dropped, damaged) or expired. */
function write_off_batch(array $staff, int $batchId, int $qty, string $type, string $reason): void
{
    if (!in_array($type, ['WASTED', 'EXPIRED'], true)) {
        fail('Choose wasted or expired.');
    }
    $reason = clean_text($reason, 255);
    Store::transaction(function (StoreTx $tx) use ($staff, $batchId, $qty, $type, $reason) {
        $b = $tx->find('inventory_batches', ['batch_id' => $batchId]);
        if (!$b || is_removed($b)) {
            fail('That batch was not found.');
        }
        if ($qty < 1 || $qty > (int) $b['quantity_on_hand']) {
            fail("Enter from 1 to {$b['quantity_on_hand']} pieces.");
        }
        if ($type === 'EXPIRED' && $b['expires_at'] > now()) {
            fail('This batch has not expired yet. Record it as wasted if pieces were thrown out.');
        }
        move_stock_tx($tx, $batchId, $type, -$qty, (int) $staff['user_id'], null, $reason ?: ($type === 'EXPIRED' ? 'Past its date' : 'Thrown out'));
        audit_tx($tx, 'UPDATE', 'Inventory', 'inventory_batches', $batchId, "Recorded {$qty} pieces of {$b['batch_code']} as " . strtolower($type) . ($reason ? ": {$reason}" : ''));
    });
}

/** Correct a count after a physical check. */
function adjust_batch(array $staff, int $batchId, int $newQty, string $reason): void
{
    $reason = clean_text($reason, 255);
    if ($reason === '') {
        fail('Type why the count changed.');
    }
    Store::transaction(function (StoreTx $tx) use ($staff, $batchId, $newQty, $reason) {
        $b = $tx->find('inventory_batches', ['batch_id' => $batchId]);
        if (!$b || is_removed($b)) {
            fail('That batch was not found.');
        }
        if ($newQty < 0 || $newQty > 5000) {
            fail('Enter the counted pieces.');
        }
        $change = $newQty - (int) $b['quantity_on_hand'];
        if ($change === 0) {
            fail('The count is the same as the system.');
        }
        move_stock_tx($tx, $batchId, 'ADJUSTED', $change, (int) $staff['user_id'], null, $reason);
        audit_tx($tx, 'UPDATE', 'Inventory', 'inventory_batches', $batchId, "Adjusted {$b['batch_code']} from {$b['quantity_on_hand']} to {$newQty}: {$reason}");
    });
}

// ───────────────────────────── ingredients (Inventory → Ingredients) ─────────────────────────────
//
// Key ingredients of made-to-order items. Staff restock, count and write them off; orders use them up by the recipe
// (take_ingredients_tx) and cancelled orders give them back (return_stock_tx). Supervisors add and edit them.

const INGREDIENT_UNITS = ['g' => 'grams', 'ml' => 'millilitres', 'pcs' => 'pieces'];

/** Add (ingredient_id 0) or edit an ingredient: name, unit (only while new), low-stock level; a new one can start with stock. */
function save_ingredient(array $me, array $in): array
{
    $id = (int) ($in['ingredient_id'] ?? 0);
    $name = clean_text($in['ingredient_name'] ?? '', 60);
    if ($name === '') {
        fail('Name the ingredient, for example Fresh milk or 12 oz cups.');
    }
    foreach (kept_rows('ingredients') as $x) {
        if ((int) $x['ingredient_id'] !== $id && strcasecmp($x['ingredient_name'], $name) === 0) {
            fail('There is already an ingredient called ' . $x['ingredient_name'] . (is_archived($x) ? ' in Archive. Restore it there instead.' : '.'));
        }
    }
    $num = function ($k, string $what) use ($in): ?float {
        $v = $in[$k] ?? '';
        if ($v === '' || $v === null) {
            return null;
        }
        if (!is_numeric($v) || (float) $v < 0 || (float) $v > 10000000) {
            fail("Enter {$what} as a number from 0.");
        }
        return round((float) $v, 2);
    };
    $low = $num('low_stock_level', 'the low-stock level');
    $row = ['ingredient_name' => $name, 'low_stock_level' => $low];
    return Store::transaction(function (StoreTx $tx) use ($me, $id, $in, $row, $num, $name) {
        if ($id) {
            $old = $tx->find('ingredients', ['ingredient_id' => $id]);
            if (!$old || is_removed($old)) {
                fail('That ingredient was not found. It may have been archived or deleted.');
            }
            $tx->update('ingredients', ['ingredient_id' => $id], $row + ['updated_at' => now()]);
            [$o, $n] = diff_rows($old, $row);
            if ($o) {
                audit_tx($tx, 'UPDATE', 'Inventory', 'ingredients', $id, "Edited the ingredient {$name}", $o, $n);
            }
            return ['ingredient_id' => $id];
        }
        $unit = (string) ($in['unit'] ?? '');
        if (!isset(INGREDIENT_UNITS[$unit])) {
            fail('Choose how it is counted: grams, millilitres or pieces.');
        }
        $start = $num('stock_on_hand', 'the starting stock') ?? 0.0;
        $max = max(array_merge([0], array_map(fn ($x) => (int) $x['sort_order'], live($tx->all('ingredients')))));
        $ing = $tx->insert('ingredients', $row + ['unit' => $unit, 'stock_on_hand' => 0, 'sort_order' => $max + 1, 'created_at' => now(),
            'updated_at' => null, 'archived_at' => null, 'deleted_at' => null]);
        $id = (int) $ing['ingredient_id'];
        if ($start > 0) {
            move_ingredient_tx($tx, $id, 'RESTOCK', $start, (int) $me['user_id'], null, 'Starting stock');
        }
        audit_tx($tx, 'CREATE', 'Inventory', 'ingredients', $id, "Added the ingredient {$name}");
        return ['ingredient_id' => $id];
    });
}

/**
 * Change an ingredient's stock by hand. $kind: RESTOCK (add $qty), WASTED (take $qty, reason needed) or
 * ADJUSTED ($qty is the amount counted; the difference is logged, reason needed).
 */
function change_ingredient(array $me, int $id, string $kind, $qty, string $reason): array
{
    if (!is_numeric($qty) || (float) $qty < 0 || (float) $qty > 10000000) {
        fail('Enter the amount as a number from 0.');
    }
    $qty = round((float) $qty, 2);
    $reason = clean_text($reason, 255);
    if ($kind !== 'RESTOCK' && $reason === '') {
        fail($kind === 'WASTED' ? 'Say why it was thrown away, for example spilled or went sour.' : 'Say why the count is different, for example counted at closing.');
    }
    return Store::transaction(function (StoreTx $tx) use ($me, $id, $kind, $qty, $reason) {
        $ing = $tx->find('ingredients', ['ingredient_id' => $id]);
        if (!$ing || is_removed($ing)) {
            fail('That ingredient was not found. It may have been archived or deleted.');
        }
        $have = (float) $ing['stock_on_hand'];
        $change = match ($kind) {
            'RESTOCK' => $qty,
            'WASTED' => -$qty,
            'ADJUSTED' => round($qty - $have, 2),
            default => fail('Unknown change.'),
        };
        if ($kind !== 'ADJUSTED' && $qty <= 0) {
            fail('Enter an amount above 0.');
        }
        if ($kind === 'WASTED' && $qty > $have + 0.001) {
            fail("There's only " . ingredient_amount($have, $ing['unit']) . " of {$ing['ingredient_name']} to write off.");
        }
        if (abs($change) < 0.005) {
            fail('That is already the amount on hand.');
        }
        $r = move_ingredient_tx($tx, $id, $kind, $change, (int) $me['user_id'], null, $reason ?: null);
        return ['name' => $ing['ingredient_name'], 'stock' => $r['new'], 'text' => ingredient_amount($r['new'], $ing['unit'])];
    });
}

/**
 * Ingredients for Inventory → Ingredients, in order: stock, low flag, and the made-to-order items each one limits,
 * with how many servings of each are left.
 */
function ingredients_overview(): array
{
    $uses = [];
    $cat = catalog();
    foreach (recipes_by_product() as $pid => $lines) {
        if (!isset($cat[$pid])) {
            continue;
        }
        foreach ($lines as $l) {
            $uses[(int) $l['ingredient_id']][$pid] = $cat[$pid]['product_name'];
        }
    }
    foreach ($cat as $p) {
        foreach ($p['addon_groups'] as $g) {
            foreach ($g['options'] as $a) {
                if (!empty($a['ingredient_id'])) {
                    $uses[(int) $a['ingredient_id']]['a' . $a['addon_id']] = $a['addon_name'] . ' (choice)';
                }
            }
        }
    }
    return array_map(function ($i) use ($uses) {
        $stock = (float) $i['stock_on_hand'];
        $low = $i['low_stock_level'] !== null ? (float) $i['low_stock_level'] : null;
        return ['id' => (int) $i['ingredient_id'], 'name' => $i['ingredient_name'], 'unit' => $i['unit'], 'stock' => $stock,
            'stock_text' => ingredient_amount($stock, $i['unit']), 'low' => $low, 'low_text' => $low !== null ? ingredient_amount($low, $i['unit']) : null,
            'state' => $stock <= 0 ? 'OUT' : ($low !== null && $stock < $low ? 'LOW' : 'OK'), 'used_by' => array_values($uses[(int) $i['ingredient_id']] ?? []),
            'updated_at' => $i['updated_at']];
    }, array_values(ingredients_live()));
}

/** Latest ingredient movements, newest first, with names. */
function ingredient_movements_recent(int $limit = 200): array
{
    $ings = index_by(rows('ingredients'), 'ingredient_id');
    $items = index_by(rows('order_items'), 'order_item_id');
    $orders = index_by(rows('orders'), 'order_id');
    $rows = rows('ingredient_movements');
    usort($rows, fn ($a, $b) => (int) $b['ingredient_movement_id'] <=> (int) $a['ingredient_movement_id']);
    return array_map(function ($m) use ($ings, $items, $orders) {
        $ing = $ings[$m['ingredient_id']] ?? ['ingredient_name' => '?', 'unit' => ''];
        $it = $m['order_item_id'] ? ($items[$m['order_item_id']] ?? null) : null;
        return $m + ['ingredient_name' => $ing['ingredient_name'], 'unit' => $ing['unit'], 'by' => $m['performed_by'] ? user_name((int) $m['performed_by']) : 'Order',
            'order_id' => $it ? (int) $it['order_id'] : null, 'order_number' => $it ? ($orders[$it['order_id']]['order_number'] ?? '') : null,
            'product_name' => $it['product_name'] ?? null];
    }, array_slice($rows, 0, $limit));
}

// ───────────────────────────── archive, restore, delete ─────────────────────────────
//
// Two ways to take something away, and nothing ever leaves the database:
//   Archive  sets archived_at: hidden everywhere, and it can be restored from the Archive page (see archive_role()).
//   Delete   sets deleted_at: hidden for good (also from Archive); the row stays as a record.
// The tables below have both. [primary key, name column, module, what it is, Archive page group]

const ARCHIVABLE = [
    'categories' => ['category_id', 'category_name', 'Menu', 'category', 'Menu'],
    'products' => ['product_id', 'product_name', 'Menu', 'product', 'Menu'],
    'addon_groups' => ['addon_group_id', 'group_name', 'Menu', 'add-on group', 'Menu'],
    'users' => ['user_id', 'email', 'Users', 'account', 'Accounts'],
    'site_sections' => ['section_id', 'section_type', 'Home page', 'home page section', 'Home page'],
    'carousel_slides' => ['slide_id', 'heading', 'Home page', 'carousel slide', 'Home page'],
    'site_events' => ['event_id', 'title', 'Home page', 'event', 'Home page'],
    'gallery_photos' => ['photo_id', 'caption', 'Home page', 'gallery photo', 'Home page'],
    'stations' => ['station_id', 'station_name', 'Schedule', 'station', 'Schedule'],
    'ingredients' => ['ingredient_id', 'ingredient_name', 'Inventory', 'ingredient', 'Inventory'],
    'inventory_batches' => ['batch_id', 'batch_code', 'Inventory', 'batch', null],   // deleted only, never archived
];

/**
 * Who may archive, restore and delete a table's rows (and see them on the Archive page): accounts and stations
 * belong to the Admin's pages (Manage Users, Manage stations); everything else to the Supervisor's (Manage Menu,
 * Manage Home Page).
 */
function archive_role(string $table): string
{
    return in_array($table, ['users', 'stations'], true) ? 'ADMIN' : 'SUPERVISOR';
}

/** What to call a row in messages: "Butter croissant", "the Gallery section", "Andrea Cruz". */
function archive_name(string $table, array $r): string
{
    [, $nameCol] = ARCHIVABLE[$table];
    return match ($table) {
        'users' => full_name($r),
        'site_sections' => 'the ' . (section_types()[$r['section_type']]['label'] ?? $r['section_type']) . ' section',
        'carousel_slides' => $r['heading'] ? 'the slide “' . $r['heading'] . '”' : 'a carousel slide',
        'gallery_photos' => $r['caption'] ? 'the photo “' . $r['caption'] . '”' : 'a gallery photo',
        default => (string) ($r[$nameCol] ?: '#' . $r[ARCHIVABLE[$table][0]]),
    };
}

/** The last active admin can't be archived or deleted, and no one can archive or delete their own account. */
function guard_account_tx(StoreTx $tx, array $me, int $id): void
{
    if ($id === (int) $me['user_id']) {
        fail('You can\'t archive or delete your own account.');
    }
    $admins = 0;
    foreach ($tx->all('user_roles') as $l) {
        if ((int) $l['role_id'] === role_id_of('ADMIN') && !is_removed($l) && (int) $l['user_id'] !== $id) {
            $x = $tx->find('users', ['user_id' => $l['user_id']]);
            if ($x && $x['account_status'] === 'ACTIVE' && !is_removed($x)) {
                $admins++;
            }
        }
    }
    if ($admins < 1) {
        fail('Passion needs at least one active admin.');
    }
}

/** The schedule needs at least one station in use, so the last one can't be archived or deleted. */
function guard_station_tx(StoreTx $tx, int $id): void
{
    foreach ($tx->all('stations') as $s) {
        if ((int) $s['station_id'] !== $id && !is_removed($s)) {
            return;
        }
    }
    fail('The schedule needs at least one station. Add another station first.');
}

/**
 * Archive (true) or restore (false) a row. Archived rows are hidden and listed in Manage → Archive.
 * Returns the row's name for the message.
 */
function set_archived(string $table, int $id, bool $archive, ?array $me = null): string
{
    $def = ARCHIVABLE[$table] ?? null;
    if (!$def || ($archive && $def[4] === null)) {
        fail('That can\'t be archived. Delete it instead.');
    }
    [$pk, , $module, $what] = $def;
    return Store::transaction(function (StoreTx $tx) use ($table, $id, $archive, $pk, $module, $what, $me) {
        $r = $tx->find($table, [$pk => $id]);
        if (!$r || is_deleted($r)) {
            fail("That {$what} was not found.");
        }
        $name = archive_name($table, $r);
        if ($archive === !empty($r['archived_at'])) {
            return $name;
        }
        $changes = ['archived_at' => $archive ? now() : null];
        if ($archive && $table === 'users') {
            guard_account_tx($tx, $me ?? [], $id);
        }
        if ($archive && $table === 'stations') {
            guard_station_tx($tx, $id);
        }
        if (!$archive) {
            // restoring: whatever it belongs to has to be in use, and it goes to the end of its list
            if ($table === 'products') {
                $cat = $tx->find('categories', ['category_id' => $r['category_id']]);
                if (!$cat || is_deleted($cat)) {
                    fail("{$name}'s category was deleted. Edit the product's category after restoring isn't possible, so add the product again instead.");
                }
                if (is_removed($cat)) {
                    fail("{$name} is in the archived category {$cat['category_name']}. Restore the category first.");
                }
            }
            $orderCol = ['categories' => 'display_order', 'site_sections' => 'display_order', 'carousel_slides' => 'display_order',
                'gallery_photos' => 'display_order', 'addon_groups' => 'sort_order', 'stations' => 'sort_order', 'ingredients' => 'sort_order'][$table] ?? null;
            if ($orderCol) {
                $changes[$orderCol] = 1 + max(array_merge([0], array_map(fn ($x) => is_removed($x) ? 0 : (int) $x[$orderCol], $tx->all($table))));
            }
        }
        $tx->update($table, [$pk => $id], $changes);
        audit_tx($tx, $archive ? 'ARCHIVE' : 'RESTORE', $module, $table, $id, ($archive ? 'Archived ' : 'Restored ') . $name
            . ($archive ? ' (it can be restored from Archive)' : ' from Archive'),
            ['archived_at' => $r['archived_at']], ['archived_at' => $changes['archived_at']]);
        if ($archive && $table === 'products') {
            stop_featuring_tx($tx, $id);
        }
        if ($table === 'stations') {
            // the rotation changed: plan the Automatic days from today on again
            refresh_auto_days_after($tx, $me, date('Y-m-d', strtotime(today() . ' -1 day')));
        }
        return $name;
    });
}

/** Delete a row for good (deleted_at). It can be in use or archived. Returns the row's name. */
function delete_row(string $table, int $id, ?array $me = null): string
{
    $def = ARCHIVABLE[$table] ?? null;
    if (!$def) {
        fail('That can\'t be deleted here.');
    }
    [$pk, , $module, $what] = $def;
    return Store::transaction(function (StoreTx $tx) use ($table, $id, $pk, $module, $what, $me) {
        $r = $tx->find($table, [$pk => $id]);
        if (!$r || is_deleted($r)) {
            fail("That {$what} was not found.");
        }
        $name = archive_name($table, $r);
        if ($table === 'users') {
            guard_account_tx($tx, $me ?? [], $id);
        }
        if ($table === 'stations' && !is_removed($r)) {
            guard_station_tx($tx, $id);
        }
        $now = now();
        $tx->update($table, [$pk => $id], ['deleted_at' => $now]);
        $extra = '';
        if ($table === 'products') {
            stop_featuring_tx($tx, $id);
        } elseif ($table === 'categories') {
            // its products can never come back without the category, so they are deleted with it
            $n = 0;
            foreach ($tx->where('products', ['category_id' => $id]) as $p) {
                if (!is_deleted($p)) {
                    $tx->update('products', ['product_id' => $p['product_id']], ['deleted_at' => $now]);
                    stop_featuring_tx($tx, (int) $p['product_id']);
                    $n++;
                }
            }
            $extra = $n ? " and its {$n} product" . ($n === 1 ? '' : 's') : '';
        } elseif ($table === 'addon_groups') {
            $tx->update('product_addon_groups', fn ($l) => (int) $l['addon_group_id'] === $id && !is_removed($l), ['archived_at' => $now]);
            $extra = ' (taken off every product; past orders keep their add-ons)';
        } elseif ($table === 'stations') {
            $extra = ' (past shifts keep it)';
            refresh_auto_days_after($tx, $me, date('Y-m-d', strtotime(today() . ' -1 day')));
        }
        audit_tx($tx, 'DELETE', $module, $table, $id, "Deleted {$name}{$extra}", ['deleted_at' => null], ['deleted_at' => $now]);
        return $name;
    });
}

function stop_featuring_tx(StoreTx $tx, int $productId): void
{
    foreach ($tx->where('featured_items', ['product_id' => $productId]) as $f) {
        if (!is_removed($f)) {
            $tx->update('featured_items', ['featured_id' => $f['featured_id']], ['archived_at' => now()]);
        }
    }
}

/** Everything archived, grouped for the Archive page, newest first. With $me: only what that account's roles may see (archive_role()). */
function archived_items(?array $me = null): array
{
    $who = [];
    foreach (rows('audit_logs') as $l) {
        if ($l['action'] === 'ARCHIVE' && $l['table_name']) {
            $who[$l['table_name'] . ':' . $l['record_id']] = $l;   // the latest archive of each row wins
        }
    }
    $groups = [];
    foreach (ARCHIVABLE as $table => [$pk, , , $what, $group]) {
        if ($group === null || ($me && !has_role(archive_role($table), $me))) {
            continue;
        }
        foreach (rows($table) as $r) {
            if (empty($r['archived_at']) || is_deleted($r)) {
                continue;
            }
            $log = $who[$table . ':' . $r[$pk]] ?? null;
            $item = ['table' => $table, 'id' => (int) $r[$pk], 'what' => $what, 'name' => archive_name($table, $r),
                'archived_at' => $r['archived_at'], 'by' => $log && $log['user_id'] ? user_name((int) $log['user_id']) : null, 'note' => null];
            if ($table === 'categories') {
                $n = count(array_filter(rows_where('products', 'category_id', $r[$pk]), fn ($p) => !is_removed($p)));
                $item['note'] = $n ? "{$n} product" . ($n === 1 ? '' : 's') . ' come back with it' : null;
            } elseif ($table === 'products') {
                $cat = row_by('categories', 'category_id', $r['category_id']);
                $item['note'] = ($cat['category_name'] ?? '') . (is_archived($cat) ? ' (archived too: restore it first)' : '');
            } elseif ($table === 'users') {
                $item['note'] = $r['email'];
            } elseif ($table === 'ingredients') {
                $item['note'] = ingredient_amount((float) $r['stock_on_hand'], $r['unit']) . ' left when archived';
            } elseif ($table === 'stations') {
                $item['note'] = $r['short_name'] . ($r['description'] ? ' · ' . $r['description'] : '');
            }
            $groups[$group][] = $item;
        }
    }
    foreach ($groups as &$g) {
        usort($g, fn ($a, $b) => strcmp($b['archived_at'], $a['archived_at']));
    }
    unset($g);
    $order = ['Menu', 'Inventory', 'Schedule', 'Accounts', 'Home page'];
    uksort($groups, fn ($a, $b) => array_search($a, $order, true) <=> array_search($b, $order, true));
    return $groups;
}

// ───────────────────────────── stations (Manage → Stations) ─────────────────────────────

/**
 * Add or edit a station. $in: station_id (0 = new), station_name, short_name, color_hex (#RRGGBB), description.
 * A new station goes to the end of the list (and of the Automatic rotation). Archive and delete go through api/archive.php.
 */
function save_station(array $in): array
{
    $id = (int) ($in['station_id'] ?? 0);
    $name = clean_text($in['station_name'] ?? '', 60);
    if ($name === '') {
        fail('Name the station, for example Barista bar.');
    }
    $short = clean_text($in['short_name'] ?? '', 12);
    if ($short === '') {
        fail('Give the station a short label (up to 12 characters) for the small schedule cells, for example Bar.');
    }
    $color = strtoupper(trim((string) ($in['color_hex'] ?? '')));
    if (!preg_match('/^#[0-9A-F]{6}$/', $color)) {
        fail('Pick a color for the station.');
    }
    $desc = clean_text($in['description'] ?? '', 255) ?: null;
    foreach (kept_rows('stations') as $st) {   // a deleted station's name can be used again (as a new row)
        if ((int) $st['station_id'] === $id) {
            continue;
        }
        if (strcasecmp($st['station_name'], $name) === 0) {
            fail('There is already a station called ' . $st['station_name'] . (is_archived($st) ? ' in Archive. Restore it there instead.' : '.'));
        }
        if (!is_removed($st) && strcasecmp($st['short_name'], $short) === 0) {
            fail('The station ' . $st['station_name'] . ' already uses the short label ' . $st['short_name'] . '. Pick another so the schedule cells stay clear.');
        }
    }
    $row = ['station_name' => $name, 'short_name' => $short, 'color_hex' => $color, 'description' => $desc];
    return Store::transaction(function (StoreTx $tx) use ($id, $name, $row) {
        if ($id) {
            $old = $tx->find('stations', ['station_id' => $id]);
            if (!$old || is_removed($old)) {
                fail('That station was not found. It may have been archived or deleted.');
            }
            $tx->update('stations', ['station_id' => $id], $row);
            [$o, $n] = diff_rows($old, $row);
            if ($o) {
                audit_tx($tx, 'UPDATE', 'Schedule', 'stations', $id, "Edited the station {$name}", $o, $n);
            }
            return ['station_id' => $id];
        }
        $max = max(array_merge([0], array_map(fn ($x) => (int) $x['sort_order'], live($tx->all('stations')))));
        $st = $tx->insert('stations', $row + ['sort_order' => $max + 1, 'archived_at' => null, 'deleted_at' => null]);
        audit_tx($tx, 'CREATE', 'Schedule', 'stations', $st['station_id'], "Added the station {$name}");
        refresh_auto_days_after($tx, current_user(), date('Y-m-d', strtotime(today() . ' -1 day')));
        return ['station_id' => (int) $st['station_id']];
    });
}

/** Move a station one place up ($dir < 0) or down in the list, which is also the order of the Automatic rotation. */
function move_station(int $id, int $dir): void
{
    $ids = array_map(fn ($s) => (int) $s['station_id'], sort_by(live_rows('stations'), 'sort_order'));
    $i = array_search($id, $ids, true);
    $j = $i === false ? false : $i + ($dir < 0 ? -1 : 1);
    if ($i === false || $j < 0 || $j >= count($ids)) {
        fail('That station can\'t move further.');
    }
    [$ids[$i], $ids[$j]] = [$ids[$j], $ids[$i]];
    reorder('stations', 'station_id', 'sort_order', $ids, 'Schedule', 'the stations (and the Automatic rotation)');
    Store::transaction(fn (StoreTx $tx) => refresh_auto_days_after($tx, current_user(), date('Y-m-d', strtotime(today() . ' -1 day'))));
}

/** Stations for Manage stations, in order, each with how many shifts use it (all time, and from today on). */
function stations_admin(): array
{
    $today = today();
    $duty = [];
    foreach (live_rows('duty_assignments') as $a) {
        $duty[(int) $a['assignment_id']] = $a['duty_date'];
    }
    $uses = [];
    foreach (live_rows('duty_assignment_stations') as $l) {
        $d = $duty[(int) $l['assignment_id']] ?? null;
        if ($d === null) {
            continue;
        }
        $sid = (int) $l['station_id'];
        $uses[$sid]['all'] = ($uses[$sid]['all'] ?? 0) + 1;
        $uses[$sid]['upcoming'] = ($uses[$sid]['upcoming'] ?? 0) + ($d >= $today ? 1 : 0);
    }
    return array_map(fn ($s) => ['id' => (int) $s['station_id'], 'name' => $s['station_name'], 'short' => $s['short_name'],
        'color' => $s['color_hex'], 'desc' => $s['description'], 'uses' => $uses[(int) $s['station_id']]['all'] ?? 0,
        'upcoming' => $uses[(int) $s['station_id']]['upcoming'] ?? 0], sort_by(live_rows('stations'), 'sort_order'));
}

// ───────────────────────────── menu ─────────────────────────────

function save_category(array $in): array
{
    $name = clean_text($in['category_name'] ?? '', 60);
    if ($name === '') {
        fail('Name the category.');
    }
    $id = (int) ($in['category_id'] ?? 0);
    foreach (kept_rows('categories') as $c) {   // a deleted category's name can be used again (as a new row)
        if (strcasecmp($c['category_name'], $name) === 0 && (int) $c['category_id'] !== $id) {
            fail('There is already a category called ' . $c['category_name'] . (is_archived($c) ? ' in Archive. Restore it there instead.' : '.'));
        }
    }
    $desc = clean_text($in['description'] ?? '', 255) ?: null;
    return Store::transaction(function (StoreTx $tx) use ($id, $name, $desc) {
        if ($id) {
            $old = $tx->find('categories', ['category_id' => $id]);
            $tx->update('categories', ['category_id' => $id], ['category_name' => $name, 'description' => $desc]);
            [$o, $n] = diff_rows($old, ['category_name' => $name, 'description' => $desc]);
            audit_tx($tx, 'UPDATE', 'Menu', 'categories', $id, "Edited the category {$name}", $o, $n);
            return ['category_id' => $id];
        }
        $max = max(array_merge([0], array_map(fn ($c) => (int) $c['display_order'], $tx->all('categories'))));
        $c = $tx->insert('categories', ['category_name' => $name, 'description' => $desc, 'display_order' => $max + 1]);
        audit_tx($tx, 'CREATE', 'Menu', 'categories', $c['category_id'], "Added the category {$name}");
        return ['category_id' => (int) $c['category_id']];
    });
}

function reorder(string $table, string $pk, string $col, array $ids, string $module, string $what): void
{
    $ids = array_values(array_map('intval', $ids));
    Store::transaction(function (StoreTx $tx) use ($table, $pk, $col, $ids, $module, $what) {
        foreach ($ids as $i => $id) {
            $tx->update($table, [$pk => $id], [$col => $i + 1]);
        }
        audit_tx($tx, 'UPDATE', $module, $table, null, "Reordered {$what}");
    });
}

/**
 * Create or change an add-on group with its choices (from the product pop-up on Menu).
 * $in: addon_group_id (0 = new), group_name, selection_type SINGLE|MULTIPLE, is_required, max_selections,
 *      options: [{ addon_id (0 = new), addon_name, price, is_available }] in the order shown.
 * A choice left out of options is deleted (soft). Groups are shared: every product that uses the group sees the change.
 */
function save_addon_group(array $in): array
{
    $id = (int) ($in['addon_group_id'] ?? 0);
    $name = clean_text($in['group_name'] ?? '', 60);
    if ($name === '') {
        fail('Name the add-on group, for example Milk or Extras.');
    }
    foreach (kept_rows('addon_groups') as $g) {
        if (strcasecmp($g['group_name'], $name) === 0 && (int) $g['addon_group_id'] !== $id) {
            fail('There is already an add-on group called ' . $g['group_name'] . (is_archived($g) ? ' in Archive. Restore it there, or use another name.' : '. Tick it instead, or use another name.'));
        }
    }
    $type = ($in['selection_type'] ?? '') === 'MULTIPLE' ? 'MULTIPLE' : 'SINGLE';
    $required = !empty($in['is_required']) && $in['is_required'] !== '0' ? 1 : 0;
    $opts = [];
    $seen = [];
    foreach (array_values((array) ($in['options'] ?? [])) as $i => $o) {
        $on = clean_text($o['addon_name'] ?? '', 60);
        if ($on === '') {
            continue;
        }
        if (isset($seen[mb_strtolower($on)])) {
            fail('The choice ' . $on . ' is listed twice.');
        }
        $seen[mb_strtolower($on)] = true;
        $price = $o['price'] ?? 0;
        if ($price === '' || $price === null) {
            $price = 0;
        }
        if (!is_numeric($price) || (float) $price < 0 || (float) $price > 99999) {
            fail('Enter a price from 0 for ' . $on . '.');
        }
        // the ingredient this choice uses up (optional), e.g. Oat milk: 200 ml of oat milk
        $ingId = (int) ($o['ingredient_id'] ?? 0) ?: null;
        $ingQty = null;
        if ($ingId) {
            $ing = ingredients_live()[$ingId] ?? null;
            if (!$ing) {
                fail('The ingredient picked for ' . $on . ' was not found. Pick another.');
            }
            $ingQty = $o['ingredient_quantity'] ?? '';
            if (!is_numeric($ingQty) || (float) $ingQty <= 0 || (float) $ingQty > 100000) {
                fail('Enter how much ' . $ing['ingredient_name'] . ' (' . $ing['unit'] . ') one ' . $on . ' uses.');
            }
            $ingQty = round((float) $ingQty, 2);
        }
        $opts[] = ['addon_id' => (int) ($o['addon_id'] ?? 0), 'addon_name' => $on, 'price' => round((float) $price, 2),
            'is_available' => !isset($o['is_available']) || ($o['is_available'] && $o['is_available'] !== '0') ? 1 : 0, 'sort_order' => count($opts) + 1,
            'ingredient_id' => $ingId, 'ingredient_quantity' => $ingQty];
    }
    if (count($opts) < 1) {
        fail('Add at least one choice to the group.');
    }
    $max = null;
    if ($type === 'MULTIPLE') {
        $max = ($in['max_selections'] ?? '') === '' || $in['max_selections'] === null ? null : (int) $in['max_selections'];
        if ($max !== null && ($max < 1 || $max > count($opts))) {
            fail('"Most choices" must be from 1 to ' . count($opts) . ', or empty for no limit.');
        }
    }
    return Store::transaction(function (StoreTx $tx) use ($id, $name, $type, $required, $max, $opts) {
        $row = ['group_name' => $name, 'selection_type' => $type, 'is_required' => $required, 'max_selections' => $max];
        if ($id) {
            $old = $tx->find('addon_groups', ['addon_group_id' => $id]);
            if (!$old || is_removed($old)) {
                fail('That add-on group was not found.');
            }
            $tx->update('addon_groups', ['addon_group_id' => $id], $row);
            [$o, $n] = diff_rows($old, $row);
            if ($o) {
                audit_tx($tx, 'UPDATE', 'Menu', 'addon_groups', $id, "Edited the add-on group {$name}", $o, $n);
            }
        } else {
            $maxOrder = max(array_merge([0], array_map(fn ($g) => (int) $g['sort_order'], $tx->all('addon_groups'))));
            $g = $tx->insert('addon_groups', $row + ['sort_order' => $maxOrder + 1]);
            $id = (int) $g['addon_group_id'];
            audit_tx($tx, 'CREATE', 'Menu', 'addon_groups', $id, "Added the add-on group {$name}");
        }
        $current = [];
        foreach ($tx->all('addons') as $a) {
            if ((int) $a['addon_group_id'] !== $id || is_removed($a)) {
                continue;
            }
            $current[(int) $a['addon_id']] = $a;
        }
        $kept = [];
        foreach ($opts as $o) {
            $aid = $o['addon_id'];
            $vals = ['addon_name' => $o['addon_name'], 'price' => $o['price'], 'is_available' => $o['is_available'], 'sort_order' => $o['sort_order'],
                'ingredient_id' => $o['ingredient_id'], 'ingredient_quantity' => $o['ingredient_quantity']];
            if ($aid && isset($current[$aid])) {
                $kept[$aid] = true;
                [$ov, $nv] = diff_rows($current[$aid], $vals, ['sort_order']);
                if (isset($ov['price']) && (float) $ov['price'] === (float) $nv['price']) {
                    unset($ov['price'], $nv['price']);   // 85.00 and 85 are the same price
                }
                $tx->update('addons', ['addon_id' => $aid], $vals);
                if ($ov) {
                    audit_tx($tx, 'UPDATE', 'Menu', 'addons', $aid, "Changed the add-on {$o['addon_name']} in {$name}", $ov, $nv);
                }
            } else {
                $a = $tx->insert('addons', $vals + ['addon_group_id' => $id]);
                audit_tx($tx, 'CREATE', 'Menu', 'addons', $a['addon_id'], "Added the add-on {$o['addon_name']} to {$name}", null, ['price' => $o['price']]);
            }
        }
        foreach ($current as $aid => $a) {
            if (!isset($kept[$aid])) {
                $tx->update('addons', ['addon_id' => $aid], ['archived_at' => now()]);
                audit_tx($tx, 'ARCHIVE', 'Menu', 'addons', $aid, "Deleted the add-on {$a['addon_name']} from {$name}");
            }
        }
        return ['addon_group_id' => $id];
    });
}

function save_product(array $in): array
{
    $id = (int) ($in['product_id'] ?? 0);
    $name = clean_text($in['product_name'] ?? '', 100);
    $sku = strtoupper(clean_text($in['sku'] ?? '', 30));
    $cat = row_by('categories', 'category_id', (int) ($in['category_id'] ?? 0));
    if ($name === '') {
        fail('Name the product.');
    }
    if (!$cat || is_removed($cat)) {
        fail('Choose a category.');
    }
    if ($sku === '' || !preg_match('/^[A-Z0-9-]+$/', $sku)) {
        fail('Give the product a code using letters, numbers and dashes, like VIE-BCR.');
    }
    foreach (kept_rows('products') as $p) {
        if ($p['sku'] === $sku && (int) $p['product_id'] !== $id) {
            fail("The code {$sku} is already used by {$p['product_name']}" . (is_archived($p) ? ' (in Archive).' : '.'));
        }
    }
    $price = round((float) ($in['base_price'] ?? -1), 2);
    if ($price < 0 || $price > 100000) {
        fail('Enter a price.');
    }
    $mode = ($in['stock_mode'] ?? 'BATCHES') === 'MADE_TO_ORDER' ? 'MADE_TO_ORDER' : 'BATCHES';
    $int = fn ($k) => ($in[$k] ?? '') === '' || $in[$k] === null ? null : max(0, (int) $in[$k]);
    $fields = [
        'category_id' => (int) $cat['category_id'], 'sku' => $sku, 'product_name' => $name,
        'description' => clean_text($in['description'] ?? '', 500) ?: null, 'base_price' => $price,
        'image_path' => clean_text($in['image_path'] ?? '', 255) ?: null, 'stock_mode' => $mode,
        'frozen_shelf_days' => $mode === 'BATCHES' ? $int('frozen_shelf_days') : null,
        'ready_shelf_hours' => $mode === 'BATCHES' ? ($int('ready_shelf_hours') ?: 24) : null,
        'bake_minutes' => $mode === 'BATCHES' ? $int('bake_minutes') : null,
        'low_stock_level' => $mode === 'BATCHES' ? $int('low_stock_level') : null,
        'is_available' => !empty($in['is_available']) ? 1 : 0,
    ];
    $sizes = array_values(array_filter((array) ($in['sizes'] ?? []), fn ($s) => trim((string) ($s['size_name'] ?? '')) !== ''));
    $groupIds = array_values(array_unique(array_map('intval', (array) ($in['addon_group_ids'] ?? []))));
    // recipe (made to order only): [{ingredient_id, quantity, size_name ('' = every size)}]
    $recipe = [];
    if ($mode === 'MADE_TO_ORDER' && array_key_exists('recipe', $in)) {
        $sizeNames = array_map(fn ($s) => mb_strtolower(clean_text($s['size_name'], 30)), $sizes);
        foreach ((array) $in['recipe'] as $r) {
            $iid = (int) ($r['ingredient_id'] ?? 0);
            if (!$iid) {
                continue;
            }
            $ing = ingredients_live()[$iid] ?? null;
            if (!$ing) {
                fail('One of the recipe ingredients was not found. Pick it again.');
            }
            $sz = clean_text($r['size_name'] ?? '', 30);
            if ($sz !== '' && !in_array(mb_strtolower($sz), $sizeNames, true)) {
                fail("The recipe uses the size {$sz}, which the product no longer has. Pick Every size or another size.");
            }
            $q = $r['quantity'] ?? '';
            if (!is_numeric($q) || (float) $q <= 0 || (float) $q > 100000) {
                fail('Enter how much ' . $ing['ingredient_name'] . ' (' . $ing['unit'] . ') one serving uses' . ($sz !== '' ? " for {$sz}" : '') . '.');
            }
            $key = mb_strtolower($sz) . '|' . $iid;
            if (isset($recipe[$key])) {
                fail($ing['ingredient_name'] . ' is in the recipe twice' . ($sz !== '' ? " for {$sz}" : ' for every size') . '. Keep one line.');
            }
            $recipe[$key] = ['ingredient_id' => $iid, 'quantity' => round((float) $q, 2), 'size_name' => $sz];
        }
    }
    return Store::transaction(function (StoreTx $tx) use ($id, $fields, $sizes, $groupIds, $in, $recipe) {
        if ($id) {
            $old = $tx->find('products', ['product_id' => $id]);
            if (!$old) {
                fail('That product was not found.');
            }
            $tx->update('products', ['product_id' => $id], $fields + ['updated_at' => now()]);
            [$o, $n] = diff_rows($old, $fields);
            audit_tx($tx, 'UPDATE', 'Menu', 'products', $id, "Edited {$fields['product_name']}", $o, $n);
        } else {
            $max = max(array_merge([0], array_map(fn ($p) => (int) $p['display_order'], $tx->where('products', ['category_id' => $fields['category_id']]))));
            $p = $tx->insert('products', $fields + ['display_order' => $max + 1, 'created_at' => now()]);
            $id = (int) $p['product_id'];
            audit_tx($tx, 'CREATE', 'Menu', 'products', $id, "Added {$fields['product_name']}");
        }
        if (array_key_exists('sizes', $in)) {
            $keep = [];
            foreach ($sizes as $i => $s) {
                $sname = clean_text($s['size_name'], 30);
                $row = ['product_id' => $id, 'size_name' => $sname, 'price_adjustment' => round((float) ($s['price_adjustment'] ?? 0), 2),
                    'is_default' => $i === 0 ? 1 : 0, 'sort_order' => $i + 1, 'archived_at' => null];
                $existing = live_find($tx, 'product_sizes', ['product_id' => $id, 'size_name' => $sname]);
                if ($existing) {
                    $tx->update('product_sizes', ['size_id' => $existing['size_id']], $row);
                    $keep[] = (int) $existing['size_id'];
                } else {
                    $keep[] = (int) $tx->insert('product_sizes', $row)['size_id'];
                }
            }
            $tx->update('product_sizes', fn ($s) => (int) $s['product_id'] === $id && !in_array((int) $s['size_id'], $keep, true) && !is_removed($s), ['archived_at' => now()]);
        }
        if (array_key_exists('addon_group_ids', $in)) {
            foreach ($groupIds as $g) {
                if (!live_find($tx, 'product_addon_groups', ['product_id' => $id, 'addon_group_id' => $g])) {
                    $tx->insert('product_addon_groups', ['product_id' => $id, 'addon_group_id' => $g]);   // a new row, even if it was taken off before
                }
            }
            $tx->update('product_addon_groups', fn ($l) => (int) $l['product_id'] === $id && !in_array((int) $l['addon_group_id'], $groupIds, true) && !is_removed($l), ['archived_at' => now()]);
        }
        if (array_key_exists('recipe', $in) || $fields['stock_mode'] === 'BATCHES') {
            save_recipe_tx($tx, $id, $fields['stock_mode'] === 'MADE_TO_ORDER' ? array_values($recipe) : [], $fields['product_name']);
        }
        return ['product_id' => $id];
    });
}

/**
 * Make a product's recipe match $recipe ([{ingredient_id, quantity, size_name}]): unchanged lines stay, the rest are
 * archived and new lines added (a recipe line is never edited in place). Logged once in the activity log.
 */
function save_recipe_tx(StoreTx $tx, int $productId, array $recipe, string $productName): void
{
    $sizes = [];
    foreach ($tx->all('product_sizes') as $sz) {
        if ((int) $sz['product_id'] === $productId && !is_removed($sz)) {
            $sizes[mb_strtolower($sz['size_name'])] = (int) $sz['size_id'];
        }
    }
    $want = [];
    foreach ($recipe as $r) {
        $sid = $r['size_name'] !== '' ? ($sizes[mb_strtolower($r['size_name'])] ?? null) : null;
        $want[($sid ?? 0) . '|' . $r['ingredient_id'] . '|' . number_format($r['quantity'], 2, '.', '')] = ['size_id' => $sid] + $r;
    }
    $changed = false;
    foreach ($tx->all('product_ingredients') as $l) {
        if ((int) $l['product_id'] !== $productId || is_removed($l)) {
            continue;
        }
        $key = ((int) $l['size_id']) . '|' . (int) $l['ingredient_id'] . '|' . number_format((float) $l['quantity'], 2, '.', '');
        if (isset($want[$key])) {
            unset($want[$key]);   // unchanged
        } else {
            $tx->update('product_ingredients', ['product_ingredient_id' => $l['product_ingredient_id']], ['archived_at' => now()]);
            $changed = true;
        }
    }
    foreach ($want as $r) {
        $tx->insert('product_ingredients', ['product_id' => $productId, 'size_id' => $r['size_id'], 'ingredient_id' => $r['ingredient_id'],
            'quantity' => $r['quantity'], 'archived_at' => null]);
        $changed = true;
    }
    if ($changed) {
        audit_tx($tx, 'UPDATE', 'Menu', 'products', $productId, $recipe ? "Changed the recipe of {$productName}" : "Removed the recipe of {$productName}");
    }
}

function set_product_available(int $id, bool $on): string
{
    return Store::transaction(function (StoreTx $tx) use ($id, $on) {
        $p = $tx->find('products', ['product_id' => $id]);
        if (!$p) {
            fail('That product was not found.');
        }
        $tx->update('products', ['product_id' => $id], ['is_available' => $on ? 1 : 0, 'updated_at' => now()]);
        audit_tx($tx, 'UPDATE', 'Menu', 'products', $id, ($on ? 'Switched on ' : 'Switched off ') . $p['product_name'] . ' for today', ['is_available' => (int) $p['is_available']], ['is_available' => $on ? 1 : 0]);
        return $p['product_name'];
    });
}

/** Add or take a product off the featured list (shared by the home page and the Order page). */
function set_featured(int $productId, bool $on, ?string $tagline = null, ?string $image = null): void
{
    Store::transaction(function (StoreTx $tx) use ($productId, $on, $tagline, $image) {
        $p = $tx->find('products', ['product_id' => $productId]);
        if (!$p) {
            fail('That product was not found.');
        }
        $f = live_find($tx, 'featured_items', ['product_id' => $productId]);   // featuring it again later adds a new row
        if ($on) {
            $max = max(array_merge([0], array_map(fn ($x) => !is_removed($x) ? (int) $x['display_order'] : 0, $tx->all('featured_items'))));
            if ($f) {
                $changes = [];
                if ($tagline !== null) {
                    $changes['tagline'] = clean_text($tagline, 120) ?: null;
                }
                if ($image !== null) {
                    $changes['custom_image_path'] = $image ?: null;
                }
                if ($changes) {
                    $tx->update('featured_items', ['featured_id' => $f['featured_id']], $changes);
                }
            } else {
                $tx->insert('featured_items', ['product_id' => $productId, 'tagline' => $tagline !== null ? (clean_text($tagline, 120) ?: null) : null,
                    'custom_image_path' => $image ?: null, 'display_order' => $max + 1, 'created_at' => now()]);
            }
            audit_tx($tx, 'UPDATE', 'Home page', 'featured_items', $productId, "Featured {$p['product_name']}");
        } elseif ($f) {
            $tx->update('featured_items', ['featured_id' => $f['featured_id']], ['archived_at' => now()]);
            audit_tx($tx, 'ARCHIVE', 'Home page', 'featured_items', $f['featured_id'], "Stopped featuring {$p['product_name']}");
        }
    });
}

// ───────────────────────────── schedule & grades ─────────────────────────────

/** Put a staff member on the schedule for a day (a shift with stations) or mark them on leave. */
function save_duty(array $admin, array $in): array
{
    $staffId = (int) ($in['staff_id'] ?? 0);
    $date = (string) ($in['duty_date'] ?? '');
    if (!in_array($staffId, array_map(fn ($s) => (int) $s['user_id'], staff_members()), true)) {
        fail('Choose a staff member.');
    }
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
        fail('Choose a day.');
    }
    $type = ($in['duty_type'] ?? 'WORK') === 'LEAVE' ? 'LEAVE' : 'WORK';
    $shift = null;
    $hours = ['shift_id' => null, 'start_time' => null, 'end_time' => null, 'is_whole_day' => 0];
    $stations = [];
    if ($type === 'WORK') {
        $pick = (string) ($in['shift_id'] ?? '');
        $clock = fn ($v) => is_string($v) && preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $v) ? $v . ':00' : null;
        if ($pick === 'whole') {
            // the café's hours on that date (a half day or special hours count)
            $day = cafe_day($date);
            if (!$day['open']) {
                fail('Passion is closed on ' . fmt_date($date, 'D, M j') . ', so there is no whole day to work. Pick a shift or custom hours.');
            }
            $hours = ['shift_id' => null, 'start_time' => substr($day['from'], 0, 5) . ':00', 'end_time' => substr($day['to'], 0, 5) . ':00', 'is_whole_day' => 1];
            $shift = ['shift_name' => 'Whole day', 'start_time' => $hours['start_time'], 'end_time' => $hours['end_time']];
        } elseif ($pick === 'custom') {
            $from = $clock($in['start_time'] ?? null);
            $to = $clock($in['end_time'] ?? null);
            if (!$from || !$to) {
                fail('Enter the start and end time for the custom hours.');
            }
            if ($to <= $from) {
                fail('The end time has to be after the start time (a shift can\'t run past midnight).');
            }
            $hours = ['shift_id' => null, 'start_time' => $from, 'end_time' => $to, 'is_whole_day' => 0];
            $shift = ['shift_name' => 'Custom', 'start_time' => $from, 'end_time' => $to];
        } else {
            $shift = row_by('shifts', 'shift_id', (int) $pick);
            if (!$shift || is_removed($shift)) {
                fail('Choose a shift.');
            }
            $hours['shift_id'] = (int) $shift['shift_id'];
        }
        $live = array_map(fn ($s) => (int) $s['station_id'], live_rows('stations'));
        $stations = array_values(array_intersect(array_unique(array_map('intval', (array) ($in['station_ids'] ?? []))), $live));
        if (!$stations) {
            fail('Pick at least one station for the day.');
        }
    }
    $notes = clean_text($in['notes'] ?? '', 255) ?: null;
    return Store::transaction(function (StoreTx $tx) use ($admin, $staffId, $date, $type, $shift, $hours, $stations, $notes) {
        $existing = null;
        $existing = live_find($tx, 'duty_assignments', ['staff_id' => $staffId, 'duty_date' => $date]);   // a removed day comes back as a new row
        // set by hand: an Automatic day leaves this person's duty as the admin made it
        $fields = ['duty_type' => $type] + $hours + ['notes' => $notes, 'assigned_by' => $admin['user_id'], 'is_automatic' => 0, 'archived_at' => null];
        if ($existing) {
            if ($type === 'LEAVE' && $tx->find('duty_grades', ['assignment_id' => $existing['assignment_id']])) {
                fail('This shift already has a grade, so it can\'t become a leave day.');
            }
            $tx->update('duty_assignments', ['assignment_id' => $existing['assignment_id']], $fields + ['updated_at' => now()]);
            $aid = (int) $existing['assignment_id'];
        } else {
            $aid = (int) $tx->insert('duty_assignments', $fields + ['staff_id' => $staffId, 'duty_date' => $date, 'created_at' => now()])['assignment_id'];
        }
        sync_duty_stations($tx, $aid, $stations);
        $who = user_name($staffId);
        $names = implode(' + ', array_map(fn ($s) => row_by('stations', 'station_id', $s)['station_name'], $stations));
        audit_tx($tx, $existing ? 'UPDATE' : 'CREATE', 'Schedule', 'duty_assignments', $aid,
            $type === 'LEAVE' ? "Marked {$who} on leave for " . fmt_date($date, 'D M j') : "Scheduled {$who} on " . fmt_date($date, 'D M j') . " ({$shift['shift_name']}" . (empty($shift['shift_id']) ? ' ' . date('g:i A', strtotime($shift['start_time'])) . '–' . date('g:i A', strtotime($shift['end_time'])) : '') . ": {$names})");
        refresh_auto_days_after($tx, $admin, $date);
        return ['assignment_id' => $aid];
    });
}

/**
 * Drag and drop on Schedule & grades: move a duty to another day and/or person (same shift, stations and notes).
 * The target day must be free for that person, and a graded shift stays where it was graded.
 */
function move_duty(array $admin, int $assignmentId, int $staffId, string $date): array
{
    $a = row_by('duty_assignments', 'assignment_id', $assignmentId);
    if (!$a || is_removed($a)) {
        fail('That duty was not found. Reload the page.');
    }
    if (row_by('duty_grades', 'assignment_id', $assignmentId)) {
        fail('This shift already has a grade, so it stays where it is.');
    }
    if ((int) $a['staff_id'] === $staffId && $a['duty_date'] === $date) {
        return ['assignment_id' => $assignmentId];
    }
    foreach (rows_where('duty_assignments', 'staff_id', $staffId) as $x) {
        if ($x['duty_date'] === $date && !is_removed($x)) {
            fail(user_name($staffId) . ' already has a duty on ' . fmt_date($date, 'D M j') . '. Drop it on a free day.');
        }
    }
    $stations = array_map(fn ($l) => (int) $l['station_id'], array_filter(rows_where('duty_assignment_stations', 'assignment_id', $assignmentId), fn ($l) => !is_removed($l)));
    $pick = $a['shift_id'] ?: (!empty($a['is_whole_day']) ? 'whole' : 'custom');
    $r = save_duty($admin, ['staff_id' => $staffId, 'duty_date' => $date, 'duty_type' => $a['duty_type'], 'shift_id' => $pick,
        'start_time' => $a['start_time'] ? substr($a['start_time'], 0, 5) : null, 'end_time' => $a['end_time'] ? substr($a['end_time'], 0, 5) : null,
        'station_ids' => $stations, 'notes' => $a['notes']]);
    remove_duty($assignmentId, $admin);
    return $r;
}

/** Take a day off the schedule (archived, so the history stays). An Automatic day won't put the person back. */
function remove_duty(int $assignmentId, ?array $admin = null): void
{
    $admin ??= current_user();
    Store::transaction(function (StoreTx $tx) use ($assignmentId, $admin) {
        $a = $tx->find('duty_assignments', ['assignment_id' => $assignmentId]);
        if (!$a || is_removed($a)) {
            fail('That day was not found on the schedule.');
        }
        if ($tx->find('duty_grades', ['assignment_id' => $assignmentId])) {
            fail('This shift already has a grade, so it stays on the schedule.');
        }
        $tx->update('duty_assignments', ['assignment_id' => $assignmentId], ['archived_at' => now(), 'is_automatic' => 0]);
        audit_tx($tx, 'ARCHIVE', 'Schedule', 'duty_assignments', $assignmentId, 'Took ' . user_name((int) $a['staff_id']) . ' off the schedule for ' . fmt_date($a['duty_date'], 'D M j'));
        refresh_auto_days_after($tx, $admin, $a['duty_date']);
    });
}

/** Make $stations the duty's stations: re-use or add the links, archive the ones no longer covered. */
function sync_duty_stations(StoreTx $tx, int $aid, array $stations): void
{
    foreach ($stations as $sid) {
        if (!live_find($tx, 'duty_assignment_stations', ['assignment_id' => $aid, 'station_id' => $sid])) {
            $tx->insert('duty_assignment_stations', ['assignment_id' => $aid, 'station_id' => $sid]);
        }
    }
    $tx->update('duty_assignment_stations', fn ($l) => (int) $l['assignment_id'] === $aid && !in_array((int) $l['station_id'], $stations, true) && !is_removed($l), ['archived_at' => now()]);
}

// ── Automatic days ──
// An admin can switch a day to Automatic on Schedule & grades. Each staff member then continues from their
// last work day before it (days off and leave are skipped, up to two weeks back):
//   - same shift
//   - each station moves one step along the rotation (the stations in their display order: Bar -> Cashier -> Oven -> Bar)
//   - if that leaves a station empty on a shift while another station has two or more people, one of them moves
//     to the empty station: the one who worked it longest ago
// Duties set by hand on that day (and people taken off it, or on leave, or already graded) are left as they are.
// When an earlier day changes, the Automatic days after it are planned again, in order.

const AUTO_LOOKBACK_DAYS = 14;

/** Plan and save one Automatic day. Returns what happened, for the message on screen. */
function apply_auto_day(StoreTx $tx, array $admin, string $date): array
{
    $order = array_map(fn ($s) => (int) $s['station_id'], sort_by(live($tx->all('stations')), 'sort_order'));
    // where a station sits in the rotation; an archived or deleted one hands over to the next station still in use
    $place = [];
    foreach ($tx->all('stations') as $s) {
        $place[(int) $s['station_id']] = [(int) $s['sort_order'], (int) $s['station_id']];
    }
    $nextStation = function (int $st) use ($order, $place): ?int {
        if (!$order) {
            return null;
        }
        $i = array_search($st, $order, true);
        if ($i !== false) {
            return $order[($i + 1) % count($order)];
        }
        if (!isset($place[$st])) {
            return null;
        }
        foreach ($order as $o) {
            if (($place[$o] ?? [0, 0]) > $place[$st]) {
                return $o;
            }
        }
        return $order[0];
    };
    $liveShifts = array_map(fn ($s) => (int) $s['shift_id'], live($tx->all('shifts')));
    $staff = array_map(fn ($s) => (int) $s['user_id'], staff_members());
    $graded = [];
    foreach ($tx->all('duty_grades') as $g) {
        $graded[(int) $g['assignment_id']] = true;
    }
    $links = [];
    foreach ($tx->all('duty_assignment_stations') as $l) {
        if (!is_removed($l)) {
            $links[(int) $l['assignment_id']][] = (int) $l['station_id'];
        }
    }
    $by = [];   // staff => date => duty row (archived ones included: they record "taken off by an admin")
    foreach ($tx->all('duty_assignments') as $a) {
        $by[(int) $a['staff_id']][$a['duty_date']] = $a;
    }
    $lastAt = function (int $uid, int $station) use ($by, $links, $date): string {
        $best = '';
        foreach ($by[$uid] ?? [] as $d => $a) {
            if ($d < $date && $d > $best && !is_removed($a) && $a['duty_type'] === 'WORK' && in_array($station, $links[(int) $a['assignment_id']] ?? [], true)) {
                $best = $d;
            }
        }
        return $best;   // '' = never
    };

    $count = [];   // shift => station => people
    $plan = [];    // staff => [shift, stations, existing row or null]
    $summary = ['filled' => 0, 'kept' => 0, 'leave' => 0, 'no_history' => []];
    foreach ($staff as $uid) {
        $cur = $by[$uid][$date] ?? null;
        if ($cur && (!(int) $cur['is_automatic'] || isset($graded[(int) $cur['assignment_id']]) || $cur['duty_type'] === 'LEAVE')) {
            // set by hand (or taken off by an admin), on leave, or graded: leave it, but count who covers what
            if (!is_removed($cur) && $cur['duty_type'] === 'WORK') {
                foreach ($links[(int) $cur['assignment_id']] ?? [] as $st) {
                    $count[(int) $cur['shift_id']][$st] = ($count[(int) $cur['shift_id']][$st] ?? 0) + 1;
                }
                $summary['kept']++;
            } elseif (!is_removed($cur) && $cur['duty_type'] === 'LEAVE') {
                $summary['leave']++;
            }
            continue;
        }
        $prev = null;
        for ($k = 1; $k <= AUTO_LOOKBACK_DAYS && !$prev; $k++) {
            $p = $by[$uid][date('Y-m-d', strtotime("$date -$k days"))] ?? null;
            if ($p && !is_removed($p) && $p['duty_type'] === 'WORK' && in_array((int) $p['shift_id'], $liveShifts, true)) {
                $prev = $p;
            }
        }
        $prevStations = $prev ? array_values(array_filter($links[(int) $prev['assignment_id']] ?? [], fn ($st) => $nextStation($st) !== null)) : [];
        if (!$prev || !$prevStations || !$order) {
            $summary['no_history'][] = $uid;
            if ($cur && !is_removed($cur)) {
                // an earlier Automatic plan put them here, but there is nothing to continue from any more
                $tx->update('duty_assignments', ['assignment_id' => $cur['assignment_id']], ['archived_at' => now()]);
            }
            continue;
        }
        // next station in the rotation for each station they covered
        $next = [];
        foreach ($prevStations as $st) {
            $next[] = $nextStation($st);
        }
        $next = array_values(array_unique($next));
        $shiftId = (int) $prev['shift_id'];
        foreach ($next as $st) {
            $count[$shiftId][$st] = ($count[$shiftId][$st] ?? 0) + 1;
        }
        $plan[$uid] = ['shift' => $shiftId, 'stations' => $next, 'cur' => $cur];
    }

    // keep every station covered on each shift when someone else is doubled up
    foreach (array_unique(array_map(fn ($p) => $p['shift'], $plan)) as $shiftId) {
        for ($guard = 0; $guard < count($order) * 2; $guard++) {
            $empty = array_values(array_filter($order, fn ($st) => ($count[$shiftId][$st] ?? 0) === 0));
            if (!$empty) {
                break;
            }
            $target = $empty[0];
            $pick = null;
            foreach ($plan as $uid => $p) {
                if ($p['shift'] !== $shiftId || in_array($target, $p['stations'], true)) {
                    continue;
                }
                foreach ($p['stations'] as $st) {
                    if (($count[$shiftId][$st] ?? 0) >= 2) {
                        $when = $lastAt($uid, $target);
                        if (!$pick || $when < $pick['when']) {
                            $pick = ['uid' => $uid, 'from' => $st, 'when' => $when];
                        }
                        break;
                    }
                }
            }
            if (!$pick) {
                break;
            }
            $p = &$plan[$pick['uid']];
            $p['stations'] = array_values(array_unique(array_map(fn ($st) => $st === $pick['from'] ? $target : $st, $p['stations'])));
            unset($p);
            $count[$shiftId][$pick['from']]--;
            $count[$shiftId][$target] = ($count[$shiftId][$target] ?? 0) + 1;
        }
    }

    // save
    $lines = [];
    $stationName = [];
    foreach ($tx->all('stations') as $st) {
        $stationName[(int) $st['station_id']] = $st['short_name'] ?: $st['station_name'];
    }
    foreach ($plan as $uid => $p) {
        usort($p['stations'], fn ($a, $b) => array_search($a, $order, true) <=> array_search($b, $order, true));
        $fields = ['duty_type' => 'WORK', 'shift_id' => $p['shift'], 'start_time' => null, 'end_time' => null, 'is_whole_day' => 0, 'notes' => null, 'assigned_by' => $admin['user_id'] ?? null, 'is_automatic' => 1, 'archived_at' => null];
        if ($p['cur'] && empty($p['cur']['archived_at'])) {
            $tx->update('duty_assignments', ['assignment_id' => $p['cur']['assignment_id']], $fields + ['updated_at' => now()]);
            $aid = (int) $p['cur']['assignment_id'];
        } else {
            $aid = (int) $tx->insert('duty_assignments', $fields + ['staff_id' => $uid, 'duty_date' => $date, 'created_at' => now()])['assignment_id'];
        }
        sync_duty_stations($tx, $aid, $p['stations']);
        $summary['filled']++;
        $lines[] = user_name($uid) . ': ' . implode(' + ', array_map(fn ($st) => $stationName[$st] ?? $st, $p['stations']));
    }
    if ($plan) {
        audit_tx($tx, 'UPDATE', 'Schedule', 'schedule_days', $date, 'Automatic schedule for ' . fmt_date($date, 'D M j') . ': ' . implode('; ', $lines), null, null, $admin['user_id'] ?? null);
    }
    return $summary;
}

/** Plan again every Automatic day after $date (from today on), in order, so each one follows the day before it. */
function refresh_auto_days_after(StoreTx $tx, ?array $admin, string $date): void
{
    $from = max($date, date('Y-m-d', strtotime(today() . ' -1 day')));
    $days = [];
    foreach ($tx->all('schedule_days') as $d) {
        if ((int) $d['is_automatic'] && $d['duty_date'] > $from && $d['duty_date'] <= date('Y-m-d', strtotime("$date +60 days"))) {
            $days[] = $d['duty_date'];
        }
    }
    sort($days);
    foreach ($days as $d) {
        apply_auto_day($tx, $admin ?? [], $d);
    }
}

/** Switch a day's Automatic option on (plan it now) or off (its duties stay, as if set by hand). */
function set_auto_day(array $admin, string $date, bool $on): array
{
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) || !strtotime($date)) {
        fail('Choose a day.');
    }
    if ($date < today()) {
        fail('Past days stay as they were.');
    }
    return Store::transaction(function (StoreTx $tx) use ($admin, $date, $on) {
        $row = $tx->find('schedule_days', ['duty_date' => $date]);
        if ($row) {
            $tx->update('schedule_days', ['duty_date' => $date], ['is_automatic' => $on ? 1 : 0, 'updated_by' => $admin['user_id'], 'updated_at' => now()]);
        } else {
            $tx->insert('schedule_days', ['duty_date' => $date, 'is_automatic' => $on ? 1 : 0, 'updated_by' => $admin['user_id'], 'updated_at' => now()]);
        }
        $summary = ['filled' => 0, 'kept' => 0, 'leave' => 0, 'no_history' => []];
        if ($on) {
            $summary = apply_auto_day($tx, $admin, $date);
        } else {
            // the duties already there stay on the schedule and become the admin's to change
            $tx->update('duty_assignments', fn ($a) => $a['duty_date'] === $date && (int) $a['is_automatic'] === 1, ['is_automatic' => 0]);
            audit_tx($tx, 'UPDATE', 'Schedule', 'schedule_days', $date, 'Switched off Automatic for ' . fmt_date($date, 'D M j'));
        }
        refresh_auto_days_after($tx, $admin, $date);
        $summary['no_history'] = array_map('user_name', $summary['no_history']);
        return $summary;
    });
}

/** Grade a finished shift 0–100 (or change the grade). Leave days have no grade. */
function grade_duty(array $admin, int $assignmentId, $grade, string $remarks): void
{
    if ($grade === '' || $grade === null || !is_numeric($grade) || (int) $grade < 0 || (int) $grade > 100) {
        fail('Enter a grade from 0 to 100.');
    }
    $grade = (int) $grade;
    $remarks = clean_text($remarks, 500);
    Store::transaction(function (StoreTx $tx) use ($admin, $assignmentId, $grade, $remarks) {
        $a = $tx->find('duty_assignments', ['assignment_id' => $assignmentId]);
        if (!$a || is_removed($a)) {
            fail('That shift was not found.');
        }
        if ($a['duty_type'] !== 'WORK') {
            fail('Days on leave are not graded.');
        }
        $shift = duty_shift($a);
        if (!shift_ended($a, $shift)) {
            fail('You can grade this shift after it ends at ' . fmt_time($a['duty_date'] . ' ' . $shift['end_time']) . '.');
        }
        $g = $tx->find('duty_grades', ['assignment_id' => $assignmentId]);
        $who = user_name((int) $a['staff_id']);
        if ($g) {
            $tx->update('duty_grades', ['grade_id' => $g['grade_id']], ['grade' => $grade, 'remarks' => $remarks ?: null, 'graded_by' => $admin['user_id'], 'updated_at' => now()]);
            audit_tx($tx, 'GRADE', 'Schedule', 'duty_grades', $g['grade_id'], "Changed {$who}'s grade for " . fmt_date($a['duty_date'], 'D M j') . " to {$grade}/100", ['grade' => (int) $g['grade']], ['grade' => $grade]);
        } else {
            $g = $tx->insert('duty_grades', ['assignment_id' => $assignmentId, 'grade' => $grade, 'remarks' => $remarks ?: null, 'graded_by' => $admin['user_id'], 'graded_at' => now()]);
            audit_tx($tx, 'GRADE', 'Schedule', 'duty_grades', $g['grade_id'], "Graded {$who} {$grade}/100 for " . fmt_date($a['duty_date'], 'D M j'), null, ['grade' => $grade]);
        }
    });
}

// ───────────────────────────── home page builder ─────────────────────────────

function section_types(): array
{
    return require ROOT_PATH . '/includes/site_templates.php';
}

/** Icons a How to order step can use, with the name shown in the builder. */
function step_icons(): array
{
    return ['menu-book' => 'Menu', 'cart' => 'Cart', 'bag' => 'Bag', 'cup' => 'Coffee cup', 'oven' => 'Oven', 'truck' => 'Delivery',
        'pin' => 'Map pin', 'building' => 'Building', 'cash' => 'Cash', 'card' => 'Card', 'qr' => 'QR code', 'receipt' => 'Receipt',
        'clock' => 'Clock', 'bell' => 'Bell', 'chat' => 'Chat', 'check' => 'Check', 'star' => 'Star', 'user' => 'Account', 'sparkle' => 'Sparkle'];
}

/** Clean the steps of a How to order section: 2 to 6 steps, each with a title, a short line and a known icon. */
function clean_steps($steps): array
{
    $icons = step_icons();
    $out = [];
    foreach (is_array($steps) ? $steps : [] as $st) {
        if (!is_array($st)) {
            continue;
        }
        $title = clean_text($st['title'] ?? '', 60);
        $text = clean_text($st['text'] ?? '', 200);
        if ($title === '' && $text === '') {
            continue;
        }
        if ($title === '') {
            fail('Give step ' . (count($out) + 1) . ' a title.');
        }
        $icon = (string) ($st['icon'] ?? '');
        $out[] = ['icon' => isset($icons[$icon]) ? $icon : 'check', 'title' => $title, 'text' => $text];
    }
    if (count($out) < 2) {
        fail('How to order needs at least 2 steps.');
    }
    if (count($out) > 6) {
        fail('How to order can have up to 6 steps.');
    }
    return $out;
}

/** Add a section type to the home page. One of each type: adding a removed type brings it back with its content. */
function add_section(array $admin, string $type, string $template): array
{
    $types = section_types();
    if (!isset($types[$type])) {
        fail('Choose a section type.');
    }
    if (!isset($types[$type]['templates'][$template])) {
        $template = array_key_first($types[$type]['templates']);
    }
    return Store::transaction(function (StoreTx $tx) use ($admin, $type, $template, $types) {
        $s = null;
        foreach ($tx->where('site_sections', ['section_type' => $type]) as $x) {
            $s = is_deleted($x) ? $s : $x;
        }
        $max = max(array_merge([0], array_map(fn ($x) => !is_removed($x) ? (int) $x['display_order'] : 0, $tx->all('site_sections'))));
        if ($s && is_archived($s)) {
            fail("A {$types[$type]['label']} section is in Archive. Restore it from the Archive page to bring it back with its content.");
        }
        if ($s) {
            fail("The page already has a {$types[$type]['label']} section. Each type can be added once.");
        }
        // a section that was removed before stays archived; adding the type again starts a new row
        $d = $types[$type]['defaults'];
        $s = $tx->insert('site_sections', ['section_type' => $type, 'template_code' => $template, 'heading' => $d['heading'] ?? null,
            'subheading' => $d['subheading'] ?? null, 'body' => $d['body'] ?? null, 'image_path' => $d['image_path'] ?? null,
            'settings_json' => isset($d['settings']) ? json_encode($d['settings'], JSON_UNESCAPED_UNICODE) : null,
            'display_order' => $max + 1, 'is_visible' => 1, 'updated_by' => $admin['user_id'], 'created_at' => now()]);
        audit_tx($tx, 'CREATE', 'Home page', 'site_sections', $s['section_id'], "Added a {$types[$type]['label']} section");
        return ['section_id' => (int) $s['section_id'], 'restored' => false];
    });
}

function update_section(array $admin, int $id, array $in): void
{
    $types = section_types();
    Store::transaction(function (StoreTx $tx) use ($admin, $id, $in, $types) {
        $s = $tx->find('site_sections', ['section_id' => $id]);
        if (!$s || is_removed($s)) {
            fail('That section was not found.');
        }
        $t = $types[$s['section_type']];
        $changes = ['updated_by' => $admin['user_id'], 'updated_at' => now()];
        if (isset($in['template_code'])) {
            if (!isset($t['templates'][$in['template_code']])) {
                fail('Choose one of the designs.');
            }
            $changes['template_code'] = $in['template_code'];
        }
        foreach (['heading' => 120, 'subheading' => 255, 'body' => 2000] as $k => $max) {
            if (array_key_exists($k, $in)) {
                $v = $k === 'body' ? trim(mb_substr(str_replace("\r", '', (string) $in[$k]), 0, $max)) : clean_text($in[$k], $max);
                $changes[$k] = $v === '' ? null : $v;
            }
        }
        if (array_key_exists('image_path', $in)) {
            $changes['image_path'] = clean_text($in['image_path'], 255) ?: null;
        }
        if (array_key_exists('is_visible', $in)) {
            $changes['is_visible'] = $in['is_visible'] ? 1 : 0;
        }
        if (array_key_exists('settings', $in) && $s['section_type'] === 'STEPS') {
            $set = (array) $in['settings'];
            $in['settings'] = ['steps' => clean_steps($set['steps'] ?? []), 'button_label' => clean_text($set['button_label'] ?? '', 40)];
        }
        if (array_key_exists('settings', $in)) {
            $old = $s['settings_json'] ? (json_decode($s['settings_json'], true) ?: []) : [];
            $changes['settings_json'] = json_encode(array_merge($old, (array) $in['settings']), JSON_UNESCAPED_UNICODE);
        }
        [$o, $n] = diff_rows($s, $changes, ['updated_at', 'updated_by']);
        $tx->update('site_sections', ['section_id' => $id], $changes);
        $what = isset($changes['template_code']) && $changes['template_code'] !== $s['template_code'] ? ' to the ' . $t['templates'][$changes['template_code']]['label'] . ' design'
            : (array_key_exists('is_visible', $changes) && (int) $changes['is_visible'] !== (int) $s['is_visible'] ? ($changes['is_visible'] ? ' (shown)' : ' (hidden)') : '');
        audit_tx($tx, 'UPDATE', 'Home page', 'site_sections', $id, "Changed the {$t['label']} section{$what}", $o, $n);
    });
}

/** Save a carousel slide with its buttons. */
function save_slide(array $in): array
{
    $id = (int) ($in['slide_id'] ?? 0);
    $type = $in['slide_type'] ?? '';
    if (!in_array($type, ['IMAGE', 'VIDEO', 'PRODUCT'], true)) {
        fail('Choose photo, video or product.');
    }
    $fields = [
        'slide_type' => $type, 'heading' => clean_text($in['heading'] ?? '', 120) ?: null, 'body' => clean_text($in['body'] ?? '', 300) ?: null,
        'media_path' => clean_text($in['media_path'] ?? '', 255) ?: null, 'video_url' => clean_text($in['video_url'] ?? '', 255) ?: null,
        'product_id' => (int) ($in['product_id'] ?? 0) ?: null,
        'animation' => in_array($in['animation'] ?? '', ['FADE', 'SLIDE', 'ZOOM', 'KEN_BURNS', 'NONE'], true) ? $in['animation'] : 'FADE',
        'text_position' => in_array($in['text_position'] ?? '', ['LEFT', 'CENTER', 'RIGHT'], true) ? $in['text_position'] : 'LEFT',
        'overlay' => in_array($in['overlay'] ?? '', ['DARK', 'LIGHT', 'NONE'], true) ? $in['overlay'] : 'DARK',
        'duration_seconds' => max(3, min(20, (int) ($in['duration_seconds'] ?? 6))),
        'is_visible' => !empty($in['is_visible']) ? 1 : 0,
    ];
    if ($type === 'IMAGE' && !$fields['media_path']) {
        fail('Upload or choose a photo for the slide.');
    }
    if ($type === 'VIDEO' && !$fields['media_path'] && !$fields['video_url']) {
        fail('Upload a video file or paste a YouTube or MP4 link.');
    }
    if ($fields['video_url'] && !preg_match('#^https?://#i', $fields['video_url'])) {
        fail('The video link must start with https://');
    }
    if ($type === 'PRODUCT' && (!$fields['product_id'] || !isset(catalog()[$fields['product_id']]))) {
        fail('Choose the product to spotlight.');
    }
    $buttons = [];
    foreach (array_slice((array) ($in['buttons'] ?? []), 0, 3) as $b) {
        $label = clean_text($b['label'] ?? '', 40);
        $link = clean_text($b['link_url'] ?? '', 255);
        if ($label === '' && $link === '') {
            continue;
        }
        if ($label === '' || $link === '') {
            fail('Each button needs a label and a link.');
        }
        $buttons[] = ['label' => $label, 'link_url' => $link,
            'button_style' => in_array($b['button_style'] ?? '', ['PRIMARY', 'SECONDARY', 'LIGHT'], true) ? $b['button_style'] : 'PRIMARY'];
    }
    return Store::transaction(function (StoreTx $tx) use ($id, $fields, $buttons) {
        if ($id) {
            $old = $tx->find('carousel_slides', ['slide_id' => $id]);
            if (!$old) {
                fail('That slide was not found.');
            }
            $tx->update('carousel_slides', ['slide_id' => $id], $fields + ['updated_at' => now()]);
        } else {
            $max = max(array_merge([0], array_map(fn ($s) => (int) $s['display_order'], $tx->all('carousel_slides'))));
            $id = (int) $tx->insert('carousel_slides', $fields + ['display_order' => $max + 1, 'created_at' => now()])['slide_id'];
        }
        $tx->update('carousel_slide_buttons', fn ($b) => (int) $b['slide_id'] === $id && !is_removed($b), ['archived_at' => now()]);
        foreach ($buttons as $i => $b) {
            $tx->insert('carousel_slide_buttons', $b + ['slide_id' => $id, 'sort_order' => $i + 1]);
        }
        audit_tx($tx, isset($old) ? 'UPDATE' : 'CREATE', 'Home page', 'carousel_slides', $id, (isset($old) ? 'Edited' : 'Added') . ' the carousel slide ' . ($fields['heading'] ?: "#{$id}"));
        return ['slide_id' => $id];
    });
}

function save_event(array $in): array
{
    $id = (int) ($in['event_id'] ?? 0);
    $title = clean_text($in['title'] ?? '', 120);
    if ($title === '') {
        fail('Name the event.');
    }
    $starts = strtotime((string) ($in['starts_at'] ?? ''));
    if (!$starts) {
        fail('Choose when the event starts.');
    }
    $ends = !empty($in['ends_at']) ? strtotime((string) $in['ends_at']) : null;
    if ($ends && $ends < $starts) {
        fail('The end must be after the start.');
    }
    $fields = ['title' => $title, 'description' => trim(mb_substr((string) ($in['description'] ?? ''), 0, 1000)) ?: null,
        'image_path' => clean_text($in['image_path'] ?? '', 255) ?: null, 'starts_at' => date('Y-m-d H:i:s', $starts),
        'ends_at' => $ends ? date('Y-m-d H:i:s', $ends) : null, 'venue' => clean_text($in['venue'] ?? '', 120) ?: null,
        'button_label' => clean_text($in['button_label'] ?? '', 40) ?: null, 'button_link' => clean_text($in['button_link'] ?? '', 255) ?: null,
        'is_visible' => !empty($in['is_visible']) ? 1 : 0];
    if (($fields['button_label'] === null) !== ($fields['button_link'] === null)) {
        fail('The button needs both a label and a link, or leave both empty.');
    }
    return Store::transaction(function (StoreTx $tx) use ($id, $fields) {
        if ($id) {
            $tx->update('site_events', ['event_id' => $id], $fields + ['updated_at' => now()]);
            audit_tx($tx, 'UPDATE', 'Home page', 'site_events', $id, "Edited the event {$fields['title']}");
        } else {
            $id = (int) $tx->insert('site_events', $fields + ['created_at' => now()])['event_id'];
            audit_tx($tx, 'CREATE', 'Home page', 'site_events', $id, "Added the event {$fields['title']}");
        }
        return ['event_id' => $id];
    });
}

function add_gallery_photo(string $path, string $caption): void
{
    $path = clean_text($path, 255);
    if ($path === '') {
        fail('Upload or choose a photo.');
    }
    Store::transaction(function (StoreTx $tx) use ($path, $caption) {
        $max = max(array_merge([0], array_map(fn ($p) => (int) $p['display_order'], $tx->all('gallery_photos'))));
        $p = $tx->insert('gallery_photos', ['image_path' => $path, 'caption' => clean_text($caption, 150) ?: null, 'display_order' => $max + 1, 'created_at' => now()]);
        audit_tx($tx, 'CREATE', 'Home page', 'gallery_photos', $p['photo_id'], 'Added a gallery photo');
    });
}

/**
 * Save an uploaded file in the uploads folder (lrn-passion/uploads) and return its path, e.g.
 * uploads/latte-art-261201-153012-a1b2c3.jpg. Photos up to 8 MB, videos up to 40 MB.
 */
function store_upload(array $file, string $kind, string $module = 'Home page'): string
{
    if (($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
        $msg = [UPLOAD_ERR_INI_SIZE => 'The file is bigger than the server allows (check upload_max_filesize in php.ini).',
            UPLOAD_ERR_FORM_SIZE => 'The file is too big.', UPLOAD_ERR_NO_FILE => 'Choose a file to upload.'][$file['error'] ?? UPLOAD_ERR_NO_FILE] ?? 'The upload did not finish. Try again.';
        fail($msg);
    }
    $types = $kind === 'video'
        ? ['video/mp4' => 'mp4', 'video/webm' => 'webm']
        : ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp', 'image/gif' => 'gif'];
    $mime = function_exists('mime_content_type') ? (mime_content_type($file['tmp_name']) ?: '') : ($file['type'] ?? '');
    if (!isset($types[$mime])) {
        fail($kind === 'video' ? 'Upload an MP4 or WebM video.' : 'Upload a JPG, PNG, WebP or GIF photo.');
    }
    $limit = $kind === 'video' ? 40 : 8;
    if ($file['size'] > $limit * 1024 * 1024) {
        fail("The file is over {$limit} MB.");
    }
    $base = strtolower(preg_replace('/[^a-z0-9]+/i', '-', pathinfo($file['name'], PATHINFO_FILENAME)));
    // name, upload time and a random part, so two uploads never overwrite each other
    $name = (trim(mb_substr($base, 0, 40), '-') ?: 'upload') . '-' . date('ymd-His') . '-' . bin2hex(random_bytes(3)) . '.' . $types[$mime];
    $dir = ROOT_PATH . '/' . UPLOADS_DIR;
    if (!is_dir($dir)) {
        mkdir($dir, 0775, true);
    }
    $ok = is_uploaded_file($file['tmp_name']) ? move_uploaded_file($file['tmp_name'], "$dir/$name") : copy($file['tmp_name'], "$dir/$name");
    if (!$ok) {
        fail('The server could not save the file. Check that the web server can write to the ' . UPLOADS_DIR . ' folder.');
    }
    Store::transaction(function (StoreTx $tx) use ($name, $kind, $module) {
        audit_tx($tx, 'CREATE', $module, null, null, "Uploaded the {$kind} {$name}");
    });
    return UPLOADS_DIR . '/' . $name;
}

/** Photos the admin can pick: product photos and everything uploaded. */
function media_library(string $kind = 'image'): array
{
    $out = [];
    $dirs = $kind === 'video' ? [UPLOADS_DIR, 'assets/media'] : [UPLOADS_DIR, 'assets/images/products', 'assets/images'];
    $ext = $kind === 'video' ? ['mp4', 'webm'] : ['jpg', 'jpeg', 'png', 'webp', 'gif'];
    foreach ($dirs as $d) {
        foreach (glob(ROOT_PATH . "/$d/*") ?: [] as $f) {
            if (is_file($f) && in_array(strtolower(pathinfo($f, PATHINFO_EXTENSION)), $ext, true)) {
                $out[] = ['path' => "$d/" . basename($f), 'name' => basename($f), 'time' => filemtime($f)];
            }
        }
    }
    // uploads first, newest first; then the built-in images
    usort($out, fn ($a, $b) => [str_starts_with($b['path'], UPLOADS_DIR . '/'), $b['time']] <=> [str_starts_with($a['path'], UPLOADS_DIR . '/'), $a['time']]);
    return $out;
}

// ───────────────────────────── users ─────────────────────────────

/**
 * Admins create Staff, Supervisor and Admin accounts (never customer-only ones) and can add those roles to an
 * existing account. The Customer role belongs to people who signed up, and stays with them.
 */
function save_user(array $admin, array $in): array
{
    $id = (int) ($in['user_id'] ?? 0);
    $first = clean_name($in['first_name'] ?? '', 'first name');
    $last = clean_name($in['last_name'] ?? '', 'last name');
    $email = clean_email($in['email'] ?? '');
    if (email_taken($email, $id ?: null)) {
        fail('Another account already uses that e-mail.');
    }
    $phone = clean_phone($in['contact_number'] ?? '');
    $status = in_array($in['account_status'] ?? 'ACTIVE', ['ACTIVE', 'INACTIVE', 'SUSPENDED'], true) ? $in['account_status'] : 'ACTIVE';
    $want = array_values(array_intersect(array_map('strval', (array) ($in['roles'] ?? [])), ['STAFF', 'SUPERVISOR', 'ADMIN']));
    foreach ($want as $code) {
        if (!role_id_of($code)) {   // a database made before this role existed
            fail('The ' . ROLE_LABELS[$code] . ' role is not in the database yet. Run database/add-supervisor-role.sql once in SSMS, then try again.');
        }
    }
    $pw = (string) ($in['password'] ?? '');
    if (!$id) {
        if (!$want) {
            fail('Give the account at least one role: Staff, Supervisor or Admin. Customers create their own accounts by signing up.');
        }
        require_password_rules($pw);
    } elseif ($pw !== '') {
        require_password_rules($pw);
    }
    $scholar = null;
    if (!empty($in['is_scholar']) && in_array('STAFF', $want, true)) {
        $batch = row_by('scholar_batches', 'batch_id', (int) ($in['batch_id'] ?? 0));
        $no = strtoupper(clean_text($in['scholar_no'] ?? '', 30));
        if (!$batch) {
            fail('Choose the scholar\'s batch.');
        }
        if ($no === '') {
            fail('Enter the scholar ID, like SCH-2026B-010.');
        }
        if (!preg_match('/^[A-Z0-9][A-Z0-9-]{2,29}$/', $no)) {
            fail('The scholar ID can only have letters, numbers and dashes, like SCH-2026B-010.');
        }
        $ts = $in['training_start'] ?? $batch['start_date'];
        $te = $in['training_end'] ?? $batch['end_date'];
        if (!$ts || !$te || $te <= $ts) {
            fail('The training end must be after the start.');
        }
        $scholar = ['batch_id' => (int) $batch['batch_id'], 'scholar_no' => $no, 'training_start' => $ts, 'training_end' => $te,
            'training_status' => in_array($in['training_status'] ?? '', ['IN_TRAINING', 'ON_LEAVE', 'GRADUATED', 'DROPPED'], true) ? $in['training_status'] : 'IN_TRAINING',
            'remarks' => clean_text($in['scholar_remarks'] ?? '', 500) ?: null];
        foreach (live_rows('scholars') as $s) {
            if ($s['scholar_no'] === $no && (int) $s['user_id'] !== $id) {
                fail("The scholar ID {$no} is already used.");
            }
        }
    }
    return Store::transaction(function (StoreTx $tx) use ($admin, $id, $first, $last, $email, $phone, $status, $want, $pw, $scholar) {
        $now = now();
        if ($id === (int) $admin['user_id'] && $status !== 'ACTIVE') {
            fail('You can\'t deactivate your own account.');
        }
        if ($id) {
            $old = $tx->find('users', ['user_id' => $id]);
            if (!$old) {
                fail('That account was not found.');
            }
            $changes = ['first_name' => $first, 'last_name' => $last, 'email' => $email, 'contact_number' => $phone, 'account_status' => $status, 'updated_at' => $now];
            if ($pw !== '') {
                $changes['password_hash'] = password_hash($pw, PASSWORD_DEFAULT);
            }
            [$o, $n] = diff_rows($old, $changes);
            $tx->update('users', ['user_id' => $id], $changes);
        } else {
            $u = $tx->insert('users', ['first_name' => $first, 'last_name' => $last, 'email' => $email, 'contact_number' => $phone,
                'password_hash' => password_hash($pw, PASSWORD_DEFAULT), 'account_status' => $status, 'created_by' => $admin['user_id'], 'created_at' => $now]);
            $id = (int) $u['user_id'];
            $o = null;
            $n = ['email' => $email];
        }
        // roles: Staff, Supervisor and Admin follow the checkboxes; Customer is never added or removed here
        foreach (['STAFF', 'SUPERVISOR', 'ADMIN'] as $code) {
            $rid = role_id_of($code);
            $link = live_find($tx, 'user_roles', ['user_id' => $id, 'role_id' => $rid]);
            $on = in_array($code, $want, true);
            if ($on && !$link) {
                // giving a role back adds a new row; the old one stays archived as history
                $tx->insert('user_roles', ['user_id' => $id, 'role_id' => $rid, 'assigned_by' => $admin['user_id'], 'assigned_at' => $now]);
            } elseif (!$on && $link) {
                if ($code === 'ADMIN' && $id === (int) $admin['user_id']) {
                    fail('You can\'t remove your own Admin role.');
                }
                $tx->update('user_roles', ['user_role_id' => $link['user_role_id']], ['archived_at' => $now]);
            }
        }
        $activeRoles = array_filter($tx->where('user_roles', ['user_id' => $id]), fn ($l) => !is_removed($l));
        if (!$activeRoles) {
            fail('An account needs at least one role.');
        }
        $admins = 0;
        foreach ($tx->all('user_roles') as $l) {
            if ((int) $l['role_id'] === role_id_of('ADMIN') && !is_removed($l)) {
                $u = $tx->find('users', ['user_id' => $l['user_id']]);
                if ($u && $u['account_status'] === 'ACTIVE' && !is_removed($u)) {
                    $admins++;
                }
            }
        }
        if ($admins < 1) {
            fail('Passion needs at least one active admin.');
        }
        if ($scholar) {
            $s = live_find($tx, 'scholars', ['user_id' => $id]);
            if ($s) {
                $tx->update('scholars', ['scholar_id' => $s['scholar_id']], $scholar + ['updated_at' => $now]);
            } else {
                $tx->insert('scholars', $scholar + ['user_id' => $id, 'created_at' => $now]);
            }
        }
        $roleText = implode(' + ', array_map(fn ($c) => ROLE_LABELS[$c], $want)) ?: 'Customer only';
        audit_tx($tx, $o === null ? 'CREATE' : 'UPDATE', 'Users', 'users', $id, ($o === null ? 'Created the account of ' : 'Edited the account of ') . "{$first} {$last} ({$roleText})", $o, $n);
        return ['user_id' => $id];
    });
}

// ───────────────────────────── settings ─────────────────────────────

const EDITABLE_SETTINGS = [
    'cafe_name' => 100, 'cafe_tagline' => 200, 'cafe_address' => 255, 'cafe_building' => 10, 'cafe_phone' => 30, 'cafe_email' => 150, 'cafe_hours' => 60,
    'cafe_lat' => 20, 'cafe_lng' => 20, 'social_facebook' => 255, 'social_instagram' => 255,
    'delivery_fee_outside' => 10, 'delivery_fee_lrn' => 10, 'delivery_min_outside' => 10,
    'delivery_outside_enabled' => 1, 'delivery_lrn_enabled' => 1, 'online_payment_enabled' => 1, 'email_receipts_enabled' => 1, 'cafe_open_days' => 20,
];

/**
 * Set one date on the opening calendar. $in: date, type CLOSED | HALF_DAY | OPEN | USUAL, open_time / close_time
 * ('HH:MM', for a half day or an opening on a usual day off), reason (SPECIAL_DAY_REASONS key) and note.
 * Soft-delete rule: the date's current row is archived and a new row is added for every change; USUAL only
 * archives it, so the date goes back to the usual opening days.
 */
function save_special_day(array $admin, array $in): array
{
    $date = (string) ($in['date'] ?? '');
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) || !strtotime($date)) {
        fail('Choose a date.');
    }
    if ($date < today()) {
        fail('Past days stay as they were.');
    }
    $type = strtoupper((string) ($in['type'] ?? ''));
    if (!in_array($type, ['CLOSED', 'HALF_DAY', 'OPEN', 'USUAL'], true)) {
        fail('Choose what kind of day it is.');
    }
    [$usualOpen, $usualClose] = cafe_times();
    $from = $to = null;
    if ($type === 'HALF_DAY' || $type === 'OPEN') {
        $from = preg_match('/^\d{2}:\d{2}$/', (string) ($in['open_time'] ?? '')) ? $in['open_time'] : $usualOpen;
        $to = preg_match('/^\d{2}:\d{2}$/', (string) ($in['close_time'] ?? '')) ? $in['close_time'] : $usualClose;
        if ($from >= $to) {
            fail('The closing time must be after the opening time.');
        }
        if ($type === 'HALF_DAY' && $from === $usualOpen && $to === $usualClose) {
            fail('A half day needs shorter hours than usual. Change the opening or closing time.');
        }
    }
    $reason = strtoupper((string) ($in['reason'] ?? ''));
    $reason = isset(SPECIAL_DAY_REASONS[$reason]) ? $reason : null;
    $note = clean_text((string) ($in['note'] ?? ''), 100) ?: null;
    $label = fmt_date($date, 'D, M j, Y');
    Store::transaction(function (StoreTx $tx) use ($admin, $date, $type, $from, $to, $reason, $note, $label) {
        $row = live_find($tx, 'cafe_special_days', ['special_date' => $date]);
        if ($row) {
            $tx->update('cafe_special_days', ['special_day_id' => $row['special_day_id']], ['archived_at' => now()]);
        }
        if ($type === 'USUAL') {
            if ($row) {
                audit_tx($tx, 'ARCHIVE', 'Settings', 'cafe_special_days', $row['special_day_id'], "{$label} back to the usual opening days");
            }
            return;
        }
        $new = $tx->insert('cafe_special_days', ['special_date' => $date, 'day_type' => $type,
            'open_time' => $from ? $from . ':00' : null, 'close_time' => $to ? $to . ':00' : null,
            'reason' => $reason, 'note' => $note, 'created_by' => $admin['user_id'], 'created_at' => now()]);
        $what = ['CLOSED' => "Closed all day on {$label}",
                 'HALF_DAY' => "Half day on {$label} (" . date('g:i A', strtotime($from)) . ' – ' . date('g:i A', strtotime($to)) . ')',
                 'OPEN' => "Open on {$label}"][$type];
        $why = array_filter([$reason ? SPECIAL_DAY_REASONS[$reason] : null, $note]);
        audit_tx($tx, $row ? 'UPDATE' : 'CREATE', 'Settings', 'cafe_special_days', $new['special_day_id'], $what . ($why ? ' — ' . implode(': ', $why) : ''));
    });
    return cafe_special_days();
}

/** Validate the Café details social links (all optional, up to 10) and return them as JSON for the social_links setting. */
function clean_social_links($links): string
{
    if (is_string($links)) {
        $links = json_decode($links, true);
    }
    $out = [];
    foreach (array_values((array) $links) as $i => $l) {
        $url = trim((string) ($l['url'] ?? ''));
        $platform = (string) ($l['platform'] ?? 'other');
        $label = clean_text($l['label'] ?? '', 30);
        if ($url === '' && $label === '') {
            continue;   // an empty row is simply left out
        }
        $n = $i + 1;
        if (!isset(SOCIAL_PLATFORMS[$platform])) {
            fail("Choose the platform for link {$n}.");
        }
        if ($platform === 'other' && $label === '') {
            fail("Name link {$n}, for example Pinterest or our blog.");
        }
        if ($url === '') {
            fail('Paste the link for ' . ($platform === 'other' ? $label : SOCIAL_PLATFORMS[$platform]) . '.');
        }
        if (!preg_match('#^https?://#i', $url)) {
            $url = 'https://' . $url;
        }
        if (strlen($url) > 255 || !filter_var($url, FILTER_VALIDATE_URL) || !preg_match('#^https?://[^/\s]+\.[a-z]{2,}#i', $url)) {
            fail('The link for ' . ($platform === 'other' ? $label : SOCIAL_PLATFORMS[$platform]) . ' isn\'t a web address. Paste the full link, like https://www.facebook.com/yourpage.');
        }
        $out[] = ['platform' => $platform, 'label' => $platform === 'other' ? $label : '', 'url' => $url];
    }
    if (count($out) > 10) {
        fail('Up to 10 links.');
    }
    $json = json_encode($out, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    if (mb_strlen($json) > 1000) {
        fail('The links are too long together. Use shorter links or fewer of them.');
    }
    return $json;
}

function save_settings(array $admin, array $in): void
{
    $vals = [];
    foreach (EDITABLE_SETTINGS as $k => $max) {
        if (!array_key_exists($k, $in)) {
            continue;
        }
        $v = clean_text($in[$k], $max);
        if (in_array($k, ['delivery_fee_outside', 'delivery_fee_lrn', 'delivery_min_outside'], true) && (!is_numeric($v) || (float) $v < 0)) {
            fail('Fees and minimums must be numbers (0 or more).');
        }
        if (in_array($k, ['cafe_lat', 'cafe_lng'], true) && $v !== '' && !is_numeric($v)) {
            fail('The café location must be a latitude and longitude, like 15.0286 and 120.6898.');
        }
        if ($k === 'cafe_building' && !in_array($v, array_column(lrn_map(), 'code'), true)) {
            fail('Choose the building the café is in.');
        }
        if ($k === 'cafe_email' && $v !== '') {
            $v = clean_email($v);
        }
        if ($k === 'cafe_phone' && $v !== '') {
            $v = clean_phone($v, true);
        }
        if (in_array($k, ['cafe_name', 'cafe_address'], true) && mb_strlen($v) < 3) {
            fail($k === 'cafe_name' ? 'Enter the café name.' : 'Enter the café address.');
        }
        $vals[$k] = $v;
    }
    if (isset($in['open_time'], $in['close_time'])) {
        if (!preg_match('/^\d{2}:\d{2}$/', (string) $in['open_time']) || !preg_match('/^\d{2}:\d{2}$/', (string) $in['close_time'])) {
            fail('Enter the opening and closing time.');
        }
        if ($in['close_time'] <= $in['open_time']) {
            fail('Closing time must be after opening time.');
        }
        // the usual opening days (ISO weekdays), sent as open_weekdays[]
        $days = array_values(array_unique(array_filter(array_map('intval', (array) ($in['open_weekdays'] ?? [])), fn ($d) => $d >= 1 && $d <= 7)));
        sort($days);
        if (!$days) {
            fail('Choose at least one day the café opens. To close for a few days, mark them on the calendar instead.');
        }
        $vals['cafe_open_days'] = implode(',', $days);
        $vals['cafe_hours'] = weekdays_text($days) . '|' . $in['open_time'] . '|' . $in['close_time'];
    }
    if (array_key_exists('social_links', $in)) {
        $vals['social_links'] = clean_social_links($in['social_links']);
        $vals['social_facebook'] = '';    // the old two fields are replaced by the list
        $vals['social_instagram'] = '';
    }
    Store::transaction(function (StoreTx $tx) use ($admin, $vals) {
        $old = [];
        $new = [];
        foreach ($vals as $k => $v) {
            $s = $tx->find('system_settings', ['setting_key' => $k]);
            if ($s && (string) $s['setting_value'] === (string) $v) {
                continue;
            }
            $old[$k] = $s['setting_value'] ?? null;
            $new[$k] = $v;
            if ($s) {
                $tx->update('system_settings', ['setting_key' => $k], ['setting_value' => $v, 'updated_by' => $admin['user_id'], 'updated_at' => now()]);
            } else {
                $tx->insert('system_settings', ['setting_key' => $k, 'setting_value' => $v, 'updated_by' => $admin['user_id'], 'updated_at' => now()]);
            }
        }
        if ($new) {
            audit_tx($tx, 'UPDATE', 'Settings', 'system_settings', null, 'Changed ' . implode(', ', array_map(fn ($k) => str_replace('_', ' ', $k), array_keys($new))), $old, $new);
        }
    });
}

/**
 * Star or un-star a product for the customer. Starring adds a row; un-starring archives it (soft delete), so
 * starring the same product again later adds a new row.
 */
function set_favorite(array $me, int $productId, bool $on): array
{
    Store::transaction(function (StoreTx $tx) use ($me, $productId, $on) {
        $p = $tx->find('products', ['product_id' => $productId]);
        if (!$p || is_removed($p)) {
            fail('That product is no longer on the menu.');
        }
        $row = live_find($tx, 'customer_favorites', ['user_id' => (int) $me['user_id'], 'product_id' => $productId]);
        if ($on && !$row) {
            $tx->insert('customer_favorites', ['user_id' => (int) $me['user_id'], 'product_id' => $productId, 'created_at' => now()]);
        } elseif (!$on && $row) {
            $tx->update('customer_favorites', ['favorite_id' => $row['favorite_id']], ['archived_at' => now()]);
        }
    });
    return favorite_product_ids((int) $me['user_id']);
}
