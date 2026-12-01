<?php
/**
 * Stand-in for PayMongo's hosted checkout so the whole flow works offline. With real keys the customer is sent to
 * the checkout_url PayMongo returns (https://checkout.paymongo.com/…), and PayMongo's webhook places the order.
 */
require dirname(__DIR__, 2) . '/includes/bootstrap.php';
$me = require_page('customer.orders');

$session = (string) ($_GET['session'] ?? '');
$payment = row_by('payments', 'paymongo_checkout_session_id', $session);
$order = $payment ? order_full((int) $payment['order_id']) : null;
if (!$order || (int) $order['customer_id'] !== (int) $me['user_id']) {
    flash('That payment link is not valid anymore.', 'error');
    redirect('pages/customer/orders.php');
}
if ($payment['payment_status'] !== 'PENDING') {
    redirect('pages/customer/orders.php?id=' . $order['order_id']);
}
$labels = ['gcash' => ['GCash', 'Pay from your GCash wallet'], 'paymaya' => ['Maya', 'Pay from your Maya wallet'],
    'card' => ['Credit or debit card', 'Visa or Mastercard'], 'qrph' => ['QR Ph', 'Scan with any bank or e-wallet app']];

$active = 'customer.orders';
$page_title = 'PayMongo checkout';
$page_subtitle = 'Paying La Rose Noire Passion for ' . e($order['order_number']);
require ROOT_PATH . '/components/app-start.php';
?>
<div class="paybox">
    <p class="notice notice-warn"><?= icon('info') ?><span>Test checkout. This page stands in for PayMongo's hosted checkout so ordering works on localhost. No money moves.</span></p>
    <form class="panel" id="pay-form" style="margin-top:14px">
        <div class="panel-body stack">
            <div class="spread"><span class="muted">Amount</span><strong class="stat-value"><?= money($payment['amount']) ?></strong></div>
            <fieldset style="border:0;padding:0;margin:0">
                <legend class="label" style="margin-bottom:8px">Pay with</legend>
                <div class="choices">
                    <?php $i = 0; foreach ($labels as $m => [$t, $sub]): ?>
                    <label class="choice"><input type="radio" name="method" value="<?= e($m) ?>"<?= $i++ === 0 ? ' checked' : '' ?>><span class="choice-body"><span class="choice-title"><?= e($t) ?></span><span class="choice-sub"><?= e($sub) ?></span></span></label>
                    <?php endforeach; ?>
                </div>
            </fieldset>
            <p class="form-error" data-error></p>
            <button class="btn btn-primary btn-lg btn-block" type="submit">Pay <?= money($payment['amount']) ?></button>
            <div class="spread">
                <button class="link-btn small" type="button" data-fail>Simulate a declined payment</button>
                <a class="small" href="<?= e(url('pages/customer/orders.php?id=' . $order['order_id'])) ?>">Back to the order</a>
            </div>
        </div>
    </form>
</div>
<script>
document.addEventListener("DOMContentLoaded", () => {
  const form = document.getElementById("pay-form");
  const go = (result, btn) => App.busy(btn, async () => {
    try {
      const r = await App.api("api/payments.php", { session: <?= json_encode($session) ?>, result, method: form.querySelector("input[name=method]:checked").value });
      App.goWith(r.redirect, r.paid ? "PayMongo confirmed your payment. Your order is placed." : "The payment was declined. Try again, or cancel the order.");
    } catch (e) { form.querySelector("[data-error]").textContent = e.message; }
  });
  form.addEventListener("submit", (e) => { e.preventDefault(); go("paid", form.querySelector("[type=submit]")); });
  form.querySelector("[data-fail]").addEventListener("click", (e) => go("failed", e.target));
});
</script>
<?php require ROOT_PATH . '/components/app-end.php'; ?>
