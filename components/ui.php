<?php
/**
 * View helpers shared by every page: icons, badges, product cards, the order progress steps,
 * stars, chips and the small layout pictures used in the home page builder.
 */

function icon(string $name, string $class = 'icon'): string
{
    $p = [
        'home' => '<path d="M3 11.5 12 4l9 7.5"/><path d="M5.5 10v9.5h13V10"/><path d="M10 19.5v-5h4v5"/>',
        'menu-book' => '<path d="M4 5.5c2.5-1 5-1 8 1 3-2 5.5-2 8-1v13c-2.5-1-5-1-8 1-3-2-5.5-2-8-1z"/><path d="M12 6.5v13"/>',
        'cart' => '<path d="M3 4h2.5l2 11h10.5l2-8H7"/><circle cx="9.5" cy="19" r="1.4"/><circle cx="17" cy="19" r="1.4"/>',
        'receipt' => '<path d="M6 3h12v18l-3-2-3 2-3-2-3 2z"/><path d="M9 8h6M9 12h6M9 16h3"/>',
        'user' => '<circle cx="12" cy="8" r="3.6"/><path d="M4.5 20c1.2-3.6 4-5.4 7.5-5.4s6.3 1.8 7.5 5.4"/>',
        'users' => '<circle cx="9" cy="8.5" r="3.2"/><path d="M3 19.5c.9-3.2 3.2-4.8 6-4.8s5.1 1.6 6 4.8"/><path d="M16 5.6a3 3 0 0 1 0 5.8M18 14.9c1.6.7 2.6 2.2 3 4.6"/>',
        'shield' => '<path d="M12 3 5 6v6c0 4.2 2.9 7.4 7 9 4.1-1.6 7-4.8 7-9V6z"/><path d="m9 12 2.2 2.2L15.5 10"/>',
        'clipboard' => '<rect x="5" y="4.5" width="14" height="16.5" rx="2"/><path d="M9 4.5V3h6v1.5"/><path d="M8.5 10h7M8.5 13.5h7M8.5 17h4"/>',
        'cog' => '<circle cx="12" cy="12" r="3"/><path d="M12 2.8v2.4M12 18.8v2.4M4.9 4.9l1.7 1.7M17.4 17.4l1.7 1.7M2.8 12h2.4M18.8 12h2.4M4.9 19.1l1.7-1.7M17.4 6.6l1.7-1.7"/>',
        'chart' => '<path d="M4 20V4"/><path d="M4 20h16"/><path d="M8 16v-5M12 16V8M16 16v-3"/>',
        'box' => '<path d="m12 3 8 4.5v9L12 21l-8-4.5v-9z"/><path d="m4 7.5 8 4.5 8-4.5M12 12v9"/>',
        'calendar' => '<rect x="3.5" y="5" width="17" height="15.5" rx="2"/><path d="M3.5 10h17M8 3v4M16 3v4"/>',
        'calendar-check' => '<rect x="3.5" y="5" width="17" height="15.5" rx="2"/><path d="M3.5 10h17M8 3v4M16 3v4"/><path d="m9 15 2 2 4-4"/>',
        'star' => '<path d="m12 3.5 2.6 5.4 5.9.8-4.3 4.1 1 5.8L12 16.9l-5.2 2.7 1-5.8L3.5 9.7l5.9-.8z"/>',
        'register' => '<rect x="4" y="10" width="16" height="10" rx="1.5"/><path d="M7 10V5h10v5"/><path d="M8 14h2M12 14h2M8 17h8"/>',
        'clock' => '<circle cx="12" cy="12" r="8.5"/><path d="M12 7.5V12l3 2"/>',
        'history' => '<path d="M4.5 12a7.5 7.5 0 1 0 2.2-5.3"/><path d="M4.5 4.5v3.8h3.8"/><path d="M12 8v4.2l2.8 1.8"/>',
        'bell' => '<path d="M6 16.5V11a6 6 0 0 1 12 0v5.5l1.5 2h-15z"/><path d="M10 20.5a2.2 2.2 0 0 0 4 0"/>',
        'logout' => '<path d="M14 4h4.5v16H14"/><path d="M10 8l-4 4 4 4M6 12h10"/>',
        'login' => '<path d="M14 4h4.5v16H14"/><path d="M8 8l4 4-4 4M3 12h9"/>',
        'plus' => '<path d="M12 5v14M5 12h14"/>',
        'minus' => '<path d="M5 12h14"/>',
        'edit' => '<path d="M4 20h4l10.5-10.5-4-4L4 16z"/><path d="m13 7 4 4"/>',
        'search' => '<circle cx="11" cy="11" r="6.5"/><path d="m16 16 4.5 4.5"/>',
        'check' => '<path d="m5 12.5 4.5 4.5L19 7.5"/>',
        'x' => '<path d="M6 6l12 12M18 6 6 18"/>',
        'chevron-right' => '<path d="m9.5 5.5 6.5 6.5-6.5 6.5"/>',
        'chevron-left' => '<path d="m14.5 5.5-6.5 6.5 6.5 6.5"/>',
        'chevron-down' => '<path d="m5.5 9.5 6.5 6.5 6.5-6.5"/>',
        'chevron-up' => '<path d="m5.5 14.5 6.5-6.5 6.5 6.5"/>',
        'arrow-right' => '<path d="M4 12h15M13 6l6 6-6 6"/>',
        'truck' => '<path d="M3 6.5h11v10H3zM14 10h4l3 3.5v3h-7"/><circle cx="7" cy="17.5" r="1.8"/><circle cx="17.5" cy="17.5" r="1.8"/>',
        'bag' => '<path d="M5 8h14l-1 12.5H6z"/><path d="M9 8V6.5a3 3 0 0 1 6 0V8"/>',
        'cup' => '<path d="M5 8h11v6a5 5 0 0 1-5 5h-1a5 5 0 0 1-5-5z"/><path d="M16 9.5h1.5a2.5 2.5 0 0 1 0 5H16"/><path d="M8 3.5c0 1.2 1 1.2 1 2.5M11.5 3.5c0 1.2 1 1.2 1 2.5"/>',
        'table' => '<path d="M3.5 9h17M6 9v10M18 9v10M4.5 9 6.5 5h11l2 4"/>',
        'flame' => '<path d="M12 21c-3.6 0-6-2.6-6-5.8 0-3.5 2.6-5 3.6-8.2 2.3 1.5 3.1 3.4 3.1 5.2 1-.8 1.7-2 1.8-3.4 2 1.7 3.5 4 3.5 6.4 0 3.2-2.4 5.8-6 5.8z"/>',
        'snow' => '<path d="M12 3v18M4.2 7.5l15.6 9M4.2 16.5l15.6-9"/><path d="m9.5 4.5 2.5 2 2.5-2M9.5 19.5l2.5-2 2.5 2"/>',
        'alert' => '<path d="M12 4 2.8 19.5h18.4z"/><path d="M12 10v4.5M12 17.2v.3"/>',
        'info' => '<circle cx="12" cy="12" r="8.5"/><path d="M12 11v5.5M12 7.8v.3"/>',
        'refresh' => '<path d="M19 12a7 7 0 1 1-2.1-5"/><path d="M19 4.5V9h-4.5"/>',
        'eye' => '<path d="M2.5 12S6 5.5 12 5.5 21.5 12 21.5 12 18 18.5 12 18.5 2.5 12 2.5 12z"/><circle cx="12" cy="12" r="2.8"/>',
        'eye-off' => '<path d="M3 3l18 18"/><path d="M10.6 5.6A9.6 9.6 0 0 1 12 5.5C18 5.5 21.5 12 21.5 12a17 17 0 0 1-3 3.9M6.6 6.7A16 16 0 0 0 2.5 12S6 18.5 12 18.5c1.6 0 3-.4 4.3-1"/><path d="M9.9 9.9a2.8 2.8 0 0 0 4 4"/>',
        'menu' => '<path d="M4 7h16M4 12h16M4 17h16"/>',
        'layers' => '<path d="m12 3.5 9 4.8-9 4.8-9-4.8z"/><path d="m3 12.5 9 4.8 9-4.8"/><path d="m3 16.5 9 4.8 9-4.8"/>',
        'layout' => '<rect x="3.5" y="4" width="17" height="16" rx="2"/><path d="M3.5 9h17M9.5 9v11"/>',
        'filter' => '<path d="M4 5h16l-6 7.5V19l-4-2v-4.5z"/>',
        'phone' => '<path d="M6.5 3.5h3l1.5 4.5-2 1.5a11 11 0 0 0 5.5 5.5l1.5-2 4.5 1.5v3a2 2 0 0 1-2 2A15.5 15.5 0 0 1 4.5 5.5a2 2 0 0 1 2-2z"/>',
        'archive' => '<rect x="3.5" y="4.5" width="17" height="4.5" rx="1"/><path d="M5 9v10.5h14V9"/><path d="M10 13h4"/>',
        'trash' => '<path d="M4.5 7h15M9.5 7V4.5h5V7M6.5 7l1 13h9l1-13"/>',
        'restore' => '<path d="M4 12a8 8 0 1 0 2.4-5.7"/><path d="M4 4.5V9h4.5"/>',
        'pin' => '<path d="M12 21s-6.5-6.2-6.5-11a6.5 6.5 0 0 1 13 0c0 4.8-6.5 11-6.5 11z"/><circle cx="12" cy="10" r="2.3"/>',
        'map' => '<path d="m3.5 6.5 5.5-2 6 2 5.5-2v13l-5.5 2-6-2-5.5 2z"/><path d="M9 4.5v13M15 6.5v13"/>',
        'building' => '<path d="M4.5 20.5V5l8-2v17.5M12.5 8.5l7 2v10"/><path d="M3 20.5h18M7.5 8h2M7.5 11.5h2M7.5 15h2M15.5 13h1.5M15.5 16.5h1.5"/>',
        'chat' => '<path d="M4.5 5.5h15v10h-9l-4.5 3.5v-3.5h-1.5z"/><path d="M8.5 9.5h7M8.5 12.5h4.5"/>',
        'send' => '<path d="M4 12 20 4l-4 16-4-7z"/><path d="m12 13 8-9"/>',
        'download' => '<path d="M12 4v11M7.5 10.5 12 15l4.5-4.5M5 19.5h14"/>',
        'image' => '<rect x="3.5" y="5" width="17" height="14" rx="2"/><circle cx="9" cy="10" r="1.8"/><path d="m20.5 16-5-5-8 8"/>',
        'video' => '<rect x="3" y="6" width="13" height="12" rx="2"/><path d="m16 10 5-3v10l-5-3"/>',
        'grip' => '<circle cx="9" cy="6" r="1"/><circle cx="15" cy="6" r="1"/><circle cx="9" cy="12" r="1"/><circle cx="15" cy="12" r="1"/><circle cx="9" cy="18" r="1"/><circle cx="15" cy="18" r="1"/>',
        'upload' => '<path d="M12 16V4.5M7.5 9 12 4.5 16.5 9M5 19.5h14"/>',
        'link' => '<path d="M10 14a4 4 0 0 0 5.7 0l3-3a4 4 0 0 0-5.7-5.7l-1 1"/><path d="M14 10a4 4 0 0 0-5.7 0l-3 3a4 4 0 0 0 5.7 5.7l1-1"/>',
        'cash' => '<rect x="2.5" y="6" width="19" height="12" rx="2"/><circle cx="12" cy="12" r="2.5"/><path d="M6 9.5v5M18 9.5v5"/>',
        'qr' => '<rect x="4" y="4" width="6" height="6" rx="1"/><rect x="14" y="4" width="6" height="6" rx="1"/><rect x="4" y="14" width="6" height="6" rx="1"/><path d="M14 14h2v2h-2zM18 14h2M14 18h2M18 18h2v2"/>',
        'card' => '<rect x="3" y="6" width="18" height="12.5" rx="2"/><path d="M3 10.5h18M7 15h4"/>',
        'sparkle' => '<path d="M12 3.5 13.8 10 20.5 12l-6.7 2L12 20.5 10.2 14 3.5 12l6.7-2z"/>',
        'oven' => '<rect x="4" y="3.5" width="16" height="17" rx="2"/><path d="M4 8h16"/><rect x="7" y="11" width="10" height="6.5" rx="1"/><path d="M7.5 5.8h.01M10.5 5.8h.01"/>',
        'trash-off' => '<path d="M4.5 7h15M9.5 7V4.5h5V7M6.5 7l1 13h9l1-13"/><path d="M10 11v5M14 11v5"/>',
        'sliders' => '<path d="M5 6h14M5 12h14M5 18h14"/><circle cx="9" cy="6" r="2" fill="currentColor"/><circle cx="15" cy="12" r="2" fill="currentColor"/><circle cx="8" cy="18" r="2" fill="currentColor"/>',
        'external' => '<path d="M14 4.5h5.5V10M19.5 4.5 11 13"/><path d="M18 14v5.5H4.5V6H10"/>',
        'steps' => '<circle cx="5.5" cy="6" r="2"/><circle cx="5.5" cy="12" r="2"/><circle cx="5.5" cy="18" r="2"/><path d="M10.5 6h9.5M10.5 12h9.5M10.5 18h9.5"/>',
        'sun' => '<circle cx="12" cy="12" r="4"/><path d="M12 2.5v2.5M12 19v2.5M4.6 4.6l1.8 1.8M17.6 17.6l1.8 1.8M2.5 12H5M19 12h2.5M4.6 19.4l1.8-1.8M17.6 6.4l1.8-1.8"/>',
    ][$name] ?? '<circle cx="12" cy="12" r="8"/>';
    return '<svg class="' . e($class) . '" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' . $p . '</svg>';
}

function order_badge(array $order): string
{
    $code = $order['status_code'] ?? status_code((int) $order['status_id']);
    $label = $order['status_label'] ?? status_label($order);
    return '<span class="badge tone-' . status_tone($code) . '"><span class="dot"></span>' . e($label) . '</span>';
}

/** The order chat closes once the order is rated or cancelled, or two days after it was completed. */
function chat_closed(array $o): bool
{
    $code = $o['status_code'] ?? status_code((int) $o['status_id']);
    return in_array($code, ['RATED', 'CANCELLED'], true) || ($code === 'COMPLETED' && !empty($o['completed_at']) && strtotime($o['completed_at']) < strtotime('-2 days'));
}

/**
 * Button that opens the order's chat in a pop-up (scripts/chat.js). $unread shows a count on it.
 * $side 'STAFF' opens the café's side of the thread (the staff board and order history).
 */
function chat_button(array $o, int $unread = 0, string $class = 'btn', bool $label = true, string $side = 'CUSTOMER'): string
{
    $staff = $side === 'STAFF';
    return '<button type="button" class="' . e($class) . ' chat-open-btn" data-chat-open="' . (int) $o['order_id'] . '" data-number="' . e($o['order_number']) . '"'
        . ($staff ? ' data-side="STAFF" data-with="' . e($o['customer_first_name']) . '"' : '')
        . (chat_closed($o) ? ' data-chat-closed="1"' : '') . ' aria-label="Chat about ' . e($o['order_number']) . ($unread ? ', ' . $unread . ' new' : '') . '"'
        . ' title="' . ($staff ? 'Chat with ' . e($o['customer_first_name']) : 'Chat with Passion Staff') . '">'
        . icon('chat') . ($label ? '<span>' . ($staff ? 'Chat with ' . e($o['customer_first_name']) : 'Chat with Passion Staff') . '</span>' : '')
        . '<span class="chat-count" data-chat-count' . ($unread ? '' : ' hidden') . '>' . $unread . '</span></button>';
}

/** Where a notification leads: the customer's order page for their own orders, the board for staff. */
function notification_link(array $n, array $me): string
{
    if (!$n['order_id']) {
        return '#';
    }
    $codes = user_role_codes((int) $me['user_id']);
    if (in_array('CUSTOMER', $codes, true) && (int) (row_by('orders', 'order_id', $n['order_id'])['customer_id'] ?? 0) === (int) $me['user_id']) {
        return url('pages/customer/orders.php?id=' . $n['order_id']);
    }
    return order_open_url((int) $n['order_id']);
}

/** Where staff-side links to an order go: the Orders board (staff), else Order history (supervisors), else nowhere. */
function order_open_url(int $orderId): string
{
    if (can_open('staff.orders')) {
        return page_url('staff.orders') . '?id=' . $orderId;
    }
    return can_open('staff.history') ? page_url('staff.history') . '?id=' . $orderId : '#';
}

/** Buttons to view and download an order's receipt (pages/receipt.php). */
function receipt_buttons(array $o, bool $staff = false, string $size = ''): string
{
    $q = 'pages/receipt.php?id=' . (int) $o['order_id'] . ($staff ? '&copy=staff' : '');
    return '<a class="btn ' . $size . '" href="' . e(url($q)) . '" target="_blank" rel="noopener">' . icon('receipt') . 'Receipt</a>'
        . '<a class="btn ' . $size . ' btn-icon-only" href="' . e(url($q . '&download=1')) . '" download title="Download the receipt as a PDF" aria-label="Download the receipt as a PDF">' . icon('download') . '</a>';
}

function type_label(string $type): string
{
    return ['DINE_IN' => 'Dine in', 'PICKUP' => 'Pick up', 'DELIVERY' => 'Delivery'][$type] ?? $type;
}

function type_icon(string $type): string
{
    return ['DINE_IN' => 'table', 'PICKUP' => 'bag', 'DELIVERY' => 'truck'][$type] ?? 'bag';
}

function channel_label(string $c): string
{
    return ['ONLINE' => 'Online', 'WALK_IN' => 'Walk-in', 'PHONE' => 'Phone call'][$c] ?? $c;
}

function method_label(?array $payment): string
{
    if (!$payment) {
        return 'No payment';
    }
    if ($payment['payment_method'] === 'CASH') {
        return 'Cash';
    }
    $ch = ['gcash' => 'GCash', 'paymaya' => 'Maya', 'card' => 'Card', 'qrph' => 'QR Ph'][$payment['payment_channel'] ?? ''] ?? null;
    return 'PayMongo' . ($ch ? ' · ' . $ch : '');
}

function pay_badge(string $status): string
{
    $map = ['PAID' => ['Paid', 'ok'], 'PENDING' => ['Waiting', 'warn'], 'UNPAID' => ['To collect', 'warn'], 'FAILED' => ['Failed', 'bad'],
        'REFUNDED' => ['Refunded', 'muted'], 'EXPIRED' => ['Expired', 'muted']];
    [$label, $tone] = $map[$status] ?? [$status, 'muted'];
    return '<span class="badge tone-' . $tone . '">' . e($label) . '</span>';
}

/** The availability chip customers and staff see on a product. */
function avail_chip(array $a, bool $forStaff = false): string
{
    if ($a['code'] === 'AVAILABLE') {
        if ($forStaff && $a['ready'] !== null) {
            return '<span class="avail avail-ok">' . (int) $a['ready'] . ' ready</span>';
        }
        return $a['note'] && str_starts_with((string) $a['note'], 'Only') ? '<span class="avail avail-low">' . e($a['note']) . '</span>' : '';
    }
    if ($a['code'] === 'TAKES_LONGER') {
        // customers see how much longer it takes, right on the card
        return '<span class="avail avail-slow" title="' . e($a['note']) . '">' . icon('clock') . ($forStaff ? (int) $a['frozen'] . ' frozen' : 'Baked to order · about ' . (int) ($a['minutes'] ?? 20) . ' min') . '</span>';
    }
    return '<span class="avail avail-out">' . e($forStaff ? $a['note'] : 'Unavailable') . '</span>';
}

/**
 * Product card. Modes:
 *   order   customer menu: photo, name, price, availability, quick Add
 *   public  home page menu: same look, links to ordering
 *   pos     staff POS: one big button
 *   manage  admin menu: the customer card plus editing tools
 */
function product_card(array $p, string $mode = 'order', array $opts = []): string
{
    $a = $p['availability'];
    $out = $a['code'] === 'UNAVAILABLE';
    $slow = $a['code'] === 'TAKES_LONGER';
    $img = url(product_image($p, !empty($opts['featured_photo'])));
    $isPhoto = !str_ends_with($img, '.svg');
    $isCover = !empty($opts['featured_photo']) && !empty($p['feature']['custom_image_path']);
    $classes = 'pcard' . ($out ? ' is-out' : '') . ($slow ? ' is-slow' : '') . (!empty($opts['feature']) ? ' pcard-feature' : '') . " pcard-{$mode}"
        . (!empty($p['is_archived']) ? ' is-archived' : '');
    $tag = $mode === 'pos' ? 'button type="button"' : 'article';
    $close = $mode === 'pos' ? 'button' : 'article';
    $h = '<' . $tag . ' class="' . $classes . '" id="p' . (int) $p['product_id'] . '" data-product="' . (int) $p['product_id'] . '" data-cat="' . (int) $p['category_id'] . '"' . (isset($opts['order']) ? ' data-order="' . (int) $opts['order'] . '"' : '') . ' data-name="' . e(mb_strtolower($p['product_name'] . ' ' . $p['category_name'])) . '"'
        . ($mode === 'manage' ? ' data-sku="' . e(mb_strtolower((string) $p['sku'])) . '" data-show="' . trim(((int) $p['is_available'] ? 'on' : 'off') . ($a['code'] === 'UNAVAILABLE' ? ' unavailable' : '') . (!empty($p['featured']) ? ' featured' : '')) . '"' : '')
        . ($mode === 'pos' && $out ? ' disabled' : '') . '>';
    $h .= '<div class="pcard-photo' . ($isCover ? ' is-cover' : ($isPhoto ? ' is-photo' : ' is-drawing')) . '"><img src="' . e($img) . '" alt="" loading="lazy">';
    if (!empty($opts['tagline'])) {
        $h .= '<span class="pcard-ribbon">' . e($opts['tagline']) . '</span>';
    }
    if ($mode === 'manage' && !empty($p['featured'])) {
        $h .= '<span class="pcard-ribbon">' . icon('star') . 'Featured</span>';
    }
    if ($mode === 'order' && array_key_exists('fav', $opts)) {
        $on = !empty($opts['fav']);
        $h .= '<button type="button" class="pcard-fav" data-fav="' . (int) $p['product_id'] . '" aria-pressed="' . ($on ? 'true' : 'false') . '"'
            . ' aria-label="' . e($p['product_name'] . ': favorite') . '" title="' . ($on ? 'In your Favorites' : 'Add to Favorites') . '">' . icon('star') . '</button>';
    }
    if ($out && $mode !== 'manage') {
        $h .= '<span class="pcard-out-label">' . e($a['note'] === 'Off the menu today' ? 'Off today' : 'Sold out') . '</span>';
    }
    $h .= '</div>';
    $h .= '<div class="pcard-body">';
    $h .= '<h3 class="pcard-name">' . e($p['product_name']) . ($out ? ' <span class="pcard-unavail">(Unavailable)</span>' : '') . '</h3>';
    if ($mode !== 'pos' && !empty($p['description']) && empty($opts['no_desc'])) {
        $h .= '<p class="pcard-desc">' . e($p['description']) . '</p>';
    }
    $h .= '<div class="pcard-foot"><div class="pcard-price"><strong>' . money_short($p['base_price']) . '</strong>' . ($p['sizes'] ? '<span class="faint"> and up</span>' : '');
    $chip = avail_chip($a, $mode === 'pos' || $mode === 'manage');   // customers: "Baked to order · about 25 min"
    $h .= $chip ? '<div class="pcard-avail">' . $chip . '</div>' : '';
    $h .= '</div>';
    if ($mode === 'order') {
        $pid = (int) $p['product_id'];
        $h .= '<div class="pcard-step">'
            . '<button type="button" class="pcard-less" data-less="' . $pid . '" disabled aria-label="One less ' . e($p['product_name']) . '">' . icon('minus') . '</button>'
            . '<span class="pcard-qty" data-qty-of="' . $pid . '" hidden>0</span>'
            . '<button type="button" class="pcard-add" data-add="' . $pid . '"' . ($out ? ' disabled' : '') . ' aria-label="Add ' . e($p['product_name']) . '">' . icon('plus') . '</button>'
            . '</div>';
    } elseif ($mode === 'public') {
        $h .= '<a class="pcard-add" href="' . e($opts['order_url'] ?? '#') . '" aria-label="Order ' . e($p['product_name']) . '"' . ($out ? ' aria-disabled="true" tabindex="-1"' : '') . '>' . icon('plus') . '</a>';
    }
    $h .= '</div>';
    if ($mode === 'manage' && !empty($opts['tools'])) {
        $h .= $opts['tools'];
    }
    $h .= '</div></' . $close . '>';
    return $h;
}

/** The order progress tracker. $size = 'full' with times and labels, or 'mini' for cards. */
/**
 * An order's progress as icon tiles (the same look everywhere: order page, My orders cards, the staff pop-up,
 * and the order-placed screen in scripts/wizard.js): done steps light green, the current one solid green and
 * marked "Now", the rest grey, Rated dashed (optional). 'mini' shows only the current step's name.
 */
function journey_html(array $steps, string $size = 'full'): string
{
    $h = '<ol class="journey journey-' . $size . '">';
    foreach ($steps as $s) {
        $sub = '';
        if ($size === 'full') {
            if ($s['state'] === 'current') {
                $sub = 'Now' . ($s['time'] ? ' · ' . fmt_time($s['time']) : '');
            } elseif ($s['time']) {
                $sub = fmt_time($s['time']);
            } elseif ($s['state'] === 'optional') {
                $sub = 'Optional';
            }
            if (!empty($s['who']) && in_array($s['state'], ['done', 'current'], true)) {
                $sub .= ' · with ' . first_word($s['who']);
            }
        }
        $h .= '<li class="jstep is-' . $s['state'] . '"><span class="jdot">' . icon($s['icon'] ?? 'check') . '</span>'
            . '<span class="jlabel">' . e($s['label']) . ($sub !== '' ? '<small>' . e($sub) . '</small>' : '') . '</span></li>';
    }
    return $h . '</ol>';
}

function stars_html(int $n, int $of = 5): string
{
    $h = '<span class="stars" aria-label="' . $n . ' out of ' . $of . ' stars">';
    for ($i = 1; $i <= $of; $i++) {
        $h .= '<span class="' . ($i <= $n ? 'on' : 'off') . '">★</span>';
    }
    return $h . '</span>';
}

/**
 * Archive and Delete buttons for a row (handled by App.removeRow in scripts/app.js).
 * $opts: compact (icon-only buttons), note (extra line in the confirm box), archive (false = Delete only).
 */
function remove_buttons(string $table, int $id, string $name, array $opts = []): string
{
    $compact = !empty($opts['compact']);
    $note = !empty($opts['note']) ? ' data-note="' . e($opts['note']) . '"' : '';
    $cls = $compact ? 'icon-btn' : 'btn btn-sm btn-ghost';
    $h = '';
    if (($opts['archive'] ?? true) !== false) {
        $h .= '<button type="button" class="' . $cls . ' is-archive" data-archive-row="' . e($table . ':' . $id) . '" data-name="' . e($name) . '"' . $note
            . ' title="Archive: hide it; restore it any time from Archive"' . ($compact ? ' aria-label="Archive ' . e($name) . '"' : '') . '>'
            . icon('archive') . ($compact ? '' : 'Archive') . '</button>';
    }
    $h .= '<button type="button" class="' . $cls . ' is-delete" data-delete-row="' . e($table . ':' . $id) . '" data-name="' . e($name) . '"' . $note
        . ' title="Delete for good"' . ($compact ? ' aria-label="Delete ' . e($name) . '"' : '') . '>'
        . icon('trash') . ($compact ? '' : 'Delete') . '</button>';
    return $h;
}

/**
 * Layout buttons (Board / List / Table / Cards…), like Notion views: same data, another arrangement.
 * The choice is kept per page in a cookie (passion_layout_<page>), so the page is drawn in it straight away;
 * scripts/app.js switches data-layout on the [data-layout-target] element and tells the page.
 */
function layout_switcher(string $page, array $layouts, string $current): string
{
    $h = '<div class="segmented layout-switch" role="radiogroup" aria-label="Layout" data-layout-switch="' . e($page) . '">';
    foreach ($layouts as $k => [$label, $ic]) {
        $h .= '<label title="' . e($label) . ' layout"><input type="radio" name="layout-' . e($page) . '" value="' . e($k) . '"' . ($k === $current ? ' checked' : '') . '><span>' . icon($ic) . '<span class="lay-label">' . e($label) . '</span></span></label>';
    }
    return $h . '</div>';
}

/** The layout this person chose for $page (cookie), or $default. */
function chosen_layout(string $page, array $layouts, string $default): string
{
    $v = (string) ($_COOKIE['passion_layout_' . $page] ?? '');
    return isset($layouts[$v]) ? $v : $default;
}

function role_chips(array $codes): string
{
    $h = '';
    foreach ($codes as $c) {
        $h .= '<span class="role-chip role-' . strtolower($c) . '">' . e(ROLE_LABELS[$c] ?? $c) . '</span>';
    }
    return $h;
}

function station_chip(array $s, bool $short = false): string
{
    return '<span class="station" style="--st:' . e($s['color_hex']) . '">' . e($short ? $s['short_name'] : $s['station_name']) . '</span>';
}

function grade_tone(int $g): string
{
    return $g >= 90 ? 'ok' : ($g >= 80 ? 'info' : ($g >= 70 ? 'warn' : 'bad'));
}

function empty_state(string $title, string $text, string $action = '', string $iconName = 'sparkle'): string
{
    return '<div class="empty"><div class="empty-icon">' . icon($iconName) . '</div><h3>' . e($title) . '</h3><p>' . e($text) . '</p>' . $action . '</div>';
}

/** Where a delivery goes, in one short line. */
function delivery_line(?array $d): string
{
    if (!$d) {
        return '';
    }
    if ($d['delivery_area'] === 'LRN' && !empty($d['room'])) {
        return $d['room']['building']['building_name'] . ' · ' . $d['room']['room_name'] . ' · ' . $d['department'];
    }
    return $d['address_text'];
}

function maps_link(?array $d): ?string
{
    if (!$d || $d['delivery_area'] !== 'MAP' || !$d['latitude']) {
        return null;
    }
    return 'https://www.google.com/maps/search/?api=1&query=' . $d['latitude'] . ',' . $d['longitude'];
}

/** Small wireframe pictures of each home page design, used in the template pickers. */
function template_thumb(string $type, string $code): string
{
    $r = fn ($x, $y, $w, $h, $c = 'b', $rx = 2) => "<rect x='$x' y='$y' width='$w' height='$h' rx='$rx' class='t-$c'/>";
    $l = fn ($x, $y, $w, $c = 'l') => "<rect x='$x' y='$y' width='$w' height='3' rx='1.5' class='t-$c'/>";
    $g = '';
    switch ("$type:$code") {
        case 'CAROUSEL:full-bleed': $g = $r(0, 0, 120, 72, 'm', 0) . $l(10, 30, 46, 'w') . $l(10, 38, 34, 'w') . $r(10, 48, 22, 7, 'a') . $r(35, 48, 18, 7, 'w'); break;
        case 'CAROUSEL:split': $g = $l(8, 24, 40) . $l(8, 32, 30) . $r(8, 42, 22, 7, 'a') . $r(62, 6, 52, 60, 'm'); break;
        case 'CAROUSEL:framed': $g = $r(8, 8, 104, 56, 'm', 6) . $l(18, 30, 40, 'w') . $r(18, 40, 20, 7, 'a'); break;
        case 'FEATURED:duo': $g = $r(6, 10, 51, 52) . $r(63, 10, 51, 52); break;
        case 'FEATURED:trio': $g = $r(6, 14, 33, 44) . $r(44, 14, 33, 44) . $r(82, 14, 33, 44); break;
        case 'FEATURED:grid-4': for ($i = 0; $i < 4; $i++) { $g .= $r(6 + $i * 28, 18, 24, 38); } break;
        case 'FEATURED:spotlight': $g = $r(6, 8, 56, 56) . $r(68, 8, 46, 16) . $r(68, 28, 46, 16) . $r(68, 48, 46, 16); break;
        case 'FEATURED:showcase-6': for ($i = 0; $i < 6; $i++) { $g .= $r(6 + ($i % 3) * 37, 8 + intdiv($i, 3) * 30, 33, 26); } break;
        case 'MENU:tabs': $g = $r(6, 6, 20, 6, 'a') . $r(29, 6, 20, 6) . $r(52, 6, 20, 6); for ($i = 0; $i < 4; $i++) { $g .= $r(6 + $i * 28, 20, 24, 44); } break;
        case 'MENU:board': for ($c = 0; $c < 2; $c++) { $g .= $l(8 + $c * 56, 8, 24, 'd'); for ($i = 0; $i < 6; $i++) { $g .= $l(8 + $c * 56, 18 + $i * 8, 40) . $l(50 + $c * 56, 18 + $i * 8, 6, 'd'); } } break;
        case 'MENU:cards': for ($i = 0; $i < 8; $i++) { $g .= $r(6 + ($i % 4) * 28, 8 + intdiv($i, 4) * 32, 24, 28); } break;
        case 'ABOUT:split-image': $g = $r(6, 8, 52, 56, 'm') . $l(66, 22, 40, 'd') . $l(66, 32, 46) . $l(66, 39, 42) . $l(66, 46, 36); break;
        case 'ABOUT:centered': $g = $l(34, 10, 52, 'd') . $l(22, 20, 76) . $l(28, 27, 64) . $r(30, 38, 60, 28, 'm'); break;
        case 'ABOUT:stats-band': $g = $l(8, 10, 50, 'd') . $l(8, 20, 100) . $l(8, 27, 86) . $r(8, 42, 30, 22, 'a') . $r(45, 42, 30, 22, 'a') . $r(82, 42, 30, 22, 'a'); break;
        case 'EVENTS:cards': $g = $r(6, 10, 33, 52) . $r(44, 10, 33, 52) . $r(82, 10, 33, 52); break;
        case 'EVENTS:timeline': for ($i = 0; $i < 3; $i++) { $g .= $r(8, 8 + $i * 21, 16, 16, 'a') . $l(30, 12 + $i * 21, 60, 'd') . $l(30, 18 + $i * 21, 44); } break;
        case 'EVENTS:banner': $g = $r(6, 6, 108, 36, 'm') . $l(14, 20, 40, 'w') . $l(8, 50, 60) . $l(8, 58, 48); break;
        case 'VISIT:hours-map': $g = $l(8, 12, 40, 'd') . $l(8, 22, 46) . $l(8, 29, 40) . $l(8, 36, 44) . $r(62, 8, 52, 56, 'm'); break;
        case 'VISIT:compact': $g = $r(6, 26, 108, 20) . $l(12, 34, 26, 'd') . $l(46, 34, 30) . $l(84, 34, 24); break;
        case 'REVIEWS:quotes': $g = $r(6, 14, 33, 44) . $r(44, 14, 33, 44) . $r(82, 14, 33, 44); break;
        case 'REVIEWS:wall': for ($i = 0; $i < 6; $i++) { $g .= $r(6 + ($i % 3) * 37, 8 + intdiv($i, 3) * 30, 33, 26); } break;
        case 'REVIEWS:single': $g = $l(20, 22, 80, 'd') . $l(26, 32, 68, 'd') . $l(44, 46, 32); break;
        case 'GALLERY:mosaic': $g = $r(6, 6, 52, 60, 'm') . $r(62, 6, 24, 28, 'm') . $r(90, 6, 24, 28, 'm') . $r(62, 38, 52, 28, 'm'); break;
        case 'GALLERY:grid': for ($i = 0; $i < 8; $i++) { $g .= $r(6 + ($i % 4) * 28, 8 + intdiv($i, 4) * 30, 24, 26, 'm'); } break;
        case 'GALLERY:strip': for ($i = 0; $i < 5; $i++) { $g .= $r(-8 + $i * 30, 16, 26, 40, 'm'); } break;
        case 'STEPS:cards': $g = $l(38, 6, 44); for ($i = 0; $i < 4; $i++) { $x = 6 + $i * 28; $g .= $r($x, 16, 24, 40) . $r($x + 4, 20, 7, 7, 'a', 3.5) . $l($x + 4, 32, 15) . $l($x + 4, 38, 12) . $l($x + 4, 43, 14); } $g .= $r(46, 61, 28, 6, 'a'); break;
        case 'STEPS:path': $g = $l(38, 6, 44) . $r(16, 27, 88, 1.5, 'l', 0); for ($i = 0; $i < 4; $i++) { $x = 10 + $i * 28; $g .= $r($x, 20, 14, 14, 'a', 7) . $l($x - 2, 40, 18) . $l($x, 46, 14); } $g .= $r(46, 58, 28, 7, 'a'); break;
        case 'CALENDAR:month': $g = $l(38, 5, 44); for ($i = 0; $i < 28; $i++) { $g .= $r(18 + ($i % 7) * 12.5, 14 + intdiv($i, 7) * 13, 10.5, 11, in_array($i, [5, 6, 12, 13, 19, 20, 26, 27], true) ? 'm' : ($i === 17 ? 'a' : 'l'), 2); } break;
        case 'CALENDAR:list': $g = $l(38, 6, 44); for ($i = 0; $i < 4; $i++) { $y = 16 + $i * 13; $g .= $r(16, $y, 12, 10, $i === 1 ? 'a' : 'm', 2) . $l(32, $y + 2, 40) . $l(32, $y + 7, 26); } break;
        case 'STEPS:list': $g = $l(6, 14, 34) . $l(6, 22, 26) . $r(6, 32, 22, 7, 'a'); for ($i = 0; $i < 4; $i++) { $y = 8 + $i * 15; $g .= $r(52, $y, 62, 12) . $r(55, $y + 2.5, 7, 7, 'a', 3.5) . $l(66, $y + 4.5, 40); } break;
        default: $g = $r(6, 6, 108, 60);
    }
    return "<svg class='tthumb' viewBox='0 0 120 72' aria-hidden='true'>$g</svg>";
}

/**
 * The La Rose Noire compound from above (aerial photo). Each building is a clickable outline from lrn_buildings
 * (points in % of the photo); its rooms appear as pins when it is chosen (see scripts/lrn-map.js).
 * Options: highlight (building code), static (no interaction), pin (['building' => code, 'label' => text, 'room' => room id]).
 */
function lrn_map_svg(array $buildings, array $opts = []): string
{
    $W = 1500;
    $H = 1000;
    $static = !empty($opts['static']);
    $svg = "<svg viewBox='0 0 $W $H' role='img' aria-label='Aerial map of the La Rose Noire compound' data-lrn-svg>";
    $svg .= "<image href='" . e(asset('assets/images/lrn-aerial.jpg')) . "' x='0' y='0' width='$W' height='$H' preserveAspectRatio='none'/>";
    $svg .= "<path class='lrn-dim' data-lrn-dim d='' fill-rule='evenodd'/>";
    foreach ($buildings as $b) {
        $pts = implode(' ', array_map(fn ($p) => round($p[0] / 100 * $W, 1) . ',' . round($p[1] / 100 * $H, 1), $b['points']));
        $x = round($b['x'] / 100 * $W, 1);
        $y = round($b['y'] / 100 * $H, 1);
        $hl = !empty($opts['highlight']) && $opts['highlight'] === $b['code'];
        $attrs = $static ? '' : " tabindex='0' role='button' aria-label='" . e($b['name']) . ", choose a room inside'";
        $label = e($b['name']);
        $lw = 34 + mb_strlen($b['name']) * 21;
        if (!empty($opts['pin']) && ($opts['pin']['building'] ?? '') === $b['code'] && (float) ($opts['pin']['x'] ?? 50) < 40) {
            // the marker sits on the left: put the building's name tag at the right end instead
            $x = round(($b['x'] + $b['w']) / 100 * $W, 1) - $lw - 28;
        }
        $svg .= "<g class='bld" . ($hl ? ' is-picked' : '') . ($static ? ' is-static' : '') . "' data-building='{$b['id']}' data-points='" . e($pts) . "'$attrs>"
            . "<title>" . e($b['name'] . ($b['desc'] ? ' · ' . $b['desc'] : '')) . "</title>"
            . "<polygon class='body' points='$pts'/>"
            . "<g class='tag'><rect x='" . ($x + 14) . "' y='" . ($y + 14) . "' width='$lw' height='54' rx='27'/><text x='" . ($x + 14 + $lw / 2) . "' y='" . ($y + 52) . "' text-anchor='middle'>$label</text></g></g>";
    }
    if (!empty($opts['pin'])) {
        // a fixed marker, e.g. where the café is
        foreach ($buildings as $b) {
            if ($b['code'] !== $opts['pin']['building']) {
                continue;
            }
            $room = null;
            foreach ($b['rooms'] as $r) {
                if ((int) $r['id'] === (int) ($opts['pin']['room'] ?? 0)) {
                    $room = $r;
                }
            }
            // where inside the building's box (in %): a room's pin, or the x/y given (the café spot), or the middle
            $inX = $room ? $room['x'] : (float) ($opts['pin']['x'] ?? 50);
            $inY = $room ? $room['y'] : (float) ($opts['pin']['y'] ?? 50);
            $px = round(($b['x'] + $inX / 100 * $b['w']) / 100 * $W, 1);
            $py = round(($b['y'] + $inY / 100 * $b['h']) / 100 * $H, 1);
            $t = e($opts['pin']['label'] ?? $b['name']);
            $tw = 40 + mb_strlen($opts['pin']['label'] ?? $b['name']) * 21;
            $svg .= "<g class='lrn-marker'><path d='M$px," . ($py + 2) . " c-12,-19 -32,-35 -32,-59 a32,32 0 1 1 64,0 c0,24 -20,40 -32,59z'/>"
                . "<circle cx='$px' cy='" . ($py - 57) . "' r='12'/>"
                . "<rect x='" . ($px - $tw / 2) . "' y='" . ($py - 152) . "' width='$tw' height='56' rx='28'/><text x='$px' y='" . ($py - 113) . "' text-anchor='middle'>$t</text></g>";
        }
    }
    $svg .= "<g data-lrn-pins></g></svg>";
    return "<div class='lrnmap" . ($static ? ' is-static' : '') . "'>$svg</div>";
}
