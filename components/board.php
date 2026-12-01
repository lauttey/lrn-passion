<?php
/**
 * The staff order board: four columns (Order placed, Preparing, Ready / out for delivery, Done today)
 * of ticket cards. Used by pages/staff/orders.php for the first draw and for the refresh partial.
 */

/** Label of the button that moves an order to its next step. */
function next_step_label(array $o): ?string
{
    $type = $o['order_type'];
    return [
        'PLACED' => 'Start preparing',
        'PREPARING' => ['DELIVERY' => 'Send out for delivery', 'PICKUP' => 'Ready for pickup', 'DINE_IN' => 'Ready to serve'][$type] ?? 'Ready',
        'READY' => ['DELIVERY' => 'Delivered', 'PICKUP' => 'Picked up', 'DINE_IN' => 'Served'][$type] ?? 'Complete',
    ][$o['status_code']] ?? null;
}

/** Cash the café still has to collect for this order (0 when paid or paid online). */
function cash_to_collect(array $o): float
{
    if (in_array($o['payment_status'], ['PAID', 'REFUNDED'], true)) {
        return 0.0;
    }
    $p = $o['payment'] ?? null;
    return $p && $p['payment_method'] === 'CASH' ? (float) $o['total_amount'] : 0.0;
}

/** Where the order goes, short: "LRN 2 · IT room", "Angeles City", "Pick up". */
function ticket_where(array $o): string
{
    $d = $o['delivery'] ?? null;
    if (!$d) {
        return type_label($o['order_type']);
    }
    if ($d['delivery_area'] === 'LRN' && !empty($d['room'])) {
        return $d['room']['building']['building_name'] . ' · ' . $d['room']['room_name'];
    }
    return $d['city'] ?: 'Pampanga';
}

/** Minutes the order has been in the café's hands (from the next opening when it was placed while closed). */
function ticket_minutes(array $o): int
{
    return max(0, (int) floor((time() - strtotime(order_start_at($o))) / 60));
}

/**
 * One ticket on the board: just the order number, how long ago it came in (or finished), and the chat
 * button with its unread count. Clicking the ticket opens the full order in the pop-up; dragging it onto
 * the next column moves the order one step along.
 */
function ticket_card(array $o): string
{
    $code = $o['status_code'];
    $done = !in_array($code, ['PLACED', 'PREPARING', 'READY'], true);
    $mins = ticket_minutes($o);
    $late = !$done && (($code === 'PLACED' && $mins >= 10) || ($code === 'PREPARING' && $mins >= 30) || ($code === 'READY' && $mins >= 45));
    $name = trim($o['customer_first_name'] . ' ' . $o['customer_last_name']);
    $search = mb_strtolower($o['order_number'] . ' ' . $name . ' ' . $o['contact_number'] . ' ' . ticket_where($o));
    $unread = (int) ($o['unread'] ?? 0);

    $waiting = !$done && order_start_at($o) > now();   // placed while closed: starts when the café opens
    if ($done) {
        $endedAt = $code === 'CANCELLED' ? ($o['cancelled_at'] ?? $o['updated_at']) : ($o['completed_at'] ?? $o['updated_at']);
        $age = $o['status_label'] . ' ' . rel_time($endedAt);
    } elseif ($waiting) {
        $age = 'Starts ' . when_text(order_start_at($o));
        $late = false;
    } else {
        $age = human_minutes($mins) . ' ago';
    }
    $label = 'Open ' . $o['order_number'] . ', ' . ($done ? $age : 'placed ' . $age) . ', ' . type_label($o['order_type']) . ', ' . $name
        . ($unread ? ', ' . $unread . ' new message' . ($unread > 1 ? 's' : '') : '');

    // tickets still in progress can be dragged onto the next column only (scripts/pages/board.js)
    $drag = '';
    if (!$done) {
        $collect = $code === 'READY' ? cash_to_collect($o) : 0;
        $drag = ' draggable="true" data-next="' . ['PLACED' => 'PREPARING', 'PREPARING' => 'READY', 'READY' => 'DONE'][$code] . '"'
            . ' data-number="' . e($o['order_number']) . '" data-step="' . e(next_step_label($o)) . '"' . ($collect > 0 ? ' data-collect="' . e(money($collect)) . '"' : '')
            . ($code === 'PREPARING' && $o['order_type'] === 'DELIVERY' ? ' data-runner="1"' : '');
    }
    $h = '<article class="tcard tcard-' . strtolower($code) . ($unread ? ' has-unread' : '') . '" tabindex="0" role="button" aria-label="' . e($label) . '"'
        . ' data-open="' . (int) $o['order_id'] . '" data-type="' . e($o['order_type']) . '" data-search="' . e($search) . '"' . $drag . '>';
    $h .= '<div class="tcard-main"><span class="tcard-no">' . e($o['order_number']) . '</span>'
        . '<span class="tcard-age' . ($late ? ' is-late' : '') . ($waiting ? ' is-waiting' : '') . '" title="' . e(($done ? 'Placed ' : 'Placed at ') . fmt_datetime($o['placed_at']) . ($waiting ? ', while the café was closed' : '')) . '">' . icon($late ? 'alert' : 'clock') . e($age) . '</span></div>';
    if ($o['customer_id']) {
        $h .= chat_button($o, $unread, 'icon-btn tcard-chat', false, 'STAFF');
    }
    return $h . '</article>';
}

/** The four columns. */
function render_board(array $queue): string
{
    $cols = [
        'PLACED' => ['Order placed', 'New orders show up here first.', 'receipt'],
        'PREPARING' => ['Preparing', 'Orders the scholars are working on.', 'flame'],
        'READY' => ['Ready / out for delivery', 'Waiting at the counter or with a runner.', 'truck'],
        'DONE' => ['Done today', 'Completed and cancelled orders from today.', 'check'],
    ];
    $h = '<div class="board" data-board data-placed="' . count($queue['PLACED']) . '" data-placed-ids="' . e(implode(',', array_map(fn ($o) => $o['order_id'] . ':' . $o['order_number'] . ':' . type_label($o['order_type']), $queue['PLACED']))) . '">';
    foreach ($cols as $key => [$title, $emptyText, $ic]) {
        $list = $queue[$key];
        $h .= '<section class="bcol bcol-' . strtolower($key) . '" data-col="' . $key . '" aria-label="' . e($title) . '">';
        $h .= '<div class="bcol-head"><h2>' . icon($ic) . e($title) . '</h2><span class="n">' . count($list) . '</span></div><div class="bcards">';
        if (!$list) {
            $h .= '<p class="bcol-empty">' . e($emptyText) . '</p>';
        }
        foreach ($list as $o) {
            $h .= ticket_card($o);
        }
        $h .= '</div></section>';
    }
    return $h . '</div>';
}
