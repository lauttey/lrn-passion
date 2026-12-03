<?php
/**
 * The AI assistant's tools: the ONLY way the assistant can see data.
 *
 * - Read only. Every tool here just reads (through the same query functions the pages use) and returns a
 *   small, trimmed answer. Nothing here creates, changes or deletes anything; there is no Store::transaction,
 *   no insert/update and no SQL. The AI never sees the database, table names or connection settings.
 * - Role based. Each tool lists the roles that may use it. The AI is told about every tool (so it can pick the
 *   right one), but assistant_run_tool() checks the person's roles before running it. When they may not use it,
 *   the tool doesn't run and the answer is a fixed "You need to be … to see …; I can still help you with …"
 *   (assistant_denied()). An account with several roles gets the tools of all of them.
 *     GUEST     everyone, signed in or not
 *     CUSTOMER  the customer's own orders, favorites and notifications
 *     STAFF     the order queue, any order by number, stock, their own schedule and grades
 *     ADMIN     sales, order history, staff, schedules and grades of anyone, stock movements, accounts
 *   A tool lists every role that may use it, e.g. ['STAFF', 'ADMIN'] for the order queue and stock, which both
 *   staff and admins see in the app; ['STAFF'] alone for "my schedule" (admins have no duties of their own).
 * - Privacy. Answers only carry the fields listed in each tool (never password hashes, payment provider ids,
 *   map coordinates or other people's details unless the role is meant to see them).
 *
 * To add a tool: add an entry to assistant_tools() with name, roles, description, params (JSON schema
 * properties) and run (fn (array $args, ?array $me): array). Keep it read only and trim what it returns.
 */

/** Roles the person holds for the assistant: always GUEST, plus their account roles. */
function assistant_roles(?array $me): array
{
    $roles = ['GUEST'];
    if ($me) {
        $codes = user_role_codes((int) $me['user_id']);
        foreach (['CUSTOMER', 'STAFF', 'ADMIN'] as $r) {
            if (in_array($r, $codes, true)) {
                $roles[] = $r;
            }
        }
    }
    return $roles;
}

/** Every tool. */
function assistant_tools(): array
{
    static $tools = null;
    if ($tools !== null) {
        return $tools;
    }
    $str = fn (string $d, array $extra = []) => ['type' => 'string', 'description' => $d] + $extra;
    $int = fn (string $d, array $extra = []) => ['type' => 'integer', 'description' => $d] + $extra;
    $bool = fn (string $d) => ['type' => 'boolean', 'description' => $d];

    return $tools = [
        // ───────────────────────────── everyone ─────────────────────────────
        'cafe_info' => [
            'roles' => ['GUEST'],
            'description' => 'The café\'s details: name, what it is, address, phone, e-mail, social links, how to order, payment options and delivery areas, fees and minimum order.',
            'params' => [],
            'run' => fn () => at_cafe_info(),
        ],
        'opening_hours' => [
            'roles' => ['GUEST'],
            'description' => 'Whether the café is open right now, its usual hours, and the hours of each day from a start date (closed days, half days and the reason).',
            'params' => ['from_date' => $str('First day to list, YYYY-MM-DD (default today)'), 'days' => $int('How many days to list, 1-31 (default 7)')],
            'run' => fn ($a) => at_opening_hours($a),
        ],
        'menu' => [
            'roles' => ['GUEST'],
            'description' => 'Anything about the products on the menu: prices, descriptions, sizes, add-on options, freshness / shelf life / expiration (how long a baked item stays good after baking, made to order or baked in batches, baking time) and whether each is available right now. Search by name or category for full details.',
            'params' => ['category' => $str('Category name, e.g. Breads, Coffee (optional)'), 'search' => $str('Word to look for, e.g. croissant (optional)'),
                'available_only' => $bool('Only products that can be ordered right now')],
            'run' => fn ($a) => at_menu($a),
        ],
        'events' => [
            'roles' => ['GUEST'],
            'description' => 'Upcoming events and news shown on the website.',
            'params' => [],
            'run' => fn () => at_events(),
        ],

        // ───────────────────────────── anyone signed in ─────────────────────────────
        'my_account' => [
            'topic' => 'your account details',
            'roles' => ['CUSTOMER', 'STAFF', 'ADMIN'],
            'description' => 'The signed-in person\'s OWN account: name, e-mail, phone, roles, member since, last sign-in, and their scholar details if they are staff. Use for "what\'s my name / e-mail / role".',
            'params' => [],
            'run' => fn ($a, $me) => at_my_account($me),
        ],

        // ───────────────────────────── customers ─────────────────────────────
        'my_orders' => [
            'topic' => 'your orders',
            'roles' => ['CUSTOMER'],
            'description' => 'The signed-in customer\'s own orders, newest first, with status, type, total and items.',
            'params' => ['which' => $str('ongoing, past or all (default all)', ['enum' => ['ongoing', 'past', 'all']]), 'limit' => $int('How many, 1-20 (default 5)')],
            'run' => fn ($a, $me) => at_my_orders($a, $me),
        ],
        'my_order' => [
            'topic' => 'order details',
            'roles' => ['CUSTOMER'],
            'description' => 'Details of one of the customer\'s own orders by order number: progress steps with times, items, delivery and payment.',
            'params' => ['order_number' => $str('Order number, e.g. PSN-261202-0014 (the last digits are enough)')],
            'required' => ['order_number'],
            'run' => fn ($a, $me) => at_my_order($a, $me),
        ],
        'my_favorites' => [
            'topic' => 'your favorites',
            'roles' => ['CUSTOMER'],
            'description' => 'Products the customer starred as favorites, with price and availability now.',
            'params' => [],
            'run' => fn ($a, $me) => at_my_favorites($me),
        ],
        'my_notifications' => [
            'topic' => 'your notifications',
            'roles' => ['CUSTOMER'],
            'description' => 'The customer\'s latest notifications (order updates, messages).',
            'params' => ['limit' => $int('How many, 1-15 (default 8)')],
            'run' => fn ($a, $me) => at_my_notifications($a, $me),
        ],

        // ───────────────────────────── staff (and admins) ─────────────────────────────
        'order_queue' => [
            'topic' => 'the live order board',
            'roles' => ['STAFF', 'ADMIN'],
            'description' => 'The live order board: orders waiting, being prepared and ready, with items, type and minutes since placed; plus how many were finished today.',
            'params' => [],
            'run' => fn ($a, $me) => at_order_queue($me),
        ],
        'find_order' => [
            'topic' => 'other people\'s orders',
            'roles' => ['STAFF', 'ADMIN'],
            'description' => 'Any order by order number (online or POS): customer name and contact number, items, status steps, delivery and payment.',
            'params' => ['order_number' => $str('Order number or its last digits')],
            'required' => ['order_number'],
            'run' => fn ($a) => at_find_order($a),
        ],
        'stock' => [
            'topic' => 'stock levels',
            'roles' => ['STAFF', 'ADMIN'],
            'description' => 'Staff-only inventory: exact ready and frozen piece counts, low stock, and the expiry time of specific batches. For general product questions (price, freshness, availability) use menu instead.',
            'params' => ['search' => $str('Word in the product name (optional)'), 'only_low_or_expiring' => $bool('Only products that are low, sold out or have batches expiring soon')],
            'run' => fn ($a) => at_stock($a),
            // someone who may not see stock still gets the public product facts (shelf life, availability)
            'public_fallback' => fn ($a) => at_menu(['search' => (string) ($a['search'] ?? '')]),
        ],
        'my_schedule' => [
            'topic' => 'your own duty schedule (admins: ask for the staff schedule)',
            'roles' => ['STAFF'],
            'description' => 'The signed-in staff member\'s own duties for a week: dates, shift, stations and grade.',
            'params' => ['week_of' => $str('Any date in the week, YYYY-MM-DD (default this week)')],
            'run' => fn ($a, $me) => at_schedule($a, (int) $me['user_id'], (int) $me['user_id']),
        ],
        'my_grades' => [
            'topic' => 'your own duty grades (admins: ask for a staff member\'s grades)',
            'roles' => ['STAFF'],
            'description' => 'The signed-in staff member\'s own grade summary: average, highest, lowest, by month, station and shift, and recent grades.',
            'params' => ['month' => $str('Only this month, YYYY-MM (optional)'), 'from_date' => $str('Range start YYYY-MM-DD (optional)'), 'to_date' => $str('Range end YYYY-MM-DD (optional)')],
            'run' => fn ($a, $me) => at_grade_summary((int) $me['user_id'], $a),
        ],

        // ───────────────────────────── admins ─────────────────────────────
        'sales_summary' => [
            'topic' => 'sales numbers',
            'roles' => ['ADMIN'],
            'description' => 'Café numbers for the last N days (today included): revenue, orders, cancelled, average order, compared with the N days before; by type, channel, payment method and hour; top products; wasted pieces; ratings; and every staff member\'s average grade (use this to compare or rank staff).',
            'params' => ['days' => $int('Number of days, 1-365 (default 7)')],
            'run' => fn ($a) => at_sales_summary($a),
        ],
        'order_history' => [
            'topic' => 'the order history',
            'roles' => ['ADMIN'],
            'description' => 'Finished orders (complete, rated, cancelled) with filters, newest first, and their total sales.',
            'params' => ['from_date' => $str('YYYY-MM-DD (optional)'), 'to_date' => $str('YYYY-MM-DD (optional)'),
                'status' => $str('DONE or CANCELLED (optional)', ['enum' => ['DONE', 'CANCELLED']]),
                'type' => $str('DELIVERY, PICKUP or DINE_IN (optional)', ['enum' => ['DELIVERY', 'PICKUP', 'DINE_IN']]),
                'source' => $str('ONLINE or POS (optional)', ['enum' => ['ONLINE', 'POS']]),
                'search' => $str('Order number, customer name or phone (optional)'), 'limit' => $int('How many to list, 1-30 (default 10)')],
            'run' => fn ($a) => at_order_history($a),
        ],
        'staff_ranking' => [
            'topic' => 'staff grades',
            'roles' => ['ADMIN'],
            'description' => 'Every staff member\'s average duty grade over the last N days, best first. Use for "who has the best/lowest grades".',
            'params' => ['days' => $int('Number of days, 1-365 (default 30)')],
            'run' => fn ($a) => at_staff_ranking($a),
        ],
        'staff_list' => [
            'topic' => 'the staff list',
            'roles' => ['STAFF', 'ADMIN'],
            'description' => 'Who the staff members (scholars) are: names and batch. Admins also get scholar number, training status and dates, and account status. Use for "who are the other staff / who works here".',
            'params' => [],
            'run' => fn ($a, $me) => at_staff_list(has_role('ADMIN', $me)),
        ],
        'staff_schedule' => [
            'topic' => 'the staff schedule',
            'roles' => ['STAFF', 'ADMIN'],
            'description' => 'The café duty schedule of a week, for all staff or one person: who works which day, shift and stations (like the Café schedule page). Grades: admins see everyone\'s; staff only their own.',
            'params' => ['week_of' => $str('Any date in the week, YYYY-MM-DD (default this week)'), 'name' => $str('Staff name or part of it (optional)')],
            'run' => fn ($a, $me) => at_staff_schedule($a, $me),
        ],
        'staff_grades' => [
            'topic' => 'staff grades',
            'roles' => ['ADMIN'],
            'description' => 'A staff member\'s grade summary by name: average, highest, lowest, compared with the café average, by month, station and shift, recent grades.',
            'params' => ['name' => $str('Staff name or part of it'), 'month' => $str('Only this month, YYYY-MM (optional)'),
                'from_date' => $str('Range start YYYY-MM-DD (optional)'), 'to_date' => $str('Range end YYYY-MM-DD (optional)')],
            'required' => ['name'],
            'run' => fn ($a) => at_staff_grades($a),
        ],
        'stock_movements' => [
            'topic' => 'stock movements',
            'roles' => ['ADMIN'],
            'description' => 'Latest stock movements (baked, sold, moved, wasted, adjusted) with who did it.',
            'params' => ['search' => $str('Word in the product name (optional)'), 'limit' => $int('How many, 1-40 (default 15)')],
            'run' => fn ($a) => at_stock_movements($a),
        ],
        'find_account' => [
            'topic' => 'user accounts',
            'roles' => ['ADMIN'],
            'description' => 'Admin only: look up OTHER people\'s accounts by name or e-mail: name, e-mail, roles, status and last sign-in (no passwords). For the person\'s own account use my_account.',
            'params' => ['search' => $str('Name or e-mail (part is enough)')],
            'required' => ['search'],
            'run' => fn ($a) => at_find_account($a),
        ],
    ];
}

/** Every tool, in the format Groq expects (the role check happens when one runs). */
function assistant_tool_specs(): array
{
    $out = [];
    foreach (assistant_tools() as $name => $t) {
        $params = ['type' => 'object', 'properties' => $t['params'] ?: new stdClass()];
        if (!empty($t['required'])) {
            $params['required'] = $t['required'];
        }
        $out[] = ['type' => 'function', 'function' => ['name' => $name, 'description' => $t['description'], 'parameters' => $params]];
    }
    return $out;
}

/** Run one tool for this person (role checked again here) and return its answer. */
function assistant_run_tool(string $name, array $args, ?array $me): array
{
    $t = assistant_tools()[$name] ?? null;
    if (!$t) {
        return ['error' => "There is no tool called {$name}."];
    }
    if (!array_intersect($t['roles'], assistant_roles($me))) {
        $out = ['denied' => true, 'message' => assistant_denied($t, $me)];
        if (isset($t['public_fallback'])) {
            // not a dead end: hand back what anyone may know, and let the AI answer from that if it can
            $out['partly_allowed'] = true;
            $out['note'] = 'This person may NOT see exact piece counts, stock numbers or batch expiry times: never state or guess them. '
                . 'They may see the public facts below (availability, shelf life, prices). Answer the parts those facts cover, '
                . 'and for any part about exact counts or batch expiry, give the message above.';
            $out['public'] = ($t['public_fallback'])($args);
        }
        return $out;
    }
    foreach ($t['required'] ?? [] as $r) {
        if (trim((string) ($args[$r] ?? '')) === '') {
            return ['error' => "Missing {$r}."];
        }
    }
    try {
        return $t['run']($args, $me);
    } catch (UserError $e) {
        return ['error' => $e->getMessage()];
    } catch (Throwable $e) {
        error_log("Assistant tool {$name}: " . $e->getMessage());
        return ['error' => 'That information could not be read right now.'];
    }
}

/** The fixed answer when a tool needs a role the person doesn't have. */
function assistant_denied(array $tool, ?array $me): string
{
    $names = array_map(fn ($r) => ['CUSTOMER' => 'a customer', 'STAFF' => 'staff', 'ADMIN' => 'an admin'][$r] ?? strtolower($r), $tool['roles']);
    $as = count($tool['roles']) >= 3 ? '' : ' as ' . implode(' or ', $names);   // any account at all: just "signed in"
    $msg = 'You need to be signed in' . $as . ' to see ' . ($tool['topic'] ?? 'that') . '.';
    if (!$me) {
        $msg .= ' Use Sign in at the top of the page, or create a free account there.';
    }
    return $msg . ' I can still help you with ' . assistant_can_help($me) . '.';
}

/** What this person can ask about, in words. */
function assistant_can_help(?array $me): string
{
    $roles = assistant_roles($me);
    $can = ['the menu and prices', 'what\'s available today', 'opening hours', 'delivery', 'events'];
    if ($me) {
        $can[] = 'your account details';
    }
    if (in_array('CUSTOMER', $roles, true)) {
        $can[] = 'your orders, favorites and notifications';
    }
    if (array_intersect(['STAFF', 'ADMIN'], $roles)) {
        $can[] = 'the order board, any order by number, stock, and who is on the staff schedule';
    }
    if (in_array('STAFF', $roles, true)) {
        $can[] = 'your schedule and grades';
    }
    if (in_array('ADMIN', $roles, true)) {
        $can[] = 'sales, order history, staff schedules and grades, stock movements and accounts';
    }
    $last = array_pop($can);
    return implode(', ', $can) . ($can ? ', and ' : '') . $last;
}

// ───────────────────────────── helpers ─────────────────────────────

function at_date(?string $v, string $default): string
{
    $v = trim((string) $v);
    return preg_match('/^\d{4}-\d{2}-\d{2}$/', $v) && strtotime($v) ? $v : $default;
}

function at_int($v, int $default, int $min, int $max): int
{
    return is_numeric($v) ? max($min, min($max, (int) $v)) : $default;
}

function at_time(?string $at): ?string
{
    return $at ? date('D M j, g:i A', strtotime($at)) : null;
}

/** Find an order by number or its last digits (e.g. "0014"). Most recent match wins. */
function at_order_by_number(string $num, ?int $customerId = null): ?array
{
    $num = strtoupper(trim($num));
    if ($num === '') {
        return null;
    }
    $hits = array_filter(rows('orders'), function ($o) use ($num, $customerId) {
        if ($customerId !== null && (int) $o['customer_id'] !== $customerId) {
            return false;
        }
        $n = strtoupper($o['order_number']);
        return $n === $num || str_ends_with($n, '-' . ltrim($num, '-')) || str_ends_with($n, $num);
    });
    usort($hits, fn ($a, $b) => strcmp($b['created_at'], $a['created_at']));
    return $hits[0] ?? null;
}

/**
 * What an order's status means, in plain words, so the AI reports it exactly and never guesses from the order type
 * (a delivery order is only on its way once its status is "Out for delivery").
 */
function at_status_meaning(array $o): string
{
    $code = status_code((int) $o['status_id']);
    $type = $o['order_type'];
    return match ($code) {
        'AWAITING_PAYMENT' => 'Waiting for the online payment; the café has not started it yet.',
        'PLACED' => 'Received and waiting for the café to start it. Not being prepared yet' . ($type === 'DELIVERY' ? ', and not out for delivery.' : '.'),
        'PREPARING' => 'Being prepared right now. Not ready yet' . ($type === 'DELIVERY' ? ', and not out for delivery yet.' : '.'),
        'READY' => ['DELIVERY' => 'Out for delivery: a runner is bringing it now.', 'PICKUP' => 'Ready: waiting at the counter to be picked up.',
            'DINE_IN' => 'Ready: being served at the table.'][$type] ?? 'Ready.',
        'COMPLETED' => ['DELIVERY' => 'Done: it was delivered.', 'PICKUP' => 'Done: it was picked up.', 'DINE_IN' => 'Done: it was served.'][$type] ?? 'Done.',
        'RATED' => 'Done, and the customer rated it.',
        'CANCELLED' => 'Cancelled.' . ($o['cancel_reason'] ? ' Reason: ' . $o['cancel_reason'] : ''),
        default => status_label($o),
    };
}

function at_items(array $items): array
{
    return array_map(fn ($i) => trim($i['quantity'] . '× ' . $i['product_name'] . ($i['size_name'] ? " ({$i['size_name']})" : '')
        . (!empty($i['addons']) ? ' + ' . implode(', ', array_map(fn ($x) => $x['addon_name'], $i['addons'])) : '')
        . ($i['special_instructions'] ? ' — note: ' . $i['special_instructions'] : '')), $items);
}

/** Order details; $staff adds the customer's name, contact number and who did what. */
function at_order_details(array $o, bool $staff): array
{
    $f = order_full((int) $o['order_id']);
    $d = $f['delivery'] ?? null;
    $delivery = null;
    if ($d) {
        $room = !empty($d['room_id']) ? room_full((int) $d['room_id']) : null;
        $delivery = array_filter([
            'where' => $room ? $room['building']['building_name'] . ', ' . $room['room_name'] . ' (' . $room['room_code'] . ')' : trim(($d['address_text'] ?? '') . ($d['city'] ? ', ' . $d['city'] : '')),
            'landmark' => $d['landmark'] ?? null,
            'department' => $d['department'] ?? null,
            'out_for_delivery' => at_time($d['dispatched_at'] ?? null),
            'delivered' => at_time($d['delivered_at'] ?? null),
            'runner' => $staff && !empty($d['runner_id']) ? user_name((int) $d['runner_id']) : null,
        ]);
    }
    $pays = array_map(fn ($p) => array_filter(['method' => method_label($p), 'amount' => (float) $p['amount'], 'status' => $p['payment_status'], 'paid' => at_time($p['paid_at'] ?? null)]), $f['payments'] ?? []);
    $out = [
        'order_number' => $o['order_number'],
        'status' => status_label($o),
        'status_means' => at_status_meaning($o),
        'type' => type_label($o['order_type']),
        'placed' => at_time($o['placed_at'] ?? $o['created_at']),
        'items' => at_items($f['items'] ?? []),
        'subtotal' => (float) $o['subtotal'],
        'delivery_fee' => (float) $o['delivery_fee'],
        'total' => (float) $o['total_amount'],
        'payment_status' => $o['payment_status'],
        'payments' => $pays,
        'progress' => array_map(fn ($s) => ['step' => $s['label'], 'state' => $s['state'], 'time' => at_time($s['time'] ?? null)], order_journey($o)),
        'delivery' => $delivery,
        'notes' => $o['customer_notes'] ?: null,
        'cancelled' => $o['cancelled_at'] ? ['when' => at_time($o['cancelled_at']), 'reason' => $o['cancel_reason']] : null,
    ];
    if ($staff) {
        $out = ['order_number' => $out['order_number'], 'customer' => trim($o['customer_first_name'] . ' ' . $o['customer_last_name']),
            'contact_number' => $o['contact_number'], 'channel' => channel_label($o['order_channel']),
            'taken_by' => $o['taken_by'] ? user_name((int) $o['taken_by']) : null] + $out;
    }
    return array_filter($out, fn ($v) => $v !== null && $v !== []);
}

function at_staff_by_name(string $name): array
{
    $name = mb_strtolower(trim($name));
    $hits = array_values(array_filter(staff_members(), fn ($s) => $name !== '' && str_contains(mb_strtolower($s['name']), $name)));
    if (!$hits) {
        fail("No staff member matches \"{$name}\".");
    }
    return $hits;
}

// ───────────────────────────── everyone ─────────────────────────────

function at_cafe_info(): array
{
    $lrn = (int) setting('delivery_lrn_enabled', 1);
    $out = (int) setting('delivery_outside_enabled', 1);
    return [
        'name' => setting('cafe_name', 'Passion'),
        'about' => 'The training café of the La Rose Noire Foundation, run by its scholars (students training in baking and barista work) inside the La Rose Noire compound in Pampanga. Every order supports their training.',
        'address' => setting('cafe_address'),
        'phone' => setting('cafe_phone'),
        'email' => setting('cafe_email'),
        'social' => social_links() ? 'On ' . implode(', ', array_map(fn ($l) => $l['label'] ?: SOCIAL_PLATFORMS[$l['platform']] ?? $l['platform'], social_links())) . ' (their links are at the bottom of the home page)' : null,
        'how_to_order' => 'Order online on this website with a free account: choose items, sizes and add-ons, pick dine in, pick up or delivery, then pay. Each order can be followed live under My orders, with a chat to the café. Walk-ins and phone orders are taken at the counter.',
        'order_page' => assistant_link('customer.order'),
        'sign_up' => 'Sign in at the top of the page, or create a free account there',
        'payment' => 'Cash when you get your order' . ((int) setting('online_payment_enabled', 1) ? ', or online with GCash, Maya, card or QR Ph (through PayMongo).' : '. Online payment is paused right now.'),
        'order_types' => ['Dine in', 'Pick up', 'Delivery'],
        'delivery' => [
            'inside_la_rose_noire' => $lrn ? 'Any building and room in the compound, fee ' . money((float) setting('delivery_fee_lrn', 0)) : 'not available now',
            'rest_of_pampanga' => $out ? 'Anywhere in Pampanga by pinning the spot on the map, fee ' . money((float) setting('delivery_fee_outside', 49))
                . ((float) setting('delivery_min_outside', 0) > 0 ? ', minimum order ' . money((float) setting('delivery_min_outside')) : '') : 'not available now',
            'outside_pampanga' => 'no delivery',
        ],
    ];
}

function at_opening_hours(array $a): array
{
    $h = cafe_hours();
    $from = at_date($a['from_date'] ?? null, today());
    $n = at_int($a['days'] ?? null, 7, 1, 31);
    $days = [];
    for ($i = 0; $i < $n; $i++) {
        $d = date('Y-m-d', strtotime("$from +$i days"));
        $day = cafe_day($d);
        $days[] = array_filter([
            'date' => date('D, M j, Y', strtotime($d)),
            'hours' => $day['open'] ? date('g:i A', strtotime($day['from'])) . ' – ' . date('g:i A', strtotime($day['to'])) : 'Closed',
            'kind' => $day['special'] ? ($day['type'] === 'HALF_DAY' ? 'Half day' : ($day['open'] ? 'Special hours' : 'Closed day')) : null,
            'reason' => $day['note'] ?: ($day['reason_label'] ?? null),
        ]);
    }
    return [
        'now' => date('D, M j, Y g:i A'),
        'open_now' => $h['is_open'],
        'open_until' => $h['is_open'] ? date('g:i A', strtotime($h['today_close'])) : null,
        'opens_next' => $h['is_open'] ? null : $h['next_open_text'],
        'usual_hours' => $h['text'],
        'days' => $days,
        'orders_while_closed' => 'Online orders placed while closed are started when the café opens.',
    ];
}

function at_menu(array $a): array
{
    $cat = mb_strtolower(trim((string) ($a['category'] ?? '')));
    $q = mb_strtolower(trim((string) ($a['search'] ?? '')));
    // the whole menu is long: without a category or search, just names, prices and availability
    $brief = $cat === '' && $q === '';
    $out = [];
    $cats = [];
    foreach (catalog() as $p) {
        $cats[$p['category_name']] = true;
        if ($cat !== '' && !str_contains(mb_strtolower($p['category_name']), $cat)) {
            continue;
        }
        if ($q !== '' && !str_contains(mb_strtolower($p['product_name'] . ' ' . $p['description'] . ' ' . $p['category_name']), $q)) {
            continue;
        }
        $av = $p['availability'];
        if (!empty($a['available_only']) && $av['code'] === 'UNAVAILABLE') {
            continue;
        }
        $out[] = array_filter([
            'name' => $p['product_name'],
            'category' => $p['category_name'],
            'price' => (float) $p['base_price'],
            'description' => $brief ? null : ($p['description'] ?: null),
            'availability' => $av['label'] . ($av['note'] ? ' — ' . $av['note'] : ''),
            // general product facts anyone may know (the exact batches and their expiry times are staff only: stock tool)
            'freshness' => $brief ? null : ($p['stock_mode'] === 'MADE_TO_ORDER' ? 'Made fresh when ordered'
                : 'Baked in batches' . ($p['ready_shelf_hours'] ? '; best within ' . (int) $p['ready_shelf_hours'] . ' hours of baking (the café stops selling it after that)' : '')
                    . ($p['bake_minutes'] ? '; baking takes about ' . (int) $p['bake_minutes'] . ' min' : '')),
            'sizes' => $brief ? null : array_map(fn ($s) => $s['size_name'] . ((float) $s['price_adjustment'] ? ' (+' . money_short($s['price_adjustment']) . ')' : ''), $p['sizes']),
            'options' => $brief ? null : array_map(fn ($g) => $g['group_name'] . ((int) $g['is_required'] ? ' (choose one)' : '') . ': '
                . implode(', ', array_map(fn ($o) => $o['addon_name'] . ((float) $o['price'] ? ' +' . money_short($o['price']) : ''), $g['options'])), $p['addon_groups']),
            'featured' => $p['featured'] ? true : null,
        ], fn ($v) => $v !== null && $v !== []);
    }
    if ($brief) {
        // grouped by category as short lines: "Butter croissant ₱55 — Available"
        $byCat = [];
        foreach ($out as $p) {
            $byCat[$p['category']][] = $p['name'] . ' ' . money_short($p['price']) . ' — ' . $p['availability'] . (!empty($p['featured']) ? ' (featured)' : '');
        }
        $out = $byCat;
    }
    return ['currency' => 'PHP (₱)', 'count' => count($out, COUNT_RECURSIVE) - ($brief ? count($out) : 0), 'products' => $out, 'categories' => array_keys($cats),
        'note' => $brief ? 'Short list. Search by name or category for descriptions, sizes and add-on options.' : null,
        'order_page' => assistant_link('customer.order')];
}

function at_events(): array
{
    return ['events' => array_map(fn ($e) => array_filter([
        'title' => $e['title'],
        'when' => date('D, M j, Y', strtotime($e['starts_at'])) . ($e['ends_at'] && substr($e['ends_at'], 0, 10) !== substr($e['starts_at'], 0, 10) ? ' – ' . date('M j, Y', strtotime($e['ends_at'])) : ''),
        'venue' => $e['venue'] ?: null,
        'about' => $e['description'] ? mb_substr(strip_tags($e['description']), 0, 300) : null,
    ]), array_slice(array_values(array_filter(site_events(true), fn ($e) => (int) $e['is_visible'])), 0, 8))];
}

// ───────────────────────────── anyone signed in ─────────────────────────────

function at_my_account(array $me): array
{
    $u = row_by('users', 'user_id', (int) $me['user_id']);
    $sch = null;
    if (has_role('STAFF', $me)) {
        foreach (staff_members() as $s) {
            if ((int) $s['user_id'] === (int) $me['user_id'] && !empty($s['scholar'])) {
                $x = $s['scholar'];
                $sch = array_filter(['scholar_no' => $x['scholar_no'], 'batch' => $x['batch']['batch_name'] ?? null,
                    'training' => ucfirst(strtolower(str_replace('_', ' ', $x['training_status']))),
                    'training_dates' => date('M j, Y', strtotime($x['training_start'])) . ' – ' . ($x['training_end'] ? date('M j, Y', strtotime($x['training_end'])) : '…')]);
            }
        }
    }
    return array_filter([
        'name' => full_name($u), 'first_name' => $u['first_name'], 'email' => $u['email'], 'phone' => $u['contact_number'] ?: null,
        'roles' => array_map(fn ($r) => ROLE_LABELS[$r] ?? $r, user_role_codes((int) $u['user_id'])),
        'member_since' => date('M j, Y', strtotime($u['created_at'])),
        'last_sign_in' => at_time($u['last_login_at'] ?? null),
        'scholar' => $sch,
        'account_page' => assistant_link('account'),
    ]);
}

// ───────────────────────────── customers ─────────────────────────────

function at_my_orders(array $a, array $me): array
{
    $co = customer_orders((int) $me['user_id']);
    $which = $a['which'] ?? 'all';
    $list = $which === 'ongoing' ? $co['ongoing'] : ($which === 'past' ? $co['past'] : array_merge($co['ongoing'], $co['past']));
    $items = group_by(rows('order_items'), 'order_id');
    $lim = at_int($a['limit'] ?? null, 5, 1, 20);
    return [
        'ongoing_count' => count($co['ongoing']),
        'orders' => array_map(fn ($o) => [
            'order_number' => $o['order_number'], 'status' => status_label($o), 'status_means' => at_status_meaning($o), 'type' => type_label($o['order_type']),
            'total' => (float) $o['total_amount'], 'placed' => at_time($o['placed_at'] ?? $o['created_at']),
            'items' => at_items($items[$o['order_id']] ?? []),
        ], array_slice($list, 0, $lim)),
        'my_orders_page' => assistant_link('customer.orders'),
    ];
}

function at_my_order(array $a, array $me): array
{
    $o = at_order_by_number((string) $a['order_number'], (int) $me['user_id']);
    if (!$o) {
        fail('No order with that number among this customer\'s orders.');
    }
    return at_order_details($o, false) + ['page' => assistant_link('customer.orders')];
}

function at_my_favorites(array $me): array
{
    $cat = catalog();
    $out = [];
    foreach (favorite_product_ids((int) $me['user_id']) as $id) {
        if ($p = $cat[$id] ?? null) {
            $out[] = ['name' => $p['product_name'], 'price' => (float) $p['base_price'], 'availability' => $p['availability']['label']];
        }
    }
    return ['favorites' => $out];
}

function at_my_notifications(array $a, array $me): array
{
    return ['notifications' => array_map(fn ($n) => ['title' => $n['title'], 'message' => $n['message'], 'when' => at_time($n['created_at']), 'read' => (bool) (int) $n['is_read']],
        my_notifications((int) $me['user_id'], at_int($a['limit'] ?? null, 8, 1, 15)))];
}

// ───────────────────────────── staff ─────────────────────────────

function at_order_queue(array $me): array
{
    $q = staff_queue((int) $me['user_id']);
    $col = fn (array $list) => array_map(fn ($o) => [
        'order_number' => $o['order_number'], 'type' => type_label($o['order_type']), 'channel' => channel_label($o['order_channel']),
        'customer' => $o['customer_first_name'], 'items' => at_items($o['items'] ?? []), 'total' => (float) $o['total_amount'],
        'minutes_since_placed' => (int) round((time() - strtotime($o['placed_at'] ?? $o['created_at'])) / 60),
        'needs_baking' => !empty($o['frozen_pieces']) ? (int) $o['frozen_pieces'] . ' pieces from frozen' : null,
    ], $list);
    return [
        'waiting' => $col($q['PLACED'] ?? []),
        'preparing' => $col($q['PREPARING'] ?? []),
        'ready' => $col($q['READY'] ?? []),
        'finished_today' => count($q['DONE'] ?? []),
        'board_page' => assistant_link('staff.orders'),
    ];
}

function at_find_order(array $a): array
{
    $o = at_order_by_number((string) $a['order_number']);
    if (!$o) {
        fail('No order with that number.');
    }
    return at_order_details($o, true);
}

function at_stock(array $a): array
{
    $q = mb_strtolower(trim((string) ($a['search'] ?? '')));
    $out = [];
    foreach (inventory_overview() as $p) {
        if ($q !== '' && !str_contains(mb_strtolower($p['product_name']), $q)) {
            continue;
        }
        $expiring = array_values(array_filter($p['batches'] ?? [], fn ($b) => !empty($b['is_expiring']) && empty($b['is_empty']) && empty($b['is_expired'])));
        $ready = (int) ($p['stock']['ready'] ?? 0);
        $frozen = (int) ($p['stock']['frozen'] ?? 0);
        if (!empty($a['only_low_or_expiring']) && !$p['low'] && !$expiring && $ready + $frozen > 0) {
            continue;
        }
        $out[] = array_filter([
            'product' => $p['product_name'],
            'ready' => $ready,
            'frozen' => $frozen,
            'low' => $p['low'] ? 'below ' . (int) $p['low_stock_level'] : null,
            'availability' => $p['availability']['label'],
            'expiring_soon' => array_map(fn ($b) => $b['batch_code'] . ': ' . (int) $b['quantity_on_hand'] . ' ' . strtolower($b['batch_state']) . ', expires ' . at_time($b['expires_at']), $expiring),
        ], fn ($v) => $v !== null && $v !== []);
    }
    return ['products' => $out, 'inventory_page' => assistant_link('staff.inventory')];
}

/** $gradesOf: whose grades to include (null = everyone's, for admins; a user id = only that person's). */
function at_schedule(array $a, ?int $onlyUser, ?int $gradesOf = null): array
{
    $monday = week_start(at_date($a['week_of'] ?? null, today()));
    $w = schedule_week($monday, $onlyUser);
    $people = [];
    foreach ($w['rows'] as $r) {
        $grades = $gradesOf === null || (int) $r['user']['user_id'] === $gradesOf;   // other people's grades are private
        $duties = [];
        foreach ($r['cells'] as $i => $c) {
            if (!$c) {
                continue;
            }
            $duties[] = array_filter([
                'date' => date('D, M j', strtotime($c['duty_date'] ?? $w['days'][$i])),
                'duty' => $c['duty_type'] === 'WORK' ? null : ucfirst(strtolower(str_replace('_', ' ', $c['duty_type']))),
                'shift' => $c['shift'] ? $c['shift']['shift_name'] . ' ' . date('g:i A', strtotime($c['shift']['start_time'])) . '–' . date('g:i A', strtotime($c['shift']['end_time'])) : null,
                'stations' => implode(', ', array_map(fn ($s) => $s['station_name'], $c['stations'] ?? [])) ?: null,
                'grade' => $grades && $c['grade'] ? (int) $c['grade']['grade'] . ($c['grade']['remarks'] ? ' — ' . $c['grade']['remarks'] : '') : null,
            ]);
        }
        $people[] = array_filter(['name' => $r['user']['name'], 'week_average' => $grades ? ($r['week_avg'] ?? null) : null, 'duties' => $duties ?: 'no duties this week']);
    }
    return ['week' => date('M j', strtotime($monday)) . ' – ' . date('M j, Y', strtotime("$monday +6 days")), 'staff' => $people];
}

function at_grade_summary(int $userId, array $a): array
{
    $f = ['period' => 'all'];
    if (preg_match('/^\d{4}-\d{2}$/', (string) ($a['month'] ?? ''))) {
        $f = ['period' => 'month', 'month' => $a['month']];
    } elseif (!empty($a['from_date']) || !empty($a['to_date'])) {
        $f = ['period' => 'range', 'from' => at_date($a['from_date'] ?? null, '2000-01-01'), 'to' => at_date($a['to_date'] ?? null, today())];
    }
    $s = staff_grade_summary($userId, $f);
    return [
        'name' => $s['staff']['name'] ?? user_name($userId),
        'period' => $s['period_label'],
        'summary' => $s['summary'],
        'by_month' => array_map(fn ($t) => ['month' => $t['title'], 'average' => $t['avg'], 'duties' => $t['count']], $s['trend']),
        'by_station' => array_map(fn ($x) => ['station' => $x['name'], 'average' => $x['avg'], 'duties' => $x['count']], $s['by_station']),
        'by_shift' => array_map(fn ($x) => ['shift' => $x['name'], 'average' => $x['avg'], 'duties' => $x['count']], $s['by_shift']),
        'recent' => array_map(fn ($g) => ['date' => $g['date'], 'grade' => $g['grade'], 'remarks' => $g['remarks'], 'by' => $g['grader']], array_slice($s['grades'], 0, 8)),
    ];
}

// ───────────────────────────── admins ─────────────────────────────

function at_sales_summary(array $a): array
{
    $x = analytics(at_int($a['days'] ?? null, 7, 1, 365));
    return [
        'period' => date('M j', strtotime($x['start'])) . ' – ' . date('M j, Y', strtotime($x['end'])) . " ({$x['days']} days)",
        'revenue' => $x['revenue'], 'orders' => $x['orders'], 'cancelled' => $x['cancelled'], 'items_sold' => $x['items'],
        'average_order' => round((float) $x['aov'], 2),
        'previous_period' => ['revenue' => $x['prev_revenue'], 'orders' => $x['prev_orders']],
        'orders_by_type' => $x['by_type'], 'revenue_by_channel' => $x['by_channel'], 'orders_by_payment' => $x['by_method'],
        'busiest_hours' => array_slice(array_map(fn ($h, $n) => date('g A', mktime((int) $h, 0)) . ": {$n} orders", array_keys($x['by_hour']), $x['by_hour']), 0, 24),
        'top_products' => array_slice($x['top_products'], 0, 8),
        'most_wasted' => array_slice($x['waste'], 0, 5),
        'pieces' => ['sold' => $x['sold_pieces'], 'wasted' => $x['waste_pieces']],
        'ratings' => ['average' => $x['avg_rating'], 'count' => $x['ratings'], 'stars' => $x['stars']],
        'median_prep_minutes' => $x['median_prep'],
        'staff_grade_averages' => array_map(fn ($g) => $g['name'] . ': ' . $g['avg'] . ' (' . $g['n'] . ' duties)', $x['grades']),
        'analytics_page' => assistant_link('admin.analytics'),
    ];
}

function at_order_history(array $a): array
{
    $h = order_history([
        'from' => !empty($a['from_date']) ? at_date($a['from_date'], '') : '', 'to' => !empty($a['to_date']) ? at_date($a['to_date'], '') : '',
        'source' => in_array($a['source'] ?? '', ['ONLINE', 'POS'], true) ? $a['source'] : '',
        'status' => in_array($a['status'] ?? '', ['DONE', 'CANCELLED'], true) ? $a['status'] : '',
        'type' => in_array($a['type'] ?? '', ['DELIVERY', 'PICKUP', 'DINE_IN'], true) ? $a['type'] : '',
        'q' => (string) ($a['search'] ?? ''),
    ]);
    $lim = at_int($a['limit'] ?? null, 10, 1, 30);
    return [
        'matching_orders' => count($h['orders']), 'sales' => (float) $h['sales'], 'cancelled' => $h['cancelled'],
        'orders' => array_map(fn ($o) => ['order_number' => $o['order_number'], 'customer' => trim($o['customer_first_name'] . ' ' . $o['customer_last_name']),
            'status' => status_label($o), 'type' => type_label($o['order_type']), 'channel' => channel_label($o['order_channel']),
            'total' => (float) $o['total_amount'], 'placed' => at_time($o['placed_at'] ?? $o['created_at'])], array_slice($h['orders'], 0, $lim)),
    ];
}

function at_staff_ranking(array $a): array
{
    $x = analytics(at_int($a['days'] ?? null, 30, 1, 365));
    $list = $x['grades'];
    usort($list, fn ($p, $q) => $q['avg'] <=> $p['avg']);
    return [
        'period' => date('M j', strtotime($x['start'])) . ' – ' . date('M j, Y', strtotime($x['end'])),
        'ranking' => array_map(fn ($g) => ['name' => $g['name'], 'average' => $g['avg'], 'graded_duties' => $g['n']], $list),
        'page' => assistant_link('admin.schedule'),
    ];
}

function at_staff_list(bool $admin): array
{
    $list = array_map(fn ($s) => array_filter([
        'name' => $s['name'],
        'batch' => $s['scholar']['batch']['batch_name'] ?? null,
        'scholar_no' => $s['scholar']['scholar_no'] ?? null,
        'training' => isset($s['scholar']) ? ucfirst(strtolower(str_replace('_', ' ', $s['scholar']['training_status'])))
            . ' (' . date('M j, Y', strtotime($s['scholar']['training_start'])) . ' – ' . ($s['scholar']['training_end'] ? date('M j, Y', strtotime($s['scholar']['training_end'])) : '…') . ')' : null,
        'account' => ucfirst(strtolower($s['account_status'])),
    ]), staff_members());
    // staff see what the Café schedule shows them: names and batch
    return ['count' => count($list), 'staff' => $admin ? $list : array_map(fn ($x) => array_intersect_key($x, ['name' => 1, 'batch' => 1]), $list)];
}

function at_staff_schedule(array $a, array $me): array
{
    $gradesOf = has_role('ADMIN', $me) ? null : (int) $me['user_id'];
    if (trim((string) ($a['name'] ?? '')) === '') {
        return at_schedule($a, null, $gradesOf);
    }
    $hits = at_staff_by_name((string) $a['name']);
    $out = at_schedule($a, (int) $hits[0]['user_id'], $gradesOf);
    if (count($hits) > 1) {
        $out['note'] = 'Several staff match; showing ' . $hits[0]['name'] . '. Others: ' . implode(', ', array_map(fn ($h) => $h['name'], array_slice($hits, 1)));
    }
    return $out;
}

function at_staff_grades(array $a): array
{
    $hits = at_staff_by_name((string) $a['name']);
    $out = at_grade_summary((int) $hits[0]['user_id'], $a);
    if (count($hits) > 1) {
        $out['note'] = 'Several staff match; showing ' . $hits[0]['name'] . '. Others: ' . implode(', ', array_map(fn ($h) => $h['name'], array_slice($hits, 1)));
    }
    return $out;
}

function at_stock_movements(array $a): array
{
    $q = mb_strtolower(trim((string) ($a['search'] ?? '')));
    $lim = at_int($a['limit'] ?? null, 15, 1, 40);
    $rows = array_filter(recent_movements(300), fn ($m) => $q === '' || str_contains(mb_strtolower((string) $m['product_name']), $q));
    return ['movements' => array_map(fn ($m) => array_filter([
        'when' => at_time($m['moved_at']), 'what' => ucfirst(strtolower(str_replace('_', ' ', $m['movement_type']))),
        'product' => $m['product_name'], 'pieces' => (int) $m['quantity_change'], 'batch' => $m['batch_code'] . ' (' . strtolower($m['batch_state']) . ')',
        'order' => $m['order_number'] ?? null, 'by' => $m['by'] ?: null, 'remarks' => $m['remarks'] ?: null,
    ]), array_slice(array_values($rows), 0, $lim))];
}

function at_find_account(array $a): array
{
    $q = mb_strtolower(trim((string) $a['search']));
    if (mb_strlen($q) < 2) {
        fail('Give at least 2 letters of the name or e-mail.');
    }
    $hits = array_filter(users_full(), fn ($u) => str_contains(mb_strtolower($u['name'] . ' ' . $u['email']), $q));
    return ['accounts' => array_map(fn ($u) => [
        'name' => $u['name'], 'email' => $u['email'],
        'roles' => array_map(fn ($r) => ROLE_LABELS[$r] ?? $r, $u['roles'] ?? []),
        'status' => is_removed($u) ? 'Deleted' : ucfirst(strtolower($u['account_status'])),
        'last_sign_in' => at_time($u['last_login_at'] ?? null) ?? 'never',
    ], array_slice(array_values($hits), 0, 10)), 'matches' => count($hits)];
}
