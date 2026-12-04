<?php
/**
 * The AI assistant's tools: the ONLY way the assistant can see data.
 *
 * - Read only. Every tool here just reads (through the same query functions the pages use) and returns a
 *   small, trimmed answer. Nothing here creates, changes or deletes anything; there is no Store::transaction,
 *   no insert/update and no SQL. The AI never sees the database, table names or connection settings.
 * - Role based. Each tool lists the roles that may use it. The AI is sent only the tools of the person's roles
 *   (assistant_tool_specs()), and assistant_run_tool() checks the roles again before running one. When they may not use it,
 *   the tool doesn't run and the answer is a fixed "You need to be … to see …; I can still help you with …"
 *   (assistant_denied()). An account with several roles gets the tools of all of them.
 *     GUEST     everyone, signed in or not
 *     CUSTOMER  the customer's own orders, chats, usual orders, favorites and notifications
 *     STAFF       the order queue, customer chats, any order by number, stock and expiring batches, stations, who is
 *                 on duty today, their own schedule and grades
 *     SUPERVISOR  the same café-floor tools as staff, plus sales, product performance, customer numbers, order history,
 *                 schedules and grades of anyone, the grading queue, stock movements, archived menu and home page items
 *     ADMIN       stations, the staff list, the opening calendar, the activity log, accounts, archived stations and accounts
 *   A tool lists every role that may use it, e.g. ['STAFF', 'SUPERVISOR'] for the order queue and stock, which both
 *   see in the app; ['STAFF'] alone for "my schedule" (supervisors and admins have no duties of their own).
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
        foreach (['CUSTOMER', 'STAFF', 'SUPERVISOR', 'ADMIN'] as $r) {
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
            'description' => 'Café details: address, phone, e-mail, socials, how to order, payment options, delivery areas and fees.',
            'params' => [],
            'run' => fn () => at_cafe_info(),
        ],
        'opening_hours' => [
            'roles' => ['GUEST'],
            'description' => 'Open now? Usual hours, and each day\'s hours from a date (closed days, half days, reasons).',
            'params' => ['from_date' => $str('First day, YYYY-MM-DD (default today)'), 'days' => $int('1-31 (default 7)')],
            'run' => fn ($a) => at_opening_hours($a),
        ],
        'menu' => [
            'roles' => ['GUEST'],
            'description' => 'Menu products: price, description, sizes, add-ons, freshness/shelf life, bake time, available now. Search a name or category for full details.',
            'params' => ['category' => $str('e.g. Breads, Coffee'), 'search' => $str('e.g. croissant'),
                'available_only' => $bool('Only what can be ordered now')],
            'run' => fn ($a) => at_menu($a),
        ],
        'events' => [
            'roles' => ['GUEST'],
            'description' => 'Upcoming events and news.',
            'params' => [],
            'run' => fn () => at_events(),
        ],
        'delivery_check' => [
            'roles' => ['GUEST'],
            'description' => 'Does the café deliver to a place (a Pampanga town or a La Rose Noire building), with fee and minimum order. No place: every area.',
            'params' => ['place' => $str('Town, barangay or LRN building, e.g. Mabalacat, LRN 2')],
            'run' => fn ($a) => at_delivery_check($a),
        ],
        'order_estimate' => [
            'roles' => ['GUEST'],
            'description' => 'How soon products can be had now (ready, baked from frozen + minutes, made to order, unavailable), open now or next opening, ordering ahead.',
            'params' => ['products' => $str('Product names, comma-separated, e.g. croissant, latte')],
            'run' => fn ($a) => at_order_estimate($a),
        ],

        // ───────────────────────────── anyone signed in ─────────────────────────────
        'my_account' => [
            'topic' => 'your account details',
            'roles' => ['CUSTOMER', 'STAFF', 'SUPERVISOR', 'ADMIN'],
            'description' => 'The person\'s OWN account: name, e-mail, phone, roles, sign-ins, scholar details.',
            'params' => [],
            'run' => fn ($a, $me) => at_my_account($me),
        ],

        // ───────────────────────────── customers ─────────────────────────────
        'my_orders' => [
            'topic' => 'your orders',
            'roles' => ['CUSTOMER'],
            'description' => 'The customer\'s own orders, newest first: status, type, total, items.',
            'params' => ['which' => $str('ongoing, past or all (default all)', ['enum' => ['ongoing', 'past', 'all']]), 'limit' => $int('1-20 (default 5)')],
            'run' => fn ($a, $me) => at_my_orders($a, $me),
        ],
        'my_order' => [
            'topic' => 'order details',
            'roles' => ['CUSTOMER'],
            'description' => 'One of the customer\'s own orders by number: progress with times, items, delivery, payment.',
            'params' => ['order_number' => $str('e.g. PSN-261202-0014; the last digits are enough')],
            'required' => ['order_number'],
            'run' => fn ($a, $me) => at_my_order($a, $me),
        ],
        'my_favorites' => [
            'topic' => 'your favorites',
            'roles' => ['CUSTOMER'],
            'description' => 'The customer\'s starred products, with price and availability.',
            'params' => [],
            'run' => fn ($a, $me) => at_my_favorites($me),
        ],
        'my_order_chat' => [
            'topic' => 'your chats with the café',
            'roles' => ['CUSTOMER'],
            'description' => 'The customer\'s chats with staff on their orders: unread replies and latest messages; with an order number, that chat.',
            'params' => ['order_number' => $str('Order number or its last digits')],
            'run' => fn ($a, $me) => at_my_order_chat($a, $me),
        ],
        'reorder_suggestions' => [
            'topic' => 'what you usually order',
            'roles' => ['CUSTOMER'],
            'description' => 'The customer\'s usual orders: most-ordered products, last order, and what is available today.',
            'params' => [],
            'run' => fn ($a, $me) => at_reorder_suggestions($me),
        ],
        'my_notifications' => [
            'topic' => 'your notifications',
            'roles' => ['CUSTOMER'],
            'description' => 'The customer\'s latest notifications.',
            'params' => ['limit' => $int('1-15 (default 8)')],
            'run' => fn ($a, $me) => at_my_notifications($a, $me),
        ],

        // ───────────────────────────── staff (and admins) ─────────────────────────────
        'order_queue' => [
            'topic' => 'the live order board',
            'roles' => ['STAFF', 'SUPERVISOR'],
            'description' => 'Live order board: waiting, preparing and ready orders (items, type, when placed and how long ago); finished today.',
            'params' => [],
            'run' => fn ($a, $me) => at_order_queue($me),
        ],
        'find_order' => [
            'topic' => 'other people\'s orders',
            'roles' => ['STAFF', 'SUPERVISOR'],
            'description' => 'Any order by number: customer, contact number, items, status steps, delivery, payment.',
            'params' => ['order_number' => $str('Order number or its last digits')],
            'required' => ['order_number'],
            'run' => fn ($a) => at_find_order($a),
        ],
        'stock' => [
            'topic' => 'stock levels',
            'roles' => ['STAFF', 'SUPERVISOR'],
            'description' => 'Exact ready and frozen piece counts, low stock, batch expiry times, and drink ingredients left (milk, cups, beans). For price or availability use menu.',
            'params' => ['search' => $str('Word in the product name'), 'only_low_or_expiring' => $bool('Only low, sold out or expiring')],
            'run' => fn ($a) => at_stock($a),
            // someone who may not see stock still gets the public product facts (shelf life, availability)
            'public_fallback' => fn ($a) => at_menu(['search' => (string) ($a['search'] ?? '')]),
        ],
        'on_duty_today' => [
            'topic' => 'who is on duty today',
            'roles' => ['STAFF', 'SUPERVISOR'],
            'description' => 'Who works today, by shift: stations, on shift now, on leave, on the Runner station.',
            'params' => [],
            'run' => fn ($a, $me) => at_on_duty_today($me),
        ],
        'unread_chats' => [
            'topic' => 'customer chats',
            'roles' => ['STAFF', 'SUPERVISOR'],
            'description' => 'Customer chats waiting for a staff reply (last 7 days), open orders first, with unread counts.',
            'params' => [],
            'run' => fn ($a, $me) => at_unread_chats($me),
        ],
        'expiring_soon' => [
            'topic' => 'batches expiring soon',
            'roles' => ['STAFF', 'SUPERVISOR'],
            'description' => 'Batches expiring within N hours, expired pieces to write off, what to bake from frozen.',
            'params' => ['hours' => $int('1-48 (default 6)')],
            'run' => fn ($a) => at_expiring_soon($a),
        ],
        'stations' => [
            'topic' => 'the stations',
            'roles' => ['STAFF', 'SUPERVISOR', 'ADMIN'],
            'description' => 'Work stations in rotation order with how many shifts use each; with a date, who covered each station.',
            'params' => ['station' => $str('Name or short label, e.g. Runner'), 'date' => $str('YYYY-MM-DD')],
            'run' => fn ($a, $me) => at_stations($a, $me),
        ],
        'my_schedule' => [
            'topic' => 'your own duty schedule (admins: ask for the staff schedule)',
            'roles' => ['STAFF'],
            'description' => 'The staff member\'s own duties for a week: shift, stations, grade.',
            'params' => ['week_of' => $str('Any date in the week, YYYY-MM-DD (default this week)')],
            'run' => fn ($a, $me) => at_schedule($a, (int) $me['user_id'], (int) $me['user_id']),
        ],
        'my_grades' => [
            'topic' => 'your own duty grades (admins: ask for a staff member\'s grades)',
            'roles' => ['STAFF'],
            'description' => 'The staff member\'s own grade summary: average, highest, lowest, by month, station and shift, recent grades.',
            'params' => ['month' => $str('YYYY-MM'), 'from_date' => $str('YYYY-MM-DD'), 'to_date' => $str('YYYY-MM-DD')],
            'run' => fn ($a, $me) => at_grade_summary((int) $me['user_id'], $a),
        ],

        // ───────────────────────────── admins ─────────────────────────────
        'sales_summary' => [
            'topic' => 'sales numbers',
            'roles' => ['SUPERVISOR'],
            'description' => 'Café numbers for the last N days vs the N before: revenue, orders, cancelled, by type, channel, payment and hour, top products, waste, ratings, staff grade averages.',
            'params' => ['days' => $int('1-365 (default 7)')],
            'run' => fn ($a) => at_sales_summary($a),
        ],
        'order_history' => [
            'topic' => 'the order history',
            'roles' => ['SUPERVISOR'],
            'description' => 'Finished and cancelled orders with filters, newest first, and their total sales.',
            'params' => ['from_date' => $str('YYYY-MM-DD'), 'to_date' => $str('YYYY-MM-DD'),
                'status' => $str('DONE or CANCELLED', ['enum' => ['DONE', 'CANCELLED']]),
                'type' => $str('DELIVERY, PICKUP or DINE_IN', ['enum' => ['DELIVERY', 'PICKUP', 'DINE_IN']]),
                'source' => $str('ONLINE or POS', ['enum' => ['ONLINE', 'POS']]),
                'search' => $str('Order number, customer name or phone'), 'limit' => $int('1-30 (default 10)')],
            'run' => fn ($a) => at_order_history($a),
        ],
        'staff_ranking' => [
            'topic' => 'staff grades',
            'roles' => ['SUPERVISOR'],
            'description' => 'Staff ranked by average duty grade over the last N days, best first.',
            'params' => ['days' => $int('1-365 (default 30)')],
            'run' => fn ($a) => at_staff_ranking($a),
        ],
        'staff_list' => [
            'topic' => 'the staff list',
            'roles' => ['STAFF', 'SUPERVISOR', 'ADMIN'],
            'description' => 'Who the staff (scholars) are: names and batch; admins also get scholar number, training and account status.',
            'params' => [],
            'run' => fn ($a, $me) => at_staff_list(has_role('SUPERVISOR', $me) || has_role('ADMIN', $me)),
        ],
        'staff_schedule' => [
            'topic' => 'the staff schedule',
            'roles' => ['STAFF', 'SUPERVISOR'],
            'description' => 'A week\'s duty schedule, all staff or one: day, shift, stations. Grades: admins see all, staff only their own.',
            'params' => ['week_of' => $str('Any date in the week, YYYY-MM-DD (default this week)'), 'name' => $str('Staff name or part of it')],
            'run' => fn ($a, $me) => at_staff_schedule($a, $me),
        ],
        'staff_grades' => [
            'topic' => 'staff grades',
            'roles' => ['SUPERVISOR'],
            'description' => 'One staff member\'s grade summary by name, compared with the café average.',
            'params' => ['name' => $str('Staff name or part of it'), 'month' => $str('YYYY-MM'),
                'from_date' => $str('YYYY-MM-DD'), 'to_date' => $str('YYYY-MM-DD')],
            'required' => ['name'],
            'run' => fn ($a) => at_staff_grades($a),
        ],
        'stock_movements' => [
            'topic' => 'stock movements',
            'roles' => ['SUPERVISOR'],
            'description' => 'Latest stock movements (baked, sold, wasted, adjusted…) and who did them.',
            'params' => ['search' => $str('Word in the product name'), 'limit' => $int('1-40 (default 15)')],
            'run' => fn ($a) => at_stock_movements($a),
        ],
        'grading_queue' => [
            'topic' => 'shifts to grade',
            'roles' => ['SUPERVISOR'],
            'description' => 'Finished shifts of the last 4 weeks still without a grade, oldest first.',
            'params' => ['name' => $str('Staff name or part of it'), 'limit' => $int('1-40 (default 15)')],
            'run' => fn ($a) => at_grading_queue($a),
        ],
        'activity_log' => [
            'topic' => 'the activity log',
            'roles' => ['ADMIN'],
            'description' => 'Who changed what and when (added, edited, archived, deleted, graded, signed in), newest first.',
            'params' => ['search' => $str('Words in the entry, e.g. Runner'), 'person' => $str('Who did it'),
                'module' => $str('e.g. Menu, Schedule, Users, Settings, Home page'),
                'action' => $str('Kind of change', ['enum' => ['CREATE', 'UPDATE', 'ARCHIVE', 'RESTORE', 'DELETE', 'GRADE', 'LOGIN']]),
                'from_date' => $str('YYYY-MM-DD'), 'to_date' => $str('YYYY-MM-DD'), 'limit' => $int('1-40 (default 15)')],
            'run' => fn ($a) => at_activity_log($a),
        ],
        'archive_contents' => [
            'topic' => 'the Archive',
            'roles' => ['SUPERVISOR', 'ADMIN'],
            'description' => 'What is in Archive (products, categories, add-on groups, stations, accounts, home page parts), archived when and by whom.',
            'params' => ['kind' => $str('Menu, Schedule, Accounts or Home page'), 'search' => $str('Word in the name')],
            'run' => fn ($a, $me) => at_archive_contents($a, $me),
        ],
        'product_performance' => [
            'topic' => 'product performance',
            'roles' => ['SUPERVISOR'],
            'description' => 'One product over the last N days vs the N before: pieces, revenue, orders, by channel and type, best days, waste, ratings, stock now.',
            'params' => ['product' => $str('Product name or part of it'), 'days' => $int('1-365 (default 30)')],
            'required' => ['product'],
            'run' => fn ($a) => at_product_performance($a),
        ],
        'closed_days' => [
            'topic' => 'the opening calendar',
            'roles' => ['ADMIN'],
            'description' => 'Opening calendar: usual days and hours, and special days (closed, half day, extra open) with reason, customer note, who set it.',
            'params' => ['from_date' => $str('YYYY-MM-DD (default today)'), 'days' => $int('How many days ahead, 1-365 (default 60)')],
            'run' => fn ($a) => at_closed_days($a),
        ],
        'customer_insights' => [
            'topic' => 'customer numbers',
            'roles' => ['SUPERVISOR'],
            'description' => 'Customers over the last N days: new vs returning, repeat rate, top spenders, channels, cancellations, ratings.',
            'params' => ['days' => $int('1-365 (default 30)')],
            'run' => fn ($a) => at_customer_insights($a),
        ],
        'find_account' => [
            'topic' => 'user accounts',
            'roles' => ['ADMIN'],
            'description' => 'Look up OTHER people\'s accounts by name or e-mail: roles, status, last sign-in. Own account: my_account.',
            'params' => ['search' => $str('Name or e-mail, part is enough')],
            'required' => ['search'],
            'run' => fn ($a) => at_find_account($a),
        ],
    ];
}

/**
 * The tools this person may use, in the format Groq expects. Only these are sent: a guest gets 6 instead of
 * every tool, which keeps each call small (Groq's free plan counts tokens per minute). The roles are checked
 * again when a tool runs, so a tool the AI names anyway is still refused.
 */
function assistant_tool_specs(?array $me = null): array
{
    $roles = assistant_roles($me);
    $out = [];
    foreach (assistant_tools() as $name => $t) {
        if (!array_intersect($t['roles'], $roles)) {
            continue;
        }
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
    $names = array_map(fn ($r) => ['CUSTOMER' => 'a customer', 'STAFF' => 'staff', 'SUPERVISOR' => 'a supervisor', 'ADMIN' => 'an admin'][$r] ?? strtolower($r), $tool['roles']);
    $as = count($tool['roles']) >= 3 ? '' : ' as ' . implode(' or ', $names);   // any account at all: just "signed in"
    $msg = 'You need to be signed in' . $as . ' to see ' . ($tool['topic'] ?? 'that') . '.';
    if (!$me) {
        $msg .= ' Use Sign in at the top of the page, or create a free account there.';
    }
    return $msg . ' I can still help you with ' . assistant_can_help($me) . '.';
}

/**
 * What needs a role this person doesn't have, grouped by that role, for the AI's instructions:
 * "an admin: sales numbers, the activity log…". Those tools are not sent, so this is how the AI knows to say
 * "you need to be signed in as …" instead of guessing. Empty when the person can use every tool.
 */
function assistant_other_roles_text(?array $me): string
{
    $roles = assistant_roles($me);
    $groups = [];
    foreach (assistant_tools() as $t) {
        if (array_intersect($t['roles'], $roles) || empty($t['topic'])) {
            continue;
        }
        $names = array_map(fn ($r) => ['CUSTOMER' => 'a customer', 'STAFF' => 'staff', 'SUPERVISOR' => 'a supervisor', 'ADMIN' => 'an admin'][$r] ?? strtolower($r), $t['roles']);
        $who = count($t['roles']) >= 3 ? 'any account' : implode(' or ', $names);
        $groups[$who][preg_replace('/\s*\(.*\)$/', '', $t['topic'])] = true;
    }
    $parts = [];
    foreach ($groups as $who => $topics) {
        $parts[] = $who . ': ' . implode(', ', array_keys($topics));
    }
    return implode('; ', $parts);
}

/** What this person can ask about, in words. */
function assistant_can_help(?array $me): string
{
    $roles = assistant_roles($me);
    $can = ['the menu and prices', 'what\'s available today and how long it takes', 'opening hours', 'where the café delivers', 'events'];
    if ($me) {
        $can[] = 'your account details';
    }
    if (in_array('CUSTOMER', $roles, true)) {
        $can[] = 'your orders, chats with the café, usual orders, favorites and notifications';
    }
    if (array_intersect(['STAFF', 'SUPERVISOR'], $roles)) {
        $can[] = 'the order board, customer chats waiting for a reply, any order by number, stock and what expires soon, stations, and who is on duty';
    }
    if (in_array('STAFF', $roles, true)) {
        $can[] = 'your schedule and grades';
    }
    if (in_array('SUPERVISOR', $roles, true)) {
        $can[] = 'sales, product performance, customer numbers, order history, staff schedules and grades, shifts to grade, stock movements, and archived menu and home page items';
    }
    if (in_array('ADMIN', $roles, true)) {
        $can[] = 'the stations, the staff list, the opening calendar, the activity log, accounts, and archived stations and accounts';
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

/** A length of time in words, e.g. "45 min", "2 h 5 min", "1 day 3 h" (never a bare count of minutes). */
function at_span(?float $minutes): ?string
{
    if ($minutes === null) {
        return null;
    }
    $m = max(0, (int) round($minutes));
    if ($m < 1440) {
        return human_minutes($m);
    }
    $d = intdiv($m, 1440);
    $h = intdiv($m % 1440, 60);
    return $d . ($d === 1 ? ' day' : ' days') . ($h ? ' ' . $h . ' h' : '');
}

/** When something happened, with how long ago: "8:42 AM today (2 h 5 min ago)". */
function at_when(?string $at): ?string
{
    if (!$at) {
        return null;
    }
    $t = strtotime($at);
    $day = date('Y-m-d', $t) === date('Y-m-d') ? 'today' : (date('Y-m-d', $t) === date('Y-m-d', strtotime('-1 day')) ? 'yesterday' : date('D M j', $t));
    $ago = (time() - $t) / 60;
    return date('g:i A', $t) . ' ' . $day . ($ago >= 1 ? ' (' . at_span($ago) . ' ago)' : ' (just now)');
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
        'placed' => at_when($o['placed_at'] ?? $o['created_at']),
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
            'total' => (float) $o['total_amount'], 'placed' => at_when($o['placed_at'] ?? $o['created_at']),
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
        'placed' => at_when($o['placed_at'] ?? $o['created_at']),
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
    // ingredients that drinks are made from (read only, like everything here)
    $ings = [];
    foreach (ingredients_overview() as $i) {
        $hit = $q === '' || str_contains(mb_strtolower($i['name']), $q) || (bool) array_filter($i['used_by'], fn ($u) => str_contains(mb_strtolower($u), $q));
        if (!$hit || (!empty($a['only_low_or_expiring']) && $i['state'] === 'OK')) {
            continue;
        }
        $ings[] = array_filter(['ingredient' => $i['name'], 'left' => $i['stock_text'], 'state' => $i['state'] === 'OK' ? null : strtolower($i['state']),
            'low_below' => $i['low_text'], 'used_by' => implode(', ', $i['used_by']) ?: null]);
    }
    return array_filter(['products' => $out, 'ingredients' => $ings, 'inventory_page' => assistant_link('staff.inventory')], fn ($v) => $v !== []);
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
        'typical_prep_time' => at_span($x['median_prep']),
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
    $gradesOf = has_role('SUPERVISOR', $me) ? null : (int) $me['user_id'];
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

// ───────────────────────────── more tools (all read only) ─────────────────────────────

/** "6:00 AM–2:00 PM" for a shift row (or the custom hours of a duty). */
function at_shift_text(?array $shift): ?string
{
    if (!$shift || empty($shift['start_time']) || empty($shift['end_time'])) {
        return null;
    }
    return trim(($shift['shift_name'] ?? '') . ' ' . date('g:i A', strtotime($shift['start_time'])) . '–' . date('g:i A', strtotime($shift['end_time'])));
}

/** Short message text for answers. */
function at_snippet(?string $text, int $max = 160): string
{
    $t = trim(preg_replace('/\s+/u', ' ', (string) $text));
    return mb_strlen($t) > $max ? mb_substr($t, 0, $max - 1) . '…' : $t;
}

/** Products on today's menu matching any of the comma-separated words. */
function at_products_matching(string $words): array
{
    $terms = array_values(array_filter(array_map(fn ($w) => mb_strtolower(trim($w)), preg_split('/[,;\/]+|\band\b/u', $words))));
    $out = [];
    foreach (catalog() as $p) {
        $hay = mb_strtolower($p['product_name'] . ' ' . $p['category_name']);
        foreach ($terms as $t) {
            if ($t !== '' && str_contains($hay, $t)) {
                $out[(int) $p['product_id']] = $p;
                break;
            }
        }
    }
    return array_values($out);
}

/** Dates as [start, end, previous start] for "the last N days" (today included). */
function at_window(int $days): array
{
    $end = today();
    $start = date('Y-m-d', strtotime('-' . ($days - 1) . ' days'));
    return [$start, $end, date('Y-m-d', strtotime("$start -$days days"))];
}

// ── everyone ──

function at_delivery_check(array $a): array
{
    $lrnOn = (int) setting('delivery_lrn_enabled', 1) === 1;
    $outOn = (int) setting('delivery_outside_enabled', 1) === 1;
    $lrnFee = (float) setting('delivery_fee_lrn', 0);
    $outFee = (float) setting('delivery_fee_outside', 49);
    $outMin = (float) setting('delivery_min_outside', 0);
    $buildings = sort_by(live_rows('lrn_buildings'), 'sort_order');
    $towns = array_keys(pampanga_places());
    $inside = fn (string $where) => $lrnOn
        ? ['delivers' => true, 'area' => 'Inside the La Rose Noire compound', 'where' => $where, 'fee' => $lrnFee, 'fee_text' => $lrnFee > 0 ? money($lrnFee) : 'Free',
            'how' => 'At checkout choose Delivery, then Inside La Rose Noire: pick the building on the map, then the room, and type the department.']
        : ['delivers' => false, 'area' => 'Inside the La Rose Noire compound', 'where' => $where, 'why' => 'Delivery inside the compound is switched off right now. Pick up or dine in instead.'];
    $outside = fn (string $town) => $outOn
        ? ['delivers' => true, 'area' => 'Pampanga', 'where' => $town, 'fee' => $outFee, 'fee_text' => money($outFee), 'minimum_order' => $outMin > 0 ? money($outMin) : 'none',
            'how' => 'At checkout choose Delivery, then Pampanga: pin the exact spot on the map (or pick the town) and type the house number, street and a landmark.']
        : ['delivers' => false, 'area' => 'Pampanga', 'where' => $town, 'why' => 'Delivery around Pampanga is switched off right now. Pick up or dine in instead.'];

    $q = mb_strtolower(trim((string) ($a['place'] ?? '')));
    if ($q === '') {
        return [
            'inside_la_rose_noire' => $lrnOn ? ['fee' => $lrnFee > 0 ? money($lrnFee) : 'Free', 'buildings' => array_map(fn ($b) => $b['building_name'], $buildings)] : 'switched off right now',
            'pampanga' => $outOn ? ['fee' => money($outFee), 'minimum_order' => $outMin > 0 ? money($outMin) : 'none', 'towns' => $towns] : 'switched off right now',
            'outside_pampanga' => 'No delivery.',
        ];
    }
    foreach ($buildings as $b) {
        if (str_contains($q, mb_strtolower($b['building_name'])) || str_contains($q, mb_strtolower($b['building_code']))
            || (mb_strlen($q) >= 3 && str_contains(mb_strtolower($b['building_name'] . ' ' . $b['building_code']), $q))) {
            return $inside($b['building_name']);
        }
    }
    if (preg_match('/\b(la rose noire|lrn|compound|foundation)\b/u', $q)) {
        return $inside('La Rose Noire compound') + ['buildings' => array_map(fn ($b) => $b['building_name'], $buildings)];
    }
    $core = fn (string $t) => mb_strtolower(trim(preg_replace('/\b(city of|city)\b/iu', '', $t)));
    foreach ($towns as $t) {
        $c = $core($t);
        if (str_contains($q, $c) || (mb_strlen($q) >= 4 && str_contains($c, $q))) {
            return $outside($t);
        }
    }
    if (preg_match('/\bpampanga\b/u', $q)) {
        return ['delivers' => $outOn, 'area' => 'Pampanga', 'note' => 'Delivery covers every town in Pampanga; ask which town to give the exact answer.', 'towns' => $towns,
            'fee' => $outOn ? money($outFee) : null, 'minimum_order' => $outOn && $outMin > 0 ? money($outMin) : null];
    }
    return ['delivers' => 'unknown', 'where' => $a['place'],
        'note' => 'This place is not a Pampanga town or a La Rose Noire building on the list. The café delivers only inside Pampanga. If it is a barangay or street, ask which town it is in. Outside Pampanga: no delivery (pick up or dine in instead).',
        'pampanga_towns' => $towns];
}

function at_order_estimate(array $a): array
{
    $h = cafe_hours();
    $active = 0;
    foreach (rows('orders') as $o) {
        $code = status_code((int) $o['status_id']);
        $active += in_array($code, ['PLACED', 'PREPARING'], true) ? 1 : 0;
    }
    $out = [
        'open_now' => $h['is_open'],
        'open_until' => $h['is_open'] ? date('g:i A', strtotime($h['today_close'])) : null,
        'opens_next' => $h['is_open'] ? null : $h['next_open_text'],
        'order_ahead' => $h['is_open'] ? 'Orders are started right away, in the order they come in.'
            : 'Yes: online orders can be placed now; the café starts them when it opens (' . $h['next_open_text'] . ').',
        'orders_ahead_now' => $active,
        'typical_prep_time_last_7_days' => at_span(analytics(7)['median_prep']),
        'note' => 'Times are estimates: the café starts orders in the order they come in, and delivery adds travel time.',
    ];
    $words = trim((string) ($a['products'] ?? ''));
    if ($words !== '') {
        $found = at_products_matching($words);
        $out['products'] = array_map(function ($p) {
            $av = $p['availability'];
            $when = match ($av['code']) {
                'AVAILABLE' => $p['stock_mode'] === 'MADE_TO_ORDER' ? 'Made fresh when ordered' : 'Ready now (baked and on the shelf)',
                'TAKES_LONGER' => 'Baked from frozen when ordered: about ' . (int) ($av['minutes'] ?? $p['bake_minutes'] ?? 20) . ' minutes more',
                default => 'Unavailable: ' . strtolower($av['note'] ?: 'not on sale right now'),
            };
            return array_filter(['name' => $p['product_name'], 'price' => (float) $p['base_price'], 'when' => $when,
                'only_few_left' => $av['code'] === 'AVAILABLE' && !empty($av['note']) && str_starts_with($av['note'], 'Only') ? $av['note'] : null]);
        }, $found);
        if (!$found) {
            $out['products'] = 'No product on the menu matches "' . $words . '".';
        }
    }
    return $out;
}

// ── customers ──

function at_my_order_chat(array $a, array $me): array
{
    $uid = (int) $me['user_id'];
    $unread = unread_map($uid, 'CUSTOMER');
    $msg = fn (array $m) => ['from' => $m['side'] === 'CUSTOMER' ? 'You' : 'Passion staff (' . first_word($m['name']) . ')',
        'when' => at_time($m['at']), 'text' => at_snippet($m['body'], 300)];
    if (trim((string) ($a['order_number'] ?? '')) !== '') {
        $o = at_order_by_number((string) $a['order_number'], $uid);
        if (!$o) {
            fail('No order with that number among this customer\'s orders.');
        }
        $all = order_messages((int) $o['order_id']);
        return ['order_number' => $o['order_number'], 'status' => status_label($o), 'unread_from_staff' => $unread[(int) $o['order_id']] ?? 0,
            'messages' => $all ? array_map($msg, array_slice($all, -10)) : 'No messages on this order yet.',
            'how_to_reply' => 'Open My orders, then the chat button on this order.'];
    }
    $mine = index_by(array_filter(rows('orders'), fn ($o) => (int) $o['customer_id'] === $uid), 'order_id');
    $last = [];
    foreach (rows('order_messages') as $m) {
        $oid = (int) $m['order_id'];
        if (isset($mine[$oid]) && (!isset($last[$oid]) || (int) $m['message_id'] > (int) $last[$oid]['message_id'])) {
            $last[$oid] = $m;
        }
    }
    uasort($last, fn ($x, $y) => strcmp($y['sent_at'], $x['sent_at']));
    $list = [];
    foreach (array_slice($last, 0, 8, true) as $oid => $m) {
        $list[] = ['order_number' => $mine[$oid]['order_number'], 'status' => status_label($mine[$oid]), 'unread_from_staff' => $unread[$oid] ?? 0,
            'latest' => $msg(['side' => $m['sender_side'], 'name' => user_name((int) $m['sender_id']), 'at' => $m['sent_at'], 'body' => $m['body']])];
    }
    return ['unread_total' => array_sum(array_intersect_key($unread, $mine)), 'chats' => $list ?: 'No chats with the café yet.',
        'how_to_chat' => 'Open My orders and tap the chat button on an order.'];
}

function at_reorder_suggestions(array $me): array
{
    $uid = (int) $me['user_id'];
    $skip = [status_id('CANCELLED'), status_id('AWAITING_PAYMENT')];
    $orders = array_values(array_filter(rows('orders'), fn ($o) => (int) $o['customer_id'] === $uid && !in_array((int) $o['status_id'], $skip, true)));
    if (!$orders) {
        return ['note' => 'No past orders yet, so there is no usual order.', 'order_page' => assistant_link('customer.order')];
    }
    usort($orders, fn ($x, $y) => strcmp($y['created_at'], $x['created_at']));
    $byOrder = group_by(rows('order_items'), 'order_id');
    $cat = catalog();
    $tally = [];
    foreach ($orders as $o) {
        foreach ($byOrder[$o['order_id']] ?? [] as $it) {
            $pid = (int) $it['product_id'];
            $tally[$pid] ??= ['name' => $it['product_name'], 'orders' => 0, 'pieces' => 0, 'last' => $o['created_at']];
            $tally[$pid]['orders']++;
            $tally[$pid]['pieces'] += (int) $it['quantity'];
        }
    }
    uasort($tally, fn ($x, $y) => [$y['orders'], $y['pieces']] <=> [$x['orders'], $x['pieces']]);
    $now = fn (int $pid) => isset($cat[$pid]) ? $cat[$pid]['availability']['label'] . ($cat[$pid]['availability']['note'] ? ' — ' . $cat[$pid]['availability']['note'] : '') : 'No longer on the menu';
    $usual = [];
    foreach (array_slice($tally, 0, 8, true) as $pid => $t) {
        $usual[] = array_filter(['product' => $t['name'], 'times_ordered' => $t['orders'], 'pieces' => $t['pieces'], 'last_ordered' => date('M j, Y', strtotime($t['last'])),
            'price_now' => isset($cat[$pid]) ? (float) $cat[$pid]['base_price'] : null, 'today' => $now($pid)]);
    }
    $lastOrder = $orders[0];
    return [
        'orders_counted' => count($orders),
        'usual' => $usual,
        'last_order' => ['order_number' => $lastOrder['order_number'], 'placed' => at_time($lastOrder['placed_at'] ?? $lastOrder['created_at']), 'total' => (float) $lastOrder['total_amount'],
            'items' => array_map(fn ($it) => trim($it['quantity'] . '× ' . $it['product_name'] . ($it['size_name'] ? " ({$it['size_name']})" : '')) . ' — ' . $now((int) $it['product_id']), $byOrder[$lastOrder['order_id']] ?? [])],
        'how_to_reorder' => 'Open My orders and tap Order again on a past order: its items go back in the cart as they are on today\'s menu (anything unavailable is skipped). You can also star products as favorites.',
    ];
}

// ── staff ──

function at_on_duty_today(array $me): array
{
    $today = today();
    $now = date('H:i:s');
    $w = schedule_week(week_start($today));
    $byShift = [];
    $leave = [];
    $runners = [];
    foreach ($w['rows'] as $r) {
        $c = $r['cells'][$today] ?? null;
        if (!$c) {
            continue;
        }
        $name = $r['user']['name'] . ((int) $r['user']['user_id'] === (int) $me['user_id'] ? ' (you)' : '');
        if ($c['duty_type'] === 'LEAVE') {
            $leave[] = $name;
            continue;
        }
        $sh = $c['shift'];
        $stations = array_map(fn ($s) => $s['station_name'], $c['stations'] ?? []);
        foreach ($stations as $s) {
            if (stripos($s, 'runner') !== false) {
                $runners[] = $name;
            }
        }
        $key = ($sh['start_time'] ?? '99') . '|' . (at_shift_text($sh) ?? 'Custom hours');
        $byShift[$key][] = array_filter(['name' => $name, 'stations' => implode(', ', $stations) ?: null,
            'state' => $sh ? ($now < $sh['start_time'] ? 'starts at ' . date('g:i A', strtotime($sh['start_time'])) : ($now < $sh['end_time'] ? 'on shift now' : 'shift ended')) : null]);
    }
    ksort($byShift);
    $shifts = [];
    foreach ($byShift as $k => $people) {
        $shifts[] = ['shift' => explode('|', $k, 2)[1], 'people' => $people];
    }
    return [
        'date' => date('l, M j, Y'),
        'cafe_open_today' => cafe_day($today)['open'],
        'on_duty' => array_sum(array_map('count', $byShift)),
        'shifts' => $shifts ?: 'No one is on the schedule today.',
        'on_leave' => $leave ?: null,
        'on_runner_station' => $runners ?: 'No one is on the Runner station today; anyone on duty can take a delivery.',
    ];
}

function at_unread_chats(array $me): array
{
    $unread = unread_map((int) $me['user_id'], 'STAFF');
    $orders = index_by(rows('orders'), 'order_id');
    $last = [];
    $since = date('Y-m-d H:i:s', strtotime('-7 days'));
    foreach (rows('order_messages') as $m) {
        $oid = (int) $m['order_id'];
        if (!isset($last[$oid]) || (int) $m['message_id'] > (int) $last[$oid]['message_id']) {
            $last[$oid] = $m;
        }
    }
    $waiting = [];
    $seen = [];
    foreach ($last as $oid => $m) {
        $o = $orders[$oid] ?? null;
        if (!$o || ($m['sender_side'] !== 'CUSTOMER' && empty($unread[$oid])) || $m['sent_at'] < $since) {
            continue;
        }
        $seen[$oid] = true;
        $active = !in_array(status_code((int) $o['status_id']), ['COMPLETED', 'RATED', 'CANCELLED'], true);
        $waiting[] = [
            'order_number' => $o['order_number'], 'customer' => $o['customer_first_name'], 'status' => status_label($o),
            'order_still_open' => $active,
            'needs_reply' => $m['sender_side'] === 'CUSTOMER',
            'unread_for_you' => $unread[$oid] ?? 0,
            'latest' => ($m['sender_side'] === 'CUSTOMER' ? $o['customer_first_name'] : 'Staff (' . first_word(user_name((int) $m['sender_id'])) . ')') . ': ' . at_snippet($m['body']),
            'last_message' => at_when($m['sent_at']),
            '_at' => $m['sent_at'],
        ];
    }
    // open orders first (the customer is still waiting on them), then the newest chats
    usort($waiting, fn ($x, $y) => [!$x['order_still_open'], !$x['needs_reply'], $y['_at']] <=> [!$y['order_still_open'], !$y['needs_reply'], $x['_at']]);
    $waiting = array_map(fn ($x) => array_diff_key($x, ['_at' => 1]), array_slice($waiting, 0, 15));
    return [
        'needing_reply' => count(array_filter($waiting, fn ($x) => $x['needs_reply'])),
        'on_open_orders' => count(array_filter($waiting, fn ($x) => $x['order_still_open'])),
        'unread_for_you' => array_sum($unread),
        'chats' => $waiting ?: 'No customer chat is waiting for a reply.',
        'how_to_reply' => 'Open Orders in the side menu and tap the chat button on the order (or open it from Order history).',
    ];
}

function at_expiring_soon(array $a): array
{
    $hours = at_int($a['hours'] ?? null, 6, 1, 48);
    $now = now();
    $limit = date('Y-m-d H:i:s', strtotime("+{$hours} hours"));
    $frozenLimit = date('Y-m-d H:i:s', strtotime('+3 days'));
    $products = index_by(rows('products'), 'product_id');
    $ready = [];
    $expired = [];
    $frozen = [];
    foreach (rows('inventory_batches') as $b) {
        if (is_removed($b) || (int) $b['quantity_on_hand'] <= 0) {
            continue;
        }
        $line = ['product' => $products[$b['product_id']]['product_name'] ?? '?', 'batch' => $b['batch_code'], 'pieces' => (int) $b['quantity_on_hand'], 'expires' => at_time($b['expires_at'])];
        if ($b['expires_at'] <= $now) {
            $expired[] = $line + ['_at' => $b['expires_at']];
        } elseif ($b['batch_state'] === 'READY' && $b['expires_at'] <= $limit) {
            $ready[] = $line + ['in' => human_minutes((int) round((strtotime($b['expires_at']) - time()) / 60)), '_at' => $b['expires_at']];
        } elseif ($b['batch_state'] === 'FROZEN' && $b['expires_at'] <= $frozenLimit) {
            $frozen[] = $line + ['_at' => $b['expires_at']];
        }
    }
    $clean = function (array $list) {
        usort($list, fn ($x, $y) => strcmp($x['_at'], $y['_at']));
        return array_map(fn ($x) => array_diff_key($x, ['_at' => 1]), $list);
    };
    $bake = [];
    foreach (inventory_overview() as $p) {
        $r = (int) ($p['stock']['ready'] ?? 0);
        $f = (int) ($p['stock']['frozen'] ?? 0);
        if ($f > 0 && ($r === 0 || $p['low'])) {
            $bake[] = $p['product_name'] . ': ' . ($r === 0 ? 'no ready pieces' : "only {$r} ready") . ", {$f} frozen" . ($p['bake_minutes'] ? ' (bakes in about ' . (int) $p['bake_minutes'] . ' min)' : '');
        }
    }
    return [
        'looking_ahead' => "{$hours} hours",
        'ready_expiring' => $clean($ready) ?: 'None.',
        'expired_to_write_off' => $expired ? $clean($expired) : null,
        'frozen_expiring_in_3_days' => $frozen ? $clean($frozen) : null,
        'bake_from_frozen' => $bake ?: null,
        'inventory_page' => assistant_link('staff.inventory'),
    ];
}

function at_stations(array $a, array $me): array
{
    $admin = has_role('ADMIN', $me);
    $list = stations_admin();
    $q = mb_strtolower(trim((string) ($a['station'] ?? '')));
    if ($q !== '') {
        $list = array_values(array_filter($list, fn ($s) => str_contains(mb_strtolower($s['name'] . ' ' . $s['short']), $q)));
        if (!$list) {
            fail('No station in use matches "' . $a['station'] . '".');
        }
    }
    $all = stations_admin();
    $pos = array_flip(array_map(fn ($s) => $s['id'], $all));
    $out = [
        'rotation' => 'Automatic days move each person one station down this list; the last goes back to the top.',
        'stations' => array_map(fn ($s) => array_filter(['order' => $pos[$s['id']] + 1, 'name' => $s['name'], 'short_label' => $s['short'], 'does' => $s['desc'] ?: null,
            'shifts' => $s['uses'], 'shifts_from_today' => $s['upcoming'],
            'next_in_rotation' => count($all) > 1 ? $all[($pos[$s['id']] + 1) % count($all)]['name'] : null], fn ($v) => $v !== null), $list),
    ];
    if ($admin) {
        $out['archived'] = count(array_filter(rows('stations'), 'is_archived'));
        $out['manage_page'] = assistant_link('admin.stations');
    }
    if (trim((string) ($a['date'] ?? '')) !== '') {
        $date = at_date($a['date'], today());
        $names = index_by(rows('stations'), 'station_id');
        $links = group_by(live_rows('duty_assignment_stations'), 'assignment_id');
        $who = [];
        foreach (live_rows('duty_assignments') as $d) {
            if ($d['duty_date'] !== $date || $d['duty_type'] !== 'WORK') {
                continue;
            }
            $sh = at_shift_text(duty_shift($d));
            foreach ($links[$d['assignment_id']] ?? [] as $l) {
                $st = $names[$l['station_id']]['station_name'] ?? '?';
                if ($q === '' || str_contains(mb_strtolower($st . ' ' . ($names[$l['station_id']]['short_name'] ?? '')), $q)) {
                    $who[$st][] = user_name((int) $d['staff_id']) . ($sh ? " ({$sh})" : '');
                }
            }
        }
        $out['covered_on'] = date('D, M j, Y', strtotime($date));
        $out['who_covered'] = $who ?: 'No one was on the schedule for that day' . ($q !== '' ? ' at that station.' : '.');
    }
    return $out;
}

// ── admins ──

function at_grading_queue(array $a): array
{
    require_once ROOT_PATH . '/components/schedule-grid.php';
    $q = mb_strtolower(trim((string) ($a['name'] ?? '')));
    $list = array_values(array_filter(grading_queue(), fn ($x) => $q === '' || str_contains(mb_strtolower($x['user']['name']), $q)));
    $lim = at_int($a['limit'] ?? null, 15, 1, 40);
    return [
        'to_grade' => count($list),
        'shifts' => array_map(fn ($x) => array_filter(['date' => date('D, M j', strtotime($x['date'])), 'name' => $x['user']['name'], 'shift' => at_shift_text($x['shift']),
            'stations' => implode(', ', array_map(fn ($s) => $s['station_name'], $x['stations'])) ?: null,
            'days_ago' => (int) round((strtotime(today()) - strtotime($x['date'])) / 86400)]), array_slice($list, 0, $lim)) ?: 'Every finished shift of the last four weeks is graded.',
        'how' => 'Grade them on Schedule & grades (Rate on the shift, or the list of shifts to grade at the top).',
    ];
}

function at_activity_log(array $a): array
{
    $q = mb_strtolower(trim((string) ($a['search'] ?? '')));
    $person = mb_strtolower(trim((string) ($a['person'] ?? '')));
    $module = mb_strtolower(trim((string) ($a['module'] ?? '')));
    $action = strtoupper(trim((string) ($a['action'] ?? '')));
    $from = !empty($a['from_date']) ? at_date($a['from_date'], '0000-00-00') : '';
    $to = !empty($a['to_date']) ? at_date($a['to_date'], '9999-12-31') : '';
    $logs = rows('audit_logs');
    usort($logs, fn ($x, $y) => (int) $y['audit_id'] <=> (int) $x['audit_id']);
    $hits = [];
    foreach ($logs as $l) {
        $d = substr($l['created_at'], 0, 10);
        if (($from !== '' && $d < $from) || ($to !== '' && $d > $to) || ($action !== '' && $l['action'] !== $action)
            || ($module !== '' && !str_contains(mb_strtolower((string) $l['module']), $module))
            || ($q !== '' && !str_contains(mb_strtolower((string) $l['description']), $q))) {
            continue;
        }
        $who = $l['user_id'] ? user_name((int) $l['user_id']) : 'System';
        if ($person !== '' && !str_contains(mb_strtolower($who), $person)) {
            continue;
        }
        $hits[] = ['when' => at_time($l['created_at']), 'who' => $who, 'action' => ucfirst(strtolower($l['action'])), 'module' => $l['module'], 'what' => at_snippet($l['description'], 240)];
    }
    $lim = at_int($a['limit'] ?? null, 15, 1, 40);
    return ['matches' => count($hits), 'entries' => array_slice($hits, 0, $lim) ?: 'Nothing in the activity log matches.', 'page' => assistant_link('admin.activity')];
}

function at_archive_contents(array $a, array $me): array
{
    $kind = mb_strtolower(trim((string) ($a['kind'] ?? '')));
    $q = mb_strtolower(trim((string) ($a['search'] ?? '')));
    $out = [];
    $n = 0;
    foreach (archived_items($me) as $group => $items) {   // each role sees its own groups
        if ($kind !== '' && !str_contains(mb_strtolower($group), $kind)) {
            continue;
        }
        $list = [];
        foreach ($items as $it) {
            if ($q !== '' && !str_contains(mb_strtolower($it['name'] . ' ' . $it['note']), $q)) {
                continue;
            }
            $list[] = array_filter(['what' => $it['what'], 'name' => $it['name'], 'note' => $it['note'] ?: null,
                'archived' => at_time($it['archived_at']), 'by' => $it['by'] ?: null]);
        }
        if ($list) {
            $out[$group] = array_slice($list, 0, 25);
            $n += count($list);
        }
    }
    return ['archived' => $n, 'groups' => $out ?: 'Nothing matching is archived.',
        'how' => 'Restore or delete them on the Archive page. Restoring puts an item back where it was.', 'page' => assistant_link('admin.archive')];
}

function at_product_performance(array $a): array
{
    $q = mb_strtolower(trim((string) $a['product']));
    $hits = array_values(array_filter(rows('products'), fn ($p) => !is_deleted($p) && str_contains(mb_strtolower($p['product_name'] . ' ' . $p['sku']), $q)));
    if (!$hits) {
        fail('No product matches "' . $a['product'] . '".');
    }
    usort($hits, fn ($x, $y) => [is_removed($x), mb_strlen($x['product_name'])] <=> [is_removed($y), mb_strlen($y['product_name'])]);
    $p = $hits[0];
    $pid = (int) $p['product_id'];
    $days = at_int($a['days'] ?? null, 30, 1, 365);
    [$start, $end, $prevStart] = at_window($days);
    $cancel = status_id('CANCELLED');
    $orders = index_by(rows('orders'), 'order_id');
    $ratings = index_by(rows('order_ratings'), 'order_id');
    $cur = ['pieces' => 0, 'revenue' => 0.0, 'orders' => []];
    $prev = ['pieces' => 0, 'revenue' => 0.0];
    $byChannel = [];
    $byType = [];
    $byDay = [];
    $allRevenue = [];
    foreach (rows('order_items') as $it) {
        $o = $orders[$it['order_id']] ?? null;
        if (!$o || !$o['placed_at'] || (int) $o['status_id'] === $cancel) {
            continue;
        }
        $d = substr($o['placed_at'], 0, 10);
        if ($d >= $start && $d <= $end) {
            $allRevenue[(int) $it['product_id']] = ($allRevenue[(int) $it['product_id']] ?? 0) + (float) $it['line_total'];
        }
        if ((int) $it['product_id'] !== $pid) {
            continue;
        }
        if ($d >= $prevStart && $d < $start) {
            $prev['pieces'] += (int) $it['quantity'];
            $prev['revenue'] += (float) $it['line_total'];
        } elseif ($d >= $start && $d <= $end) {
            $cur['pieces'] += (int) $it['quantity'];
            $cur['revenue'] += (float) $it['line_total'];
            $cur['orders'][(int) $o['order_id']] = true;
            $ch = channel_label($o['order_channel']);
            $byChannel[$ch] = ($byChannel[$ch] ?? 0) + (int) $it['quantity'];
            $ty = type_label($o['order_type']);
            $byType[$ty] = ($byType[$ty] ?? 0) + (int) $it['quantity'];
            $byDay[$d] = ($byDay[$d] ?? 0) + (int) $it['quantity'];
        }
    }
    arsort($allRevenue);
    $rank = array_search($pid, array_keys($allRevenue), true);
    arsort($byDay);
    $stars = [];
    $comments = [];
    foreach (array_keys($cur['orders']) as $oid) {
        if ($r = $ratings[$oid] ?? null) {
            $stars[] = (int) $r['rating'];
            if (trim((string) $r['comment']) !== '') {
                $comments[] = ['at' => $r['rated_at'], 'text' => (int) $r['rating'] . '★ ' . at_snippet($r['comment'], 150)];
            }
        }
    }
    usort($comments, fn ($x, $y) => strcmp($y['at'], $x['at']));
    $batches = index_by(rows('inventory_batches'), 'batch_id');
    $waste = ['WASTED' => 0, 'EXPIRED' => 0];
    foreach (rows('inventory_movements') as $m) {
        $d = substr($m['moved_at'], 0, 10);
        if ($d >= $start && $d <= $end && isset($waste[$m['movement_type']]) && (int) ($batches[$m['batch_id']]['product_id'] ?? 0) === $pid) {
            $waste[$m['movement_type']] += -(int) $m['quantity_change'];
        }
    }
    $live = catalog()[$pid] ?? null;
    $out = [
        'product' => $p['product_name'] . (is_archived($p) ? ' (archived)' : ''),
        'period' => date('M j', strtotime($start)) . ' – ' . date('M j, Y', strtotime($end)) . " ({$days} days)",
        'pieces_sold' => $cur['pieces'], 'revenue' => round($cur['revenue'], 2), 'orders' => count($cur['orders']),
        'previous_period' => ['pieces_sold' => $prev['pieces'], 'revenue' => round($prev['revenue'], 2)],
        'revenue_rank' => $rank !== false ? ($rank + 1) . ' of ' . count($allRevenue) . ' products sold in the period' : 'not sold in the period',
        'pieces_by_channel' => $byChannel ?: null, 'pieces_by_order_type' => $byType ?: null,
        'best_days' => array_map(fn ($d, $n) => date('D, M j', strtotime($d)) . ": {$n} pieces", array_slice(array_keys($byDay), 0, 3), array_slice($byDay, 0, 3)) ?: null,
        'wasted_pieces' => $waste['WASTED'], 'expired_pieces' => $waste['EXPIRED'],
        'ratings_of_orders_with_it' => $stars ? ['average' => round(array_sum($stars) / count($stars), 2), 'count' => count($stars)] : 'none in the period',
        'recent_comments' => $comments ? array_map(fn ($c) => $c['text'], array_slice($comments, 0, 3)) : null,
        'now' => $live ? array_filter(['price' => (float) $live['base_price'], 'availability' => $live['availability']['label'] . ($live['availability']['note'] ? ' — ' . $live['availability']['note'] : ''),
            'ready_pieces' => $live['availability']['ready'] ?? null, 'frozen_pieces' => $live['availability']['frozen'] ?? null], fn ($v) => $v !== null) : 'Not on the menu now.',
    ];
    if (count($hits) > 1) {
        $out['note'] = 'Several products match; showing ' . $p['product_name'] . '. Others: ' . implode(', ', array_map(fn ($h) => $h['product_name'], array_slice($hits, 1, 6)));
    }
    return array_filter($out, fn ($v) => $v !== null);
}

function at_closed_days(array $a): array
{
    $from = at_date($a['from_date'] ?? null, today());
    $days = at_int($a['days'] ?? null, 60, 1, 365);
    $to = date('Y-m-d', strtotime("$from +" . ($days - 1) . ' days'));
    [$open, $close] = cafe_times();
    $list = [];
    foreach (live_rows('cafe_special_days') as $d) {
        if ($d['special_date'] < $from || $d['special_date'] > $to) {
            continue;
        }
        $type = $d['day_type'] ?? 'CLOSED';
        $list[] = array_filter([
            'date' => date('D, M j, Y', strtotime($d['special_date'])), '_d' => $d['special_date'],
            'kind' => ['CLOSED' => 'Closed all day', 'HALF_DAY' => 'Half day', 'OPEN' => 'Open on a usual day off'][$type] ?? $type,
            'hours' => $type === 'CLOSED' ? null : date('g:i A', strtotime($d['open_time'] ?: $open)) . ' – ' . date('g:i A', strtotime($d['close_time'] ?: $close)),
            'reason' => SPECIAL_DAY_REASONS[$d['reason'] ?? ''] ?? null,
            'note_customers_see' => $d['note'] ?: null,
            'set_by' => $d['created_by'] ? user_name((int) $d['created_by']) : null,
            'set_on' => at_time($d['created_at'] ?? null),
        ]);
    }
    usort($list, fn ($x, $y) => strcmp($x['_d'], $y['_d']));
    return [
        'usual_days' => implode(', ', array_map(fn ($n) => WEEKDAY_NAMES[$n], cafe_open_weekdays())),
        'usual_hours' => date('g:i A', strtotime($open)) . ' – ' . date('g:i A', strtotime($close)),
        'range' => date('M j', strtotime($from)) . ' – ' . date('M j, Y', strtotime($to)),
        'special_days' => array_map(fn ($x) => array_diff_key($x, ['_d' => 1]), $list) ?: 'No closed days, half days or extra open days in this range.',
        'where_to_change' => 'Settings → Opening hours (the calendar).',
    ];
}

function at_customer_insights(array $a): array
{
    $days = at_int($a['days'] ?? null, 30, 1, 365);
    [$start, $end] = at_window($days);
    $cancel = status_id('CANCELLED');
    $firstOrder = [];
    foreach (rows('orders') as $o) {
        if ($o['customer_id'] && $o['placed_at']) {
            $c = (int) $o['customer_id'];
            $firstOrder[$c] = isset($firstOrder[$c]) ? min($firstOrder[$c], $o['placed_at']) : $o['placed_at'];
        }
    }
    $ratings = index_by(rows('order_ratings'), 'order_id');
    $perCustomer = [];
    $channel = [];
    $total = 0;
    $cancelled = ['total' => 0, 'by_customer' => 0, 'by_staff' => 0];
    $stars = [];
    foreach (rows('orders') as $o) {
        if (!$o['placed_at'] || substr($o['placed_at'], 0, 10) < $start || substr($o['placed_at'], 0, 10) > $end) {
            continue;
        }
        $total++;
        $ch = channel_label($o['order_channel']);
        $channel[$ch] = ($channel[$ch] ?? 0) + 1;
        if ((int) $o['status_id'] === $cancel) {
            $cancelled['total']++;
            if ($o['cancelled_by'] && $o['customer_id'] && (int) $o['cancelled_by'] === (int) $o['customer_id']) {
                $cancelled['by_customer']++;
            } else {
                $cancelled['by_staff']++;
            }
        } elseif ($o['customer_id']) {
            $c = (int) $o['customer_id'];
            $perCustomer[$c] ??= ['orders' => 0, 'spent' => 0.0, 'name' => trim($o['customer_first_name'] . ' ' . $o['customer_last_name'])];
            $perCustomer[$c]['orders']++;
            $perCustomer[$c]['spent'] += (float) $o['total_amount'];
        }
        if (isset($ratings[$o['order_id']])) {
            $stars[] = (int) $ratings[$o['order_id']]['rating'];
        }
    }
    $new = count(array_filter(array_keys($perCustomer), fn ($c) => substr($firstOrder[$c], 0, 10) >= $start));
    $repeat = count(array_filter($perCustomer, fn ($x) => $x['orders'] >= 2));
    uasort($perCustomer, fn ($x, $y) => $y['spent'] <=> $x['spent']);
    $custRole = role_id_of('CUSTOMER');
    $signUps = 0;
    $users = index_by(rows('users'), 'user_id');
    foreach (rows('user_roles') as $ur) {
        $u = $users[$ur['user_id']] ?? null;
        if ((int) $ur['role_id'] === $custRole && $u && substr((string) $u['created_at'], 0, 10) >= $start && !is_removed($ur)) {
            $signUps++;
        }
    }
    $n = count($perCustomer);
    return [
        'period' => date('M j', strtotime($start)) . ' – ' . date('M j, Y', strtotime($end)) . " ({$days} days)",
        'orders' => $total, 'orders_by_channel' => $channel,
        'customers_with_accounts_who_ordered' => $n,
        'new_customers' => $new, 'returning_customers' => $n - $new,
        'ordered_twice_or_more' => $repeat, 'repeat_rate' => $n ? round($repeat / $n * 100) . '%' : null,
        'new_accounts_signed_up' => $signUps,
        'top_customers' => array_map(fn ($x) => ['name' => $x['name'], 'orders' => $x['orders'], 'spent' => round($x['spent'], 2)], array_slice(array_values($perCustomer), 0, 5)),
        'cancelled' => $cancelled + ['rate' => $total ? round($cancelled['total'] / $total * 100, 1) . '%' : null],
        'average_rating' => $stars ? round(array_sum($stars) / count($stars), 2) . ' from ' . count($stars) . ' ratings' : 'no ratings in the period',
        'note' => 'Walk-in and phone orders without an account are counted in orders, not as customers.',
    ];
}
