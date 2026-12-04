<?php
/**
 * The order receipt as a PDF, for customers (My orders) and staff (orders board, POS).
 * One page, 5.5 inches wide; the page grows with the number of items.
 */
require_once ROOT_PATH . '/includes/pdf.php';

/** Can this user get the receipt of $order? Its customer can, and so can staff and supervisors (the order pages). */
function can_see_receipt(array $order, array $user): bool
{
    $codes = user_role_codes((int) $user['user_id']);
    return (int) ($order['customer_id'] ?? 0) === (int) $user['user_id'] || in_array('STAFF', $codes, true) || in_array('SUPERVISOR', $codes, true);
}

function receipt_filename(array $order): string
{
    return 'Passion-receipt-' . preg_replace('/[^A-Za-z0-9-]/', '', $order['order_number']) . '.pdf';
}

/**
 * @param array $o      order_full()
 * @param bool  $staff  staff copy: adds the PayMongo reference and who printed it
 */
function receipt_pdf(array $o, array $viewer, bool $staff = false): string
{
    $W = 396;
    // lay it out once to measure the height, then for real
    $h = receipt_draw(new Pdf($W, 5000), $o, $viewer, $staff);
    $pdf = new Pdf($W, $h);
    receipt_draw($pdf, $o, $viewer, $staff);
    return $pdf->output('Passion receipt ' . $o['order_number']);
}

/**
 * What the receipt says, apart from the drawing: used by the PDF and by the receipt e-mail, so both always match.
 * @return array{cancelled: bool, status: string, status_tone: string, title: string, rows: array, payment: array}
 */
function receipt_parts(array $o, bool $staff = false): array
{
    $pay = $o['payment'];
    $d = $o['delivery'];
    $cancelled = $o['status_code'] === 'CANCELLED';
    [$status, $tone] = $cancelled ? ['CANCELLED', 'bad']
        : match ($o['payment_status']) {
            'PAID' => ['PAID', 'ok'],
            'REFUNDED' => ['REFUNDED', 'muted'],
            default => ['NOT PAID YET', 'warn'],
        };
    $rows = [
        ['Placed', fmt_datetime_full($o['placed_at'])],
        ['Order', type_label($o['order_type']) . ' · ' . channel_label($o['order_channel'])],
        ['Customer', trim($o['customer_first_name'] . ' ' . $o['customer_last_name'])],
        ['Mobile', $o['contact_number']],
    ];
    if ($o['taken_by']) {
        $rows[] = ['Served by', user_name((int) $o['taken_by'])];
    }
    if ($d) {
        if ($d['delivery_area'] === 'LRN' && !empty($d['room'])) {
            $rows[] = ['Deliver to', $d['room']['building']['building_name'] . ' · ' . $d['room']['room_name'] . ' (' . $d['room']['floor_label'] . ')' . ($d['department'] ? ' · ' . $d['department'] : '')];
        } else {
            $addr = (string) $d['address_text'];
            $rows[] = ['Deliver to', $d['city'] && stripos($addr, $d['city']) === false ? trim($addr . ', ' . $d['city'], ', ') : $addr];
        }
        if ($d['delivered_at']) {
            $rows[] = ['Delivered', fmt_datetime_full($d['delivered_at'])];
        }
    }
    if ($o['completed_at'] && !$d) {
        $rows[] = ['Completed', fmt_datetime_full($o['completed_at'])];
    }
    if ($cancelled) {
        $rows[] = ['Cancelled', fmt_datetime_full($o['cancelled_at']) . ($o['cancel_reason'] ? ' · ' . $o['cancel_reason'] : '')];
    }
    $box = [];
    $box[] = ['Payment', method_label($pay)];
    if ($pay && $pay['amount_tendered'] !== null) {
        $box[] = ['Cash received', money($pay['amount_tendered'])];
        $box[] = ['Change', money($pay['change_given'])];
    }
    if ($pay && $pay['paid_at']) {
        $box[] = ['Paid on', fmt_datetime_full($pay['paid_at'])];
    }
    if ($pay && $pay['received_by']) {
        $box[] = ['Received by', user_name((int) $pay['received_by'])];
    }
    if ($pay && $pay['paymongo_payment_id']) {
        $box[] = ['Reference', $pay['paymongo_payment_id']];
    }
    if ($o['payment_status'] !== 'PAID' && !$cancelled && $o['payment_status'] !== 'REFUNDED') {
        $box[] = ['To pay', $pay && $pay['payment_method'] === 'CASH'
            ? ($o['order_type'] === 'DELIVERY' ? 'Cash to the runner on delivery' : 'Cash at the counter')
            : 'Online payment not finished yet'];
    }
    return ['cancelled' => $cancelled, 'status' => $status, 'status_tone' => $tone,
        'title' => $cancelled ? 'Cancelled order' : ($o['payment_status'] === 'PAID' ? 'Receipt' : 'Order summary'),
        'rows' => $rows, 'payment' => $box];
}

/** Draws the receipt and returns the page height it needs. */
function receipt_draw(Pdf $p, array $o, array $viewer, bool $staff): float
{
    $ink = [0.141, 0.071, 0.098];
    $ink2 = [0.365, 0.282, 0.318];
    $muted = [0.545, 0.467, 0.502];
    $rose = [0.690, 0.165, 0.373];
    $green = [0.106, 0.502, 0.282];
    $amber = [0.604, 0.416, 0.055];
    $red = [0.769, 0.184, 0.247];
    $rule = [0.886, 0.835, 0.851];
    $M = 30;
    $R = $p->w - $M;
    $CW = $R - $M;
    $pay = $o['payment'];
    $d = $o['delivery'];

    // ── header: rose mark, name, café details; status on the right
    $logo = json_decode((string) file_get_contents(ROOT_PATH . '/assets/pdf/logo.json'), true);
    $p->drawing($logo['ops'], $M, 30, 38 / $logo['size']);
    $p->text($M + 48, 50, setting('cafe_name', 'Passion'), 'serif', 20, $ink);
    $p->text($M + 48, 64, 'La Rose Noire Foundation', 'regular', 8.5, $muted);

    $parts = receipt_parts($o, $staff);
    $cancelled = $parts['cancelled'];
    $stLabel = $parts['status'];
    $stColor = ['ok' => $green, 'muted' => $muted, 'warn' => $amber, 'bad' => $red][$parts['status_tone']];
    $sw = $p->width($stLabel, 'bold', 8) + 16;
    $p->rect($R - $sw, 34, $sw, 18, null, 9, $stColor, 1);
    $p->text($R - $sw / 2, 46.5, $stLabel, 'bold', 8, $stColor, 'center');

    $y = 92;
    foreach (array_filter([setting('cafe_address'), trim(setting('cafe_phone') . '  ·  ' . setting('cafe_email'), ' ·')]) as $line) {
        $p->text($M, $y, $line, 'regular', 8.5, $ink2);
        $y += 12;
    }
    $y += 10;

    // ── title
    $p->text($M, $y + 14, $parts['title'], 'serif', 17, $ink);
    $p->text($R, $y + 14, $o['order_number'], 'bold', 11, $rose, 'right');
    $y += 30;
    $p->line($M, $y, $R, $y, 0.8, $rule);
    $y += 16;

    // ── details: two columns of label / value
    $rows = $parts['rows'];
    foreach ($rows as [$k, $v]) {
        $p->text($M, $y, $k, 'regular', 8.5, $muted);
        foreach ($p->wrap((string) $v, 'regular', 9, $CW - 78) as $i => $line) {
            $p->text($M + 78, $y + $i * 12, $line, 'regular', 9, $ink);
            $last = $i;
        }
        $y += 14 + $last * 12;
    }
    $y += 6;

    // ── items
    $p->rect($M, $y, $CW, 20, [0.984, 0.965, 0.973], 4);
    $p->text($M + 8, $y + 13.5, 'QTY', 'bold', 7.5, $muted);
    $p->text($M + 40, $y + 13.5, 'ITEM', 'bold', 7.5, $muted);
    $p->text($R - 8, $y + 13.5, 'AMOUNT', 'bold', 7.5, $muted, 'right');
    $y += 34;
    foreach ($o['items'] as $it) {
        $p->text($M + 8, $y, (int) $it['quantity'] . '×', 'bold', 9.5, $ink);
        $nameLines = $p->wrap($it['product_name'] . ($it['size_name'] ? ' (' . $it['size_name'] . ')' : ''), 'bold', 9.5, $CW - 130);
        foreach ($nameLines as $i => $line) {
            $p->text($M + 40, $y + $i * 12.5, $line, 'bold', 9.5, $ink);
        }
        $p->text($R - 8, $y, money($it['line_total']), 'bold', 9.5, $ink, 'right');
        $y += count($nameLines) * 12.5;
        $extra = [];
        foreach ($it['addons'] as $a) {
            $extra[] = '+ ' . $a['addon_name'] . ((float) $a['addon_price'] ? ' (' . money($a['addon_price']) . ')' : '');
        }
        if ($it['special_instructions']) {
            $extra[] = '“' . $it['special_instructions'] . '”';
        }
        $extra[] = money($it['unit_price']) . ' each';
        foreach ($p->wrap(implode('   ', $extra), 'regular', 8, $CW - 130) as $line) {
            $p->text($M + 40, $y, $line, 'regular', 8, $muted);
            $y += 11;
        }
        $y += 9;
    }
    $p->line($M, $y - 4, $R, $y - 4, 0.6, $rule, [2, 2]);
    $y += 12;

    // ── totals
    $sum = function (string $label, string $value, bool $big = false) use ($p, &$y, $M, $R, $ink, $ink2) {
        $p->text($M + 150, $y, $label, $big ? 'bold' : 'regular', $big ? 11 : 9, $big ? $ink : $ink2);
        $p->text($R - 8, $y, $value, $big ? 'bold' : 'regular', $big ? 13 : 9, $ink, 'right');
        $y += $big ? 20 : 15;
    };
    $sum('Subtotal', money($o['subtotal']));
    if ($o['order_type'] === 'DELIVERY') {
        $sum('Delivery', (float) $o['delivery_fee'] ? money($o['delivery_fee']) : 'Free');
    }
    $y += 4;
    $p->line($M + 150, $y - 12, $R, $y - 12, 0.8, $rule);
    $y += 4;
    $sum('Total', money($o['total_amount']), true);
    $y += 4;

    // ── payment
    $box = $parts['payment'];
    $bh = 16 + count($box) * 14;
    $p->rect($M, $y, $CW, $bh, [0.984, 0.965, 0.973], 6);
    $by = $y + 18;
    foreach ($box as [$k, $v]) {
        $p->text($M + 12, $by, $k, 'regular', 8.5, $muted);
        $p->text($R - 12, $by, $v, 'regular', 9, $ink, 'right');
        $by += 14;
    }
    $y += $bh + 22;

    // ── footer
    $p->text($p->w / 2, $y, 'Thank you for supporting the scholars of the La Rose Noire Foundation.', 'regular', 8.5, $ink2, 'center');
    $y += 13;
    $p->text($p->w / 2, $y, 'This is not an official receipt.', 'regular', 7.5, $muted, 'center');
    $y += 11;
    $p->text($p->w / 2, $y, ($staff ? 'Staff copy · printed by ' . full_name($viewer) . ' · ' : 'Printed ') . fmt_datetime_full(now()), 'regular', 7, $muted, 'center');
    return $y + 30;
}

/** "Dec 1, 2026, 7:31 AM" */
function fmt_datetime_full(?string $value): string
{
    return $value ? date('M j, Y, g:i A', strtotime($value)) : '';
}
