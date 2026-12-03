<?php
/**
 * Header of the public pages: quick links to the home page sections and the Order online button.
 * Order online goes to sign-in for guests, and to the account's own landing page when signed in.
 * Optional: $public_links (array of [label, href]).
 */
$__u = current_user();
$__order = $__u ? landing_url($__u) : url('auth/login.php?next=' . urlencode(url('pages/customer/order.php')));
$public_links ??= [['Menu', url('index.php#menu')], ['About', url('index.php#about')], ['Visit', url('index.php#visit')]];
?>
<header class="pubbar" data-pubbar>
    <div class="pubbar-inner">
        <a class="brand" href="<?= e(url('index.php')) ?>">
            <img class="brand-mark" src="<?= e(url('assets/images/logo-mark.svg')) ?>" alt="" width="36" height="36">
            <span class="brand-text"><span class="brand-name">Passion</span><span class="brand-sub">La Rose Noire Foundation</span></span>
        </a>
        <?php if (function_exists('open_status_pill')): ?><?= open_status_pill() ?><?php endif; ?>
        <nav class="pubnav" id="pubnav" aria-label="Sections">
            <?php foreach ($public_links as [$label, $href]): ?>
            <a href="<?= e($href) ?>"><?= e($label) ?></a>
            <?php endforeach; ?>
            <?php if ($__u): ?>
            <a class="pubnav-account" href="<?= e(page_url('account')) ?>"><?= e($__u['first_name']) ?>'s account</a>
            <?php else: ?>
            <a class="pubnav-account pubnav-signin" href="<?= e(url('auth/login.php')) ?>"><?= icon('login') ?>Sign in</a>
            <?php endif; ?>
        </nav>
        <div class="pubbar-actions">
            <a class="btn btn-primary order-online" href="<?= e($__order) ?>"><?= icon('cart') ?><span>Order online</span></a>
            <button type="button" class="icon-btn pubnav-toggle" data-pubnav-toggle aria-controls="pubnav" aria-expanded="false" aria-label="Open the menu"><?= icon('menu') ?></button>
        </div>
    </div>
</header>
