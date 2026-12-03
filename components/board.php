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
/** Waiting-time colour: green while fresh, amber when it's getting long, red when late. */
function ticket_age_tone(array $o): string
{
    $code = $o['status_code'];
    if (!in_array($code, ['PLACED', 'PREPARING', 'READY'], true) || order_start_at($o) > now()) {
        return '';
    }
    $m = ticket_minutes($o);
    [$warn, $late] = ['PLACED' => [5, 10], 'PREPARING' => [15, 30], 'READY' => [20, 45]][$code];
    return $m >= $late ? 'age-late' : ($m >= $warn ? 'age-warn' : 'age-ok');
}

/** The one big "next step" button of a ticket (scripts/pages/board.js advance()). */
function next_step_button(array $o, string $class = 'btn btn-primary tcard-next'): string
{
    $code = $o['status_code'];
    if (!in_array($code, ['PLACED', 'PREPARING', 'READY'], true)) {
        return '';
    }
    $collect = $code === 'READY' ? cash_to_collect($o) : 0;
    $step = next_step_label($o);
    $ico = ['PLACED' => 'flame', 'PREPARING' => $o['order_type'] === 'DELIVERY' ? 'truck' : 'check', 'READY' => 'check'][$code];
    return '<button type="button" class="' . e($class) . '" data-advance="' . (int) $o['order_id'] . '" data-number="' . e($o['order_number']) . '" data-step="' . e($step) . '"'
        . ($collect > 0 ? ' data-collect="' . e(money($collect)) . '"' : '') . ($code === 'PREPARING' && $o['order_type'] === 'DELIVERY' ? ' data-runner="1"' : '')
        . ' title="Next step: ' . e($step) . '">' . icon($ico) . '<span>' . e($step) . '</span></button>';
}

/** Items in one line: "2× Butter croissant, Americano (Large)". */
function ticket_items(array $o): string
{
    return implode(', ', array_map(fn ($i) => ((int) $i['quantity'] > 1 ? (int) $i['quantity'] . '× ' : '') . $i['product_name'] . ($i['size_name'] ? ' (' . $i['size_name'] . ')' : ''), $o['items'] ?? []));
}

function ticket_card(array $o, string $layout = 'board'): string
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
    $tone = ticket_age_tone($o);
    $ageHtml = '<span class="tcard-age' . ($late ? ' is-late' : '') . ($waiting ? ' is-waiting' : '') . '" title="' . e(($done ? 'Placed ' : 'Placed at ') . fmt_datetime($o['placed_at']) . ($waiting ? ', while the café was closed' : '')) . '">' . icon($late ? 'alert' : 'clock') . e($age) . '</span>';
    $chat = $o['customer_id'] ? chat_button($o, $unread, 'icon-btn tcard-chat', false, 'STAFF') : '';
    $attrs = ' tabindex="0" role="button" aria-label="' . e($label) . '" data-open="' . (int) $o['order_id'] . '" data-type="' . e($o['order_type']) . '" data-search="' . e($search) . '"';
    $cls = 'tcard tcard-' . strtolower($code) . ($unread ? ' has-unread' : '') . ($tone ? ' ' . $tone : '');

    if ($layout === 'table') {
        // one row: number, customer, type and where, items, age, total, next step
        return '<tr class="' . $cls . '"' . $attrs . '><td class="nowrap"><strong class="tcard-no">' . e($o['order_number']) . '</strong></td>'
            . '<td>' . e($name ?: 'Walk-in') . '</td><td class="small nowrap">' . icon(type_icon($o['order_type'])) . ' ' . e(ticket_where($o)) . '</td>'
            . '<td class="small tcard-items">' . e(ticket_items($o)) . '</td><td class="nowrap">' . $ageHtml . '</td>'
            . '<td class="nowrap">' . money($o['total_amount']) . '</td><td class="actions nowrap">' . next_step_button($o, 'btn btn-sm btn-primary tcard-next') . $chat . '</td></tr>';
    }
    $h = '<article class="' . $cls . ' tcard-' . e($layout) . '"' . $attrs . ($layout === 'board' ? $drag : '') . '>';
    $h .= '<div class="tcard-main"><span class="tcard-no">' . e($o['order_number']) . '</span>' . $ageHtml . '</div>';
    if ($layout !== 'compact') {
        $h .= '<div class="tcard-info"><span class="tcard-who">' . icon(type_icon($o['order_type'])) . e($name ?: 'Walk-in') . ' · ' . e(ticket_where($o)) . '</span>'
            . '<span class="tcard-items">' . e(ticket_items($o)) . '</span></div>';
    }
    if ($layout === 'list') {
        $h .= '<span class="tcard-total">' . money($o['total_amount']) . '</span>';
    }
    $h .= $chat;
    if ($layout !== 'compact' && !$done) {
        $h .= next_step_button($o);
    }
    return $h . '</article>';
}

/** The four columns. */
/**
 * The orders in the chosen layout (staff pick it; saved in their browser):
 *   board    four columns, tickets drag to the next column
 *   list     one list per stage, wide rows with the customer and items
 *   table    one table per stage
 *   compact  small tiles, many at a glance
 */
const BOARD_LAYOUTS = ['board' => ['Board', 'layout'], 'list' => ['List', 'menu'], 'table' => ['Table', 'table'], 'compact' => ['Tiles', 'layers']];

function render_board(array $queue, string $layout = 'board'): string
{
    $layout = isset(BOARD_LAYOUTS[$layout]) ? $layout : 'board';
    if ($layout !== 'board') {
        return render_board_stacked($queue, $layout);
    }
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
            $h .= ticket_card($o, 'board');
        }
        $h .= '</div></section>';
    }
    return $h . '</div>';
}

/** List, table and tiles: the stages one under the other (still .bcol / .tcard, so the filters work the same). */
function render_board_stacked(array $queue, string $layout): string
{
    $cols = ['PLACED' => ['Order placed', 'receipt'], 'PREPARING' => ['Preparing', 'flame'], 'READY' => ['Ready / out for delivery', 'truck'], 'DONE' => ['Done today', 'check']];
    $h = '<div class="board board-' . $layout . '" data-board data-placed="' . count($queue['PLACED']) . '" data-placed-ids="' . e(implode(',', array_map(fn ($o) => $o['order_id'] . ':' . $o['order_number'] . ':' . type_label($o['order_type']), $queue['PLACED']))) . '">';
    foreach ($cols as $key => [$title, $ic]) {
        $list = $queue[$key];
        $h .= '<section class="bcol bcol-' . strtolower($key) . '" data-col="' . $key . '" aria-label="' . e($title) . '">';
        $h .= '<div class="bcol-head"><h2>' . icon($ic) . e($title) . '</h2><span class="n">' . count($list) . '</span></div>';
        if ($layout === 'table') {
            $h .= '<div class="table-wrap"><table class="table table-compact"><thead><tr><th>Order</th><th>Customer</th><th>Type</th><th>Items</th><th>Waiting</th><th>Total</th><th><span class="visually-hidden">Actions</span></th></tr></thead><tbody class="bcards">';
            foreach ($list as $o) {
                $h .= ticket_card($o, 'table');
            }
            $h .= '</tbody></table>' . (!$list ? '<p class="bcol-empty">Nothing here.</p>' : '') . '</div>';
        } else {
            $h .= '<div class="bcards">' . (!$list ? '<p class="bcol-empty">Nothing here.</p>' : '');
            foreach ($list as $o) {
                $h .= ticket_card($o, $layout);
            }
            $h .= '</div>';
        }
        $h .= '</section>';
    }
    return $h . '</div>';
}
