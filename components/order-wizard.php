<?php
/**
 * The cart pop-up and ordering wizard, shared by the customer Order page and the staff POS.
 * Steps (customer): Cart → Your details → Payment → Order placed.
 * Steps (POS):      Customer → Payment → Done (the ticket on the POS page is the cart).
 * Expects $wizard_mode = 'online' | 'pos'. Data for the script comes from wizard_page_data().
 */
$pos = ($wizard_mode ?? 'online') === 'pos';
$lrnOn = (int) setting('delivery_lrn_enabled', 1);
$mapOn = (int) setting('delivery_outside_enabled', 1);
?>
<dialog class="wizard" id="wizard" aria-labelledby="wiz-title">
    <div class="wiz-head">
        <div class="wiz-title">
            <h2 id="wiz-title"><?= $pos ? 'New POS order' : 'Your order' ?></h2>
            <p data-wiz-sub><?= $pos ? 'Walk-in or phone call' : 'Review, then check out' ?></p>
        </div>
        <ol class="wiz-steps" data-wiz-steps></ol>
        <button type="button" class="icon-btn" data-wiz-close aria-label="Close"><?= icon('x') ?></button>
    </div>
    <div class="wiz-body">
        <?php if (!$pos): ?>
        <section class="wiz-pane" data-pane="cart" hidden>
            <p class="notice cart-closed" data-cart-closed hidden></p>
            <div class="cart-lines" data-cart-lines></div>
            <div class="cart-fees" data-cart-fees hidden></div>
            <div class="field cart-note" data-cart-note-wrap>
                <label for="w-notes">Note for the café <span class="faint">(optional)</span></label>
                <textarea class="textarea" id="w-notes" rows="2" maxlength="500" placeholder="Allergies, cutlery, when you'll arrive…" data-w="customer_notes"></textarea>
            </div>
        </section>
        <?php endif; ?>

        <section class="wiz-pane" data-pane="details" hidden>
            <div class="wiz-grid">
                <div>
                    <?php if ($pos): ?>
                    <div class="wiz-section">
                        <h3><span class="n">1</span>How the order came in</h3>
                        <div class="choices type-choices" style="grid-template-columns:repeat(2,minmax(0,1fr))">
                            <label class="choice"><input type="radio" name="w-channel" value="WALK_IN" checked><span class="choice-body"><?= icon('bag') ?><span class="choice-title">Walk-in</span><span class="choice-sub">At the counter now</span></span></label>
                            <label class="choice"><input type="radio" name="w-channel" value="PHONE"><span class="choice-body"><?= icon('phone') ?><span class="choice-title">Phone call</span><span class="choice-sub">Called in an order</span></span></label>
                        </div>
                    </div>
                    <?php endif; ?>
                    <div class="wiz-section">
                        <h3><span class="n"><?= $pos ? 2 : 1 ?></span><?= $pos ? 'Customer' : 'Who it\'s for' ?></h3>
                        <div class="form-grid">
                            <div class="field"><label for="w-first">First name</label><input class="input" id="w-first" data-w="first_name" data-check="name" data-label="first name" data-required autocomplete="given-name" maxlength="50"></div>
                            <div class="field"><label for="w-last">Last name</label><input class="input" id="w-last" data-w="last_name" data-check="name" data-label="last name" data-required autocomplete="family-name" maxlength="50"></div>
                            <div class="field span-2"><label for="w-phone">Mobile number</label><input class="input" id="w-phone" type="tel" data-w="contact_number" data-check="mobile" data-required inputmode="tel" maxlength="20" autocomplete="tel" placeholder="0917 555 0100" maxlength="20"><span class="help"><?= $pos ? 'So the café can call when it\'s ready.' : 'The runner or counter calls this number if needed.' ?></span></div>
                        </div>
                    </div>
                    <div class="wiz-section">
                        <h3><span class="n"><?= $pos ? 3 : 2 ?></span>How <?= $pos ? 'they get' : 'you\'ll get' ?> it</h3>
                        <div class="choices type-choices" role="radiogroup" aria-label="Order type">
                            <label class="choice"><input type="radio" name="w-type" value="DINE_IN"><span class="choice-body"><?= icon('table') ?><span class="choice-title">Dine in</span><span class="choice-sub">Eat at Passion</span></span></label>
                            <label class="choice"><input type="radio" name="w-type" value="PICKUP"><span class="choice-body"><?= icon('bag') ?><span class="choice-title">Pick up</span><span class="choice-sub">Collect at the counter</span></span></label>
                            <label class="choice"><input type="radio" name="w-type" value="DELIVERY"<?= !$lrnOn && !$mapOn ? ' disabled' : '' ?>><span class="choice-body"><?= icon('truck') ?><span class="choice-title">Delivery</span><span class="choice-sub"><?= !$lrnOn && !$mapOn ? 'Paused today' : 'La Rose Noire or Pampanga' ?></span></span></label>
                        </div>
                    </div>
                    <div class="wiz-section" data-delivery hidden>
                        <h3><span class="n"><?= $pos ? 4 : 3 ?></span>Where to deliver</h3>
                        <div class="area-tabs" role="tablist">
                            <button type="button" class="area-tab" data-area="MAP" aria-pressed="true"<?= $mapOn ? '' : ' disabled' ?>><?= icon('map') ?><span>Pin on the map<small>Anywhere in Pampanga · <?= money_short(setting('delivery_fee_outside', 49)) ?></small></span></button>
                            <button type="button" class="area-tab" data-area="LRN" aria-pressed="false"<?= $lrnOn ? '' : ' disabled' ?>><?= icon('building') ?><span>Inside La Rose Noire<small>To your building and room · <?= (float) setting('delivery_fee_lrn', 0) > 0 ? money_short(setting('delivery_fee_lrn')) : 'free' ?></small></span></button>
                        </div>
                        <div data-area-pane="MAP">
                            <div data-gmap-wrap>
                                <div class="field" style="margin-bottom:10px"><label for="w-search">Search a place or drop the pin</label><input class="input" id="w-search" placeholder="Street, barangay or landmark in Pampanga"></div>
                                <div class="gmap" data-gmap></div>
                                <p class="map-status" data-map-status></p>
                            </div>
                            <div class="map-fallback" data-map-fallback hidden>
                                <div class="notice"><?= icon('info') ?><span>The live Google map isn't on yet. Choose the town and type the address.</span></div>
                                <div class="form-grid">
                                    <div class="field span-2"><label for="w-city">City or town in Pampanga</label>
                                        <select class="select" id="w-city" data-w-city><option value="">Choose…</option><?php foreach (array_keys(pampanga_places()) as $c): ?><option><?= e($c) ?></option><?php endforeach; ?></select></div>
                                </div>
                            </div>
                            <div class="form-grid" style="margin-top:12px">
                                <div class="field span-2"><label for="w-address">House number, street and barangay</label><input class="input" id="w-address" data-w-address data-check="address" data-required maxlength="255" placeholder="123 Rizal St., Brgy. Dolores"></div>
                                <div class="field span-2"><label for="w-landmark">Landmark or directions <span class="faint">(optional)</span></label><input class="input" id="w-landmark" data-w-landmark maxlength="255" placeholder="Beside the green gate"></div>
                            </div>
                        </div>
                        <div data-area-pane="LRN" hidden>
                            <?= lrn_map_svg(lrn_map()) ?>
                            <div class="lrn-pickers">
                                <div class="field"><label for="w-bld">Building</label><select class="select" id="w-bld" data-lrn-building><option value="">Choose a building…</option><?php foreach (lrn_map() as $b): ?><option value="<?= (int) $b['id'] ?>"><?= e($b['name']) ?></option><?php endforeach; ?></select></div>
                                <div class="field"><label for="w-room">Room</label><select class="select" id="w-room" data-lrn-room disabled><option value="">Choose the building first</option></select></div>
                                <div class="field span-2" style="grid-column:1/-1"><label for="w-dept">Department</label><input class="input" id="w-dept" data-w-dept maxlength="100" placeholder="e.g. Finance, IT Helpdesk, QA"><span class="help">Several departments can share a room, so the runner asks for yours.</span></div>
                                <div class="field" style="grid-column:1/-1"><label for="w-lrn-note">Directions <span class="faint">(optional)</span></label><input class="input" id="w-lrn-note" data-w-lrn-landmark maxlength="255" placeholder="Second door on the left"></div>
                            </div>
                            <p class="lrn-picked" data-lrn-picked hidden></p>
                        </div>
                    </div>
                    <?php if ($pos): ?>
                    <div class="field"><label for="w-notes">Notes <span class="faint">(optional)</span></label><textarea class="textarea" id="w-notes" rows="2" maxlength="500" data-w="customer_notes"></textarea></div>
                    <?php endif; ?>
                </div>
                <aside class="wiz-summary" data-summary></aside>
            </div>
        </section>

        <section class="wiz-pane" data-pane="pay" hidden>
            <div class="wiz-grid">
                <div>
                    <div class="wiz-section">
                        <h3>How <?= $pos ? 'they pay' : 'you\'ll pay' ?></h3>
                        <div class="choices pay-choices">
                            <?php if ($pos): ?>
                            <label class="choice"><input type="radio" name="w-pay" value="CASH" checked><span class="choice-body"><?= icon('cash') ?><span class="choice-title">Cash now</span><span class="choice-sub">Enter the cash received</span></span></label>
                            <label class="choice"><input type="radio" name="w-pay" value="PAY_LATER"><span class="choice-body"><?= icon('clock') ?><span class="choice-title">Pay later</span><span class="choice-sub">Cash on pickup or delivery</span></span></label>
                            <label class="choice"><input type="radio" name="w-pay" value="PAYMONGO"<?= (int) setting('online_payment_enabled', 1) ? '' : ' disabled' ?>><span class="choice-body"><?= icon('qr') ?><span class="choice-title">QR Ph · GCash · Maya</span><span class="choice-sub">Scanned with PayMongo</span></span></label>
                            <?php else: ?>
                            <label class="choice"><input type="radio" name="w-pay" value="CASH"><span class="choice-body"><?= icon('cash') ?><span class="choice-title">Cash</span><span class="choice-sub" data-cash-sub>Pay when you get your order</span></span></label>
                            <label class="choice"><input type="radio" name="w-pay" value="PAYMONGO"<?= (int) setting('online_payment_enabled', 1) ? '' : ' disabled' ?>><span class="choice-body"><?= icon('card') ?><span class="choice-title">Pay online</span><span class="choice-sub"><?= (int) setting('online_payment_enabled', 1) ? 'GCash, Maya, card or QR Ph through PayMongo' : 'Paused right now' ?></span></span></label>
                            <?php endif; ?>
                        </div>
                    </div>
                    <?php if ($pos): ?>
                    <div class="wiz-section" data-cash-box>
                        <div class="form-grid">
                            <div class="field"><label for="w-tendered">Cash received</label><input class="input" id="w-tendered" type="number" min="0" step="1" inputmode="decimal" data-w="amount_tendered"></div>
                            <div class="field"><span class="label">Change</span><strong class="stat-value" data-change>₱0.00</strong></div>
                        </div>
                        <div class="row-wrap" style="margin-top:10px" data-quick-cash></div>
                    </div>
                    <?php else: ?>
                    <div class="notice" data-paymongo-note hidden><?= icon('info') ?><span>You'll go to PayMongo to pay. Your order is placed as soon as PayMongo confirms the payment, and the scholars start right away.</span></div>
                    <?php endif; ?>
                </div>
                <aside class="wiz-summary" data-summary></aside>
            </div>
        </section>

        <section class="wiz-pane done-pane" data-pane="done" hidden></section>
    </div>
    <div class="wiz-foot">
        <div class="wiz-total"><span data-total-label>Total</span><strong data-total>₱0.00</strong></div>
        <p class="form-error" data-wiz-error style="flex-basis:100%;order:-1"></p>
        <button type="button" class="btn btn-lg" data-wiz-back>Back</button>
        <button type="button" class="btn btn-primary btn-lg" data-wiz-next>Continue</button>
    </div>
</dialog>
