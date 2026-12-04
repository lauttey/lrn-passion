<?php
/** Admin: Settings. Café details shown on the site, opening hours, delivery and payment options, and integration status. */
require dirname(__DIR__, 2) . '/includes/bootstrap.php';
$me = require_page('admin.settings');

[$open, $close] = cafe_times();
$openDays = cafe_open_weekdays();
$v = fn ($k) => e((string) setting($k, ''));
$on = fn ($k) => (int) setting($k, 1) ? ' checked' : '';
$mapsKey = GOOGLE_MAPS_API_KEY !== '';
require_once ROOT_PATH . '/includes/mailer.php';
$mailOn = mail_ready();
$payLive = paymongo_live();

/** One row of the social links editor (also the template for new rows; scripts/pages/settings.js). */
function social_row(array $l): string
{
    $p = $l['platform'] ?? 'facebook';
    $opts = '';
    foreach (SOCIAL_PLATFORMS as $k => $name) {
        $opts .= '<option value="' . e($k) . '"' . ($k === $p ? ' selected' : '') . '>' . e($name) . '</option>';
    }
    return '<div class="social-row" data-social-row>'
        . '<select class="select" data-s-platform aria-label="Platform">' . $opts . '</select>'
        . '<input class="input" data-s-label maxlength="30" placeholder="Name, e.g. Pinterest" aria-label="Link name" value="' . e($p === 'other' ? ($l['label'] ?? '') : '') . '"' . ($p === 'other' ? '' : ' hidden') . '>'
        . '<input class="input" data-s-url type="url" maxlength="255" placeholder="https://…" aria-label="Link" value="' . e($l['url'] ?? '') . '">'
        . '<button type="button" class="icon-btn is-delete" data-s-x title="Delete this link" aria-label="Delete this link">' . icon('trash') . '</button></div>';
}

$active = 'admin.settings';
$page_title = 'Settings';
$page_subtitle = 'What customers see about the café, and how ordering works';
$page_js = ['scripts/pages/settings.js'];
$page_data = ['calendar' => ['weekdays' => $openDays, 'special' => cafe_special_days(), 'today' => today(), 'open' => $open, 'close' => $close, 'reasons' => SPECIAL_DAY_REASONS]];
require ROOT_PATH . '/components/app-start.php';
?>
<form class="settings" id="settings-form" novalidate>
    <section class="panel">
        <div class="panel-head"><h2>Café details</h2><span class="small muted">Shown in the home page footer and Visit section</span></div>
        <div class="panel-body form-grid">
            <div class="field"><label for="s-name">Café name</label><input class="input" id="s-name" name="cafe_name" maxlength="100" value="<?= $v('cafe_name') ?>"></div>
            <div class="field"><label for="s-tag">Tagline</label><input class="input" id="s-tag" name="cafe_tagline" maxlength="200" value="<?= $v('cafe_tagline') ?>"></div>
            <div class="field"><label for="s-addr">Address</label><input class="input" id="s-addr" name="cafe_address" maxlength="255" value="<?= $v('cafe_address') ?>"></div>
            <div class="field"><label for="s-bld">Building</label><select class="select" id="s-bld" name="cafe_building"><?php foreach (lrn_map() as $b): ?><option value="<?= e($b['code']) ?>"<?= setting('cafe_building', 'LRN1') === $b['code'] ? ' selected' : '' ?>><?= e($b['name']) ?></option><?php endforeach; ?></select><span class="help">Highlighted on the Visit map</span></div>
            <div class="field"><label for="s-phone">Phone</label><input class="input" id="s-phone" name="cafe_phone" maxlength="30" data-check="phone" inputmode="tel" placeholder="0917 555 0100 or (045) 123 4567" value="<?= $v('cafe_phone') ?>"></div>
            <div class="field"><label for="s-mail">E-mail</label><input class="input" id="s-mail" name="cafe_email" type="email" maxlength="150" data-check="email" value="<?= $v('cafe_email') ?>"></div>
            <div class="field span-2" style="grid-column:1/-1"><span class="label">Social media and other links <span class="faint">(optional)</span></span>
                <div class="social-rows" data-social-rows>
                    <?php foreach (social_links() as $l): ?><?= social_row($l) ?><?php endforeach; ?>
                </div>
                <template data-social-template><?= social_row([]) ?></template>
                <button type="button" class="btn btn-sm btn-ghost" data-social-add style="margin-top:6px"><?= icon('plus') ?>Add a link</button>
                <span class="help">Shown in the home page footer. Leave it empty if the café has none.</span>
            </div>
        </div>
    </section>

    <section class="panel">
        <div class="panel-head"><h2>Opening hours</h2><span class="small muted">Customers can still order while the café is closed; those orders are prepared when it opens</span></div>
        <div class="panel-body">
            <div class="field">
                <span class="label">Usually open on</span>
                <div class="weekday-picks" role="group" aria-label="Usual opening days">
                    <?php foreach (WEEKDAY_NAMES as $n => $name): ?>
                    <label class="weekday-pick"><input type="checkbox" name="open_weekdays" value="<?= $n ?>"<?= in_array($n, $openDays, true) ? ' checked' : '' ?> data-weekday><span><?= e($name) ?></span></label>
                    <?php endforeach; ?>
                </div>
            </div>
            <div class="form-grid" style="margin-top:14px;max-width:420px">
                <div class="field"><label for="s-open">Opens</label><input class="input" id="s-open" name="open_time" type="time" value="<?= e($open) ?>" required></div>
                <div class="field"><label for="s-close">Closes</label><input class="input" id="s-close" name="close_time" type="time" value="<?= e($close) ?>" required></div>
            </div>
            <p class="help" style="margin-top:8px">Every open day uses these hours. Save to apply changes to the days and hours.</p>

            <div class="cal" data-cal>
                <div class="cal-head">
                    <div>
                        <h3>Calendar</h3>
                        <p class="small muted">Click a date to close the café all day, make it a half day (say, someone rented the place for a birthday), or open on a usual day off. Changes on the calendar save straight away.</p>
                    </div>
                    <div class="cal-nav">
                        <button type="button" class="icon-btn" data-cal-prev aria-label="Previous month"><?= icon('chevron-left') ?></button>
                        <strong data-cal-title></strong>
                        <button type="button" class="icon-btn" data-cal-next aria-label="Next month"><?= icon('chevron-right') ?></button>
                    </div>
                </div>
                <div class="cal-grid" data-cal-grid role="grid"></div>
                <div class="cal-legend">
                    <span><i class="lg-open"></i>Open</span><span><i class="lg-off"></i>Usual day off</span>
                    <span><i class="lg-closed"></i>Closed all day</span><span><i class="lg-half"></i>Half day</span><span><i class="lg-extra"></i>Open on a usual day off</span>
                </div>
            </div>
        </div>
    </section>

    <section class="panel">
        <div class="panel-head"><h2>Delivery</h2></div>
        <div class="panel-body stack">
            <label class="switch"><input type="checkbox" name="delivery_lrn_enabled" data-single<?= $on('delivery_lrn_enabled') ?>><span class="track"></span><span><strong>Inside La Rose Noire</strong> · customers pick a building and room on the compound map</span></label>
            <label class="switch"><input type="checkbox" name="delivery_outside_enabled" data-single<?= $on('delivery_outside_enabled') ?>><span class="track"></span><span><strong>Anywhere in Pampanga</strong> · customers drop a pin on the Google map</span></label>
            <div class="form-grid form-grid-3" style="margin-top:6px">
                <div class="field"><label for="s-fee-lrn">Fee inside La Rose Noire</label><div class="money-input"><span>₱</span><input class="input" id="s-fee-lrn" name="delivery_fee_lrn" type="number" min="0" step="1" value="<?= $v('delivery_fee_lrn') ?>"></div></div>
                <div class="field"><label for="s-fee-out">Fee in Pampanga</label><div class="money-input"><span>₱</span><input class="input" id="s-fee-out" name="delivery_fee_outside" type="number" min="0" step="1" value="<?= $v('delivery_fee_outside') ?>"></div></div>
                <div class="field"><label for="s-min">Minimum order in Pampanga</label><div class="money-input"><span>₱</span><input class="input" id="s-min" name="delivery_min_outside" type="number" min="0" step="1" value="<?= $v('delivery_min_outside') ?>"></div></div>
            </div>
            <div class="form-grid">
                <div class="field"><label for="s-lat">Café latitude</label><input class="input" id="s-lat" name="cafe_lat" maxlength="20" value="<?= $v('cafe_lat') ?>"></div>
                <div class="field"><label for="s-lng">Café longitude</label><input class="input" id="s-lng" name="cafe_lng" maxlength="20" value="<?= $v('cafe_lng') ?>"><span class="help">The map starts here. <a href="https://www.google.com/maps/search/?api=1&query=<?= $v('cafe_lat') ?>,<?= $v('cafe_lng') ?>" target="_blank" rel="noopener">Check it on Google Maps</a></span></div>
            </div>
        </div>
    </section>

    <section class="panel">
        <div class="panel-head"><h2>Payment</h2></div>
        <div class="panel-body stack">
            <label class="switch"><input type="checkbox" name="online_payment_enabled" data-single<?= $on('online_payment_enabled') ?>><span class="track"></span><span><strong>PayMongo</strong> · GCash, Maya, cards and QR Ph for online orders and the POS</span></label>
            <p class="small muted">Cash is always offered: at the counter, on pickup, or to the runner.</p>
        </div>
    </section>

    <section class="panel">
        <div class="panel-head"><h2>Receipt e-mails</h2></div>
        <div class="panel-body stack">
            <label class="switch"><input type="checkbox" name="email_receipts_enabled" data-single<?= $on('email_receipts_enabled') ?>><span class="track"></span><span><strong>E-mail the receipt when an order is completed</strong> · to the e-mail on the customer's account, with the PDF attached</span></label>
            <?php if ($mailOn): ?>
            <p class="small muted">Sent from <strong><?= e(mail_from()) ?></strong>. Walk-in orders at the POS have no account, so they get no e-mail.</p>
            <div class="row-wrap" style="gap:8px;align-items:flex-end">
                <div class="field" style="margin:0;flex:1 1 260px;max-width:360px"><label for="s-test-mail">Send a test e-mail to</label><input class="input" id="s-test-mail" type="email" data-test-mail-to value="<?= e((string) ($me['email'] ?? '')) ?>" placeholder="you@example.com"></div>
                <button type="button" class="btn btn-ghost btn-sm" data-test-mail><?= icon('send') ?>Send test</button>
            </div>
            <?php else: ?>
            <p class="small muted">Gmail is not set up yet, so nothing is sent. Add the café's Gmail address and a Google app password to <code>connection/config_staging.php</code> (see <code>config_staging.example.php</code>).</p>
            <?php endif; ?>
        </div>
    </section>

    <section class="panel">
        <div class="panel-head"><h2>Connections</h2><span class="small muted">Set in <code>connection/config.php</code> or <code>config_staging.php</code></span></div>
        <div class="panel-body">
            <ul class="conn-list">
                <li><span class="badge tone-<?= $mapsKey ? 'ok' : 'warn' ?>"><?= $mapsKey ? 'Connected' : 'Not set' ?></span><div><strong>Google Maps</strong><small><?= $mapsKey ? 'Live map, place search and the Pampanga check are on.' : 'Customers choose their town and type the address. Add GOOGLE_MAPS_API_KEY to turn on the live map.' ?></small></div></li>
                <li><span class="badge tone-<?= $payLive ? 'ok' : 'warn' ?>"><?= $payLive ? 'Keys set' : 'Test mode' ?></span><div><strong>PayMongo</strong><small><?= $payLive ? 'Payments are confirmed by the PayMongo webhook at api/webhooks/paymongo.php.' : 'A stand-in checkout is used, so ordering works offline. Add your PayMongo keys and webhook secret to go live.' ?></small></div></li>
                <li><span class="badge tone-<?= $mailOn ? 'ok' : 'warn' ?>"><?= $mailOn ? 'Connected' : 'Not set' ?></span><div><strong>Gmail</strong><small><?= $mailOn ? 'Receipts are e-mailed from ' . e(mail_from()) . '.' : 'No e-mails are sent. Add $MAIL_CONFIG (Gmail address and app password) to config_staging.php.' ?></small></div></li>
                <li><span class="badge tone-info"><?= DATA_SOURCE === 'mssql' ? 'SQL Server' : 'Demo data' ?></span><div><strong>Database</strong><small><?= DATA_SOURCE === 'mssql' ? 'Reading and writing Microsoft SQL Server.' : 'Using the JSON demo data in data/. Run database/schema.sql and seed.sql, then set DATA_SOURCE to mssql.' ?></small></div></li>
            </ul>
        </div>
    </section>

    <?php if (DATA_SOURCE === 'mock'): ?>
    <section class="panel">
        <div class="panel-head"><h2>Demo data</h2></div>
        <div class="panel-body row-wrap" style="justify-content:space-between">
            <p class="small muted" style="max-width:60ch">Everything done in the demo is saved in <code>data/runtime/</code>. Resetting brings back the original demo orders, stock, schedule and home page, with dates moved to today. Uploaded files stay in <code>uploads/</code>.</p>
            <button type="button" class="btn btn-danger btn-sm" data-reset-demo><?= icon('refresh') ?>Reset demo data</button>
        </div>
    </section>
    <?php endif; ?>

    <div class="settings-bar">
        <p class="form-error" data-error></p>
        <span class="grow"></span>
        <button type="reset" class="btn">Undo changes</button>
        <button type="submit" class="btn btn-primary">Save settings</button>
    </div>
</form>
<?php require ROOT_PATH . '/components/app-end.php'; ?>
