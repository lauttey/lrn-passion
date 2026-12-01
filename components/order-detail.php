<?php
/**
 * Order contents, delivery and payment, shared by the customer's order page and the staff order pop-up.
 * Expects $order (from order_full()) and $detail_for = 'customer' | 'staff'.
 */
$o = $order;
$d = $o['delivery'];
$pay = $o['payment'];
?>
<div class="panel">
    <div class="panel-head"><h2>Items</h2><span class="muted small"><?= e(type_label($o['order_type'])) ?> · <?= e(channel_label($o['order_channel'])) ?></span></div>
    <div class="panel-body">
        <table class="items-list">
            <?php foreach ($o['items'] as $it): ?>
            <tr>
                <td style="width:44px"><strong><?= (int) $it['quantity'] ?>×</strong></td>
                <td>
                    <strong><?= e($it['product_name']) ?></strong><?= $it['size_name'] ? ' <span class="muted">' . e($it['size_name']) . '</span>' : '' ?>
                    <?php if ($it['addons'] || $it['special_instructions']): ?>
                    <div class="opts"><?= e(implode(' · ', array_merge(array_map(fn ($a) => $a['addon_name'], $it['addons']), $it['special_instructions'] ? ['“' . $it['special_instructions'] . '”'] : []))) ?></div>
                    <?php endif; ?>
                    <?php if ((int) $it['from_frozen_qty'] > 0): ?>
                    <div class="frozen-note"><?= icon('snow') ?><?= $detail_for === 'staff' ? 'Bake ' . (int) $it['from_frozen_qty'] . ' from frozen' : 'Baked to order' ?></div>
                    <?php endif; ?>
                </td>
                <td class="num"><?= money($it['line_total']) ?></td>
            </tr>
            <?php endforeach; ?>
        </table>
        <div class="totals">
            <div class="sum-line"><span class="muted">Subtotal</span><span><?= money($o['subtotal']) ?></span></div>
            <?php if ($o['order_type'] === 'DELIVERY'): ?><div class="sum-line"><span class="muted">Delivery</span><span><?= (float) $o['delivery_fee'] ? money($o['delivery_fee']) : 'Free' ?></span></div><?php endif; ?>
            <div class="sum-line sum-total"><span>Total</span><span><?= money($o['total_amount']) ?></span></div>
        </div>
        <?php if ($o['customer_notes']): ?><p class="notice" style="margin-top:12px"><?= icon('chat') ?><span><?= e($o['customer_notes']) ?></span></p><?php endif; ?>
    </div>
</div>

<div class="grid-2">
    <div class="panel">
        <div class="panel-head"><h2><?= $d ? 'Delivery' : type_label($o['order_type']) ?></h2></div>
        <div class="panel-body">
            <?php if ($d && $d['delivery_area'] === 'LRN' && !empty($d['room'])): ?>
                <div class="where-card"><?= icon('building') ?><div>
                    <strong><?= e($d['room']['building']['building_name']) ?></strong>
                    <p><?= e($d['room']['room_name']) ?> · <?= e($d['room']['floor_label']) ?> · <?= e($d['room']['room_code']) ?></p>
                    <p class="muted">Department: <strong><?= e($d['department']) ?></strong></p>
                    <?php if ($d['landmark']): ?><p class="muted small"><?= e($d['landmark']) ?></p><?php endif; ?>
                </div></div>
            <?php elseif ($d): ?>
                <div class="where-card"><?= icon('pin') ?><div>
                    <strong><?= e($d['city'] ?: 'Pampanga') ?></strong>
                    <p><?= e($d['address_text']) ?></p>
                    <?php if ($d['landmark']): ?><p class="muted small"><?= e($d['landmark']) ?></p><?php endif; ?>
                    <?php if ($link = maps_link($d)): ?><p><a href="<?= e($link) ?>" target="_blank" rel="noopener">Open the pin in Google Maps</a></p><?php endif; ?>
                </div></div>
            <?php else: ?>
                <div class="where-card"><?= icon(type_icon($o['order_type'])) ?><div><strong><?= $o['order_type'] === 'PICKUP' ? 'Pick up at the counter' : 'Dine in at Passion' ?></strong><p class="muted"><?= e(setting('cafe_address')) ?></p></div></div>
            <?php endif; ?>
            <dl class="kv" style="margin-top:14px">
                <dt>Name</dt><dd><?= e($o['customer_first_name'] . ' ' . $o['customer_last_name']) ?></dd>
                <dt>Mobile</dt><dd><a href="tel:<?= e(preg_replace('/\s+/', '', $o['contact_number'])) ?>"><?= e($o['contact_number']) ?></a></dd>
                <?php if ($d && $d['runner_id']): ?><dt>Runner</dt><dd><?= e(user_name((int) $d['runner_id'])) ?></dd><?php endif; ?>
            </dl>
        </div>
    </div>
    <div class="panel">
        <div class="panel-head"><h2>Payment</h2><?= pay_badge($o['payment_status']) ?></div>
        <div class="panel-body">
            <dl class="kv">
                <dt>Method</dt><dd><?= e(method_label($pay)) ?></dd>
                <dt>Amount</dt><dd><?= money($o['total_amount']) ?></dd>
                <?php if ($pay && $pay['amount_tendered'] !== null): ?><dt>Cash</dt><dd><?= money($pay['amount_tendered']) ?> · change <?= money($pay['change_given']) ?></dd><?php endif; ?>
                <?php if ($pay && $pay['paid_at']): ?><dt>Paid</dt><dd><?= e(fmt_datetime($pay['paid_at'])) ?></dd><?php endif; ?>
                <?php if ($pay && $pay['paymongo_payment_id'] && $detail_for === 'staff'): ?><dt>PayMongo</dt><dd class="small"><?= e($pay['paymongo_payment_id']) ?></dd><?php endif; ?>
                <?php if ($o['payment_status'] !== 'PAID' && $o['payment_status'] !== 'REFUNDED' && $pay && $pay['payment_method'] === 'CASH'): ?>
                    <dt>Note</dt><dd><?= $o['order_type'] === 'DELIVERY' ? 'Pay the runner on delivery.' : 'Pay at the counter.' ?></dd>
                <?php endif; ?>
            </dl>
        </div>
    </div>
</div>
