<?php
/** Closes the signed-in layout and draws the left-side navigation panel. */
$me = current_user();
$codes = user_role_codes((int) $me['user_id']);
?>
        </main>
    </div>
    <div class="nav-scrim" data-nav-close></div>
    <nav class="sidenav" id="sidenav" aria-label="Main">
        <div class="sidenav-head">
            <button type="button" class="sidenav-burger" data-nav-collapse aria-label="Shrink or expand the menu" title="Shrink or expand the menu"><?= icon('menu') ?></button>
            <a class="sidenav-brand" href="<?= e(url('index.php')) ?>" title="Passion home page">
                <img src="<?= e(url('assets/images/logo-mark.svg')) ?>" alt="" width="30" height="30">
                <span class="sidenav-label"><span class="sidenav-name">Passion</span><span class="sidenav-sub">La Rose Noire Foundation</span></span>
            </a>
            <button type="button" class="sidenav-close icon-btn" data-nav-close aria-label="Close the menu"><?= icon('x') ?></button>
        </div>
        <div class="sidenav-body">
            <?php foreach (NAV_GROUPS as $gkey => $g):
                $pages = nav_group_pages($gkey);
                if (!$pages) {
                    continue;
                } ?>
            <div class="navgroup">
                <p class="navgroup-label"><span class="sidenav-label"><?= e($g['label']) ?></span></p>
                <?php foreach ($pages as $key => $p):
                    $isActive = ($active ?? '') === $key || (($active ?? '') === 'staff.schedule' && $key === 'admin.schedule'); ?>
                <a class="navlink<?= $isActive ? ' is-active' : '' ?>" href="<?= e(url($p[1])) ?>"<?= $isActive ? ' aria-current="page"' : '' ?> title="<?= e($p[0]) ?>">
                    <?= icon($p[4]) ?><span class="sidenav-label"><?= e($p[0]) ?></span>
                    <?php if (!empty($counts[$key])): ?><span class="navcount" title="<?= (int) $counts[$key] ?> new"><?= (int) $counts[$key] ?></span><?php endif; ?>
                </a>
                <?php if ($key === 'customer.orders'): ?>
                <?php if (!empty($show_cart)): ?>
                <button type="button" class="navlink navlink-btn navlink-cart" data-cart-open title="Cart"><?= icon('cart') ?><span class="sidenav-label">Cart</span><span class="navcount navcount-cart" data-cart-badge hidden>0</span></button>
                <?php else: ?>
                <a class="navlink navlink-cart" href="<?= e(page_url('customer.order') . '#cart') ?>" title="Cart"><?= icon('cart') ?><span class="sidenav-label">Cart</span><span class="navcount navcount-cart" data-cart-badge hidden>0</span></a>
                <?php endif; ?>
                <?php endif; ?>
                <?php endforeach; ?>
            </div>
            <?php endforeach; ?>
        </div>
        <div class="sidenav-foot">
            <a class="navlink navuser<?= ($active ?? '') === 'account' ? ' is-active' : '' ?>" href="<?= e(page_url('account')) ?>" title="My account">
                <span class="avatar avatar-sm"><?= e(initials(full_name($me))) ?></span>
                <span class="sidenav-label"><strong><?= e(full_name($me)) ?></strong><small><?= e(implode(' · ', array_map(fn ($c) => ROLE_LABELS[$c], $codes))) ?></small></span>
            </a>
            <a class="navlink navlink-out" href="<?= e(url('auth/logout.php')) ?>" title="Sign out"><?= icon('logout') ?><span class="sidenav-label">Sign out</span></a>
        </div>
    </nav>
</div>
<?php if (!empty($tabbar)):
    $tab = fn (string $key) => ($active ?? '') === $key ? ' is-active" aria-current="page' : ''; ?>
<nav class="tabbar" aria-label="Shortcuts">
    <a class="tab<?= $tab('customer.order') ?>" href="<?= e(page_url('customer.order')) ?>"><?= icon('menu-book') ?><span>Menu</span></a>
    <a class="tab<?= $tab('customer.orders') ?>" href="<?= e(page_url('customer.orders')) ?>"><?= icon('receipt') ?><span>My orders</span>
        <?php if (!empty($counts['customer.orders'])): ?><span class="tab-dot" title="<?= (int) $counts['customer.orders'] ?> on the way"><?= (int) $counts['customer.orders'] ?></span><?php endif; ?></a>
    <?php if (!empty($show_cart)): ?>
    <button type="button" class="tab" data-cart-open><?= icon('cart') ?><span>Cart</span><span class="tab-dot" data-cart-badge hidden>0</span></button>
    <?php else: ?>
    <a class="tab" href="<?= e(page_url('customer.order') . '#cart') ?>"><?= icon('cart') ?><span>Cart</span><span class="tab-dot" data-cart-badge hidden>0</span></a>
    <?php endif; ?>
</nav>
<?php endif; ?>
<div class="toasts" id="toasts" aria-live="polite"></div>
<?php require ROOT_PATH . '/components/assistant.php'; ?>
<script>window.FLASHES = <?= json_encode($flashes ?? [], JSON_UNESCAPED_UNICODE) ?>;</script>
<script src="<?= e(asset('scripts/app.js')) ?>"></script>
<?php foreach ($page_js ?? [] as $js): ?>
<script src="<?= e(asset($js)) ?>"></script>
<?php endforeach; ?>
</body>
</html>
