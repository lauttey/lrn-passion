<?php
/**
 * An order's receipt as a PDF. Opens in the browser (where it can be printed or saved);
 * &download=1 saves it straight away. Staff and admins get the staff copy with &copy=staff.
 * Customers can only open receipts of their own orders.
 */
require dirname(__DIR__) . '/includes/bootstrap.php';
require ROOT_PATH . '/includes/receipt.php';
$me = require_login();
$order = order_full((int) ($_GET['id'] ?? 0));
if (!$order || !can_see_receipt($order, $me)) {
    http_response_code(404);
    $page_title = 'Receipt not found';
    $page_css = ['styles/public.css'];
    $body_class = 'pub';
    require ROOT_PATH . '/components/head.php';
    echo '<main class="auth-wrap" id="main"><div class="auth-card"><h1>Receipt not found</h1>'
        . '<p class="muted">There is no order with that number on your account.</p>'
        . '<p><a class="btn btn-primary" href="' . e(landing_url($me)) . '">Back to my pages</a></p></div></main></body></html>';
    exit;
}
$staffCopy = ($_GET['copy'] ?? '') === 'staff' && (has_role('STAFF', $me) || has_role('ADMIN', $me));
$pdf = receipt_pdf($order, $me, $staffCopy);
header('Content-Type: application/pdf');
header('Content-Length: ' . strlen($pdf));
header('Content-Disposition: ' . (!empty($_GET['download']) ? 'attachment' : 'inline') . '; filename="' . receipt_filename($order) . '"');
header('Cache-Control: private, no-store');
echo $pdf;
