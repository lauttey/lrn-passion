<?php
/** Footer of the public pages: café information from Settings. */
$__hours = cafe_hours();
?>
<footer class="pubfoot">
    <div class="pubfoot-inner">
        <div class="pubfoot-brand">
            <a class="brand brand-dark" href="<?= e(url('index.php')) ?>">
                <img class="brand-mark" src="<?= e(url('assets/images/logo-mark.svg')) ?>" alt="" width="40" height="40">
                <span class="brand-text"><span class="brand-name"><?= e(setting('cafe_name', 'La Rose Noire Passion')) ?></span></span>
            </a>
            <p><?= e(setting('cafe_tagline', '')) ?></p>
        </div>
        <div>
            <h2>Visit</h2>
            <p><?= e(setting('cafe_address')) ?></p>
            <p><?= e($__hours['text']) ?></p>
        </div>
        <div>
            <h2>Contact</h2>
            <p><a href="tel:<?= e(preg_replace('/\s+/', '', (string) setting('cafe_phone'))) ?>"><?= e(setting('cafe_phone')) ?></a></p>
            <p><a href="mailto:<?= e(setting('cafe_email')) ?>"><?= e(setting('cafe_email')) ?></a></p>
            <p class="pubfoot-social">
                <?php if (setting('social_facebook')): ?><a href="<?= e(setting('social_facebook')) ?>" rel="noopener" target="_blank">Facebook</a><?php endif; ?>
                <?php if (setting('social_instagram')): ?><a href="<?= e(setting('social_instagram')) ?>" rel="noopener" target="_blank">Instagram</a><?php endif; ?>
            </p>
        </div>
        <div>
            <h2>Order</h2>
            <p>Delivery inside La Rose Noire and anywhere in Pampanga, pickup and dine in.</p>
            <p><a href="<?= e(current_user() ? landing_url(current_user()) : url('auth/signup.php')) ?>"><?= current_user() ? 'Go to your account' : 'Create an account' ?></a></p>
        </div>
    </div>
    <p class="pubfoot-base">© <?= date('Y') ?> La Rose Noire Foundation. Every order supports the scholars' training.</p>
</footer>
<div class="toasts" id="toasts" aria-live="polite"></div>
