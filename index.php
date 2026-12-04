<?php
/**
 * Public home page. Every section comes from Manage Home Page (site_sections) in the saved order and design,
 * so admins change the page without touching code. The menu shows live availability from the inventory.
 */
require __DIR__ . '/includes/bootstrap.php';
require_once ROOT_PATH . '/components/home-sections.php';

$sections = array_values(array_filter(site_sections(), fn ($s) => (int) $s['is_visible']));
$public_links = public_nav_links(true);
$page_title = '';
$page_css = ['styles/app.css', 'styles/public.css'];
$body_class = 'pub home' . (!empty($_GET['preview']) ? ' is-preview' : '');
require ROOT_PATH . '/components/head.php';
require ROOT_PATH . '/components/public-header.php';
?>
<main id="main">
    <?php foreach ($sections as $s): ?>
        <?= render_section($s) ?>
    <?php endforeach; ?>
    <?php if (!$sections): ?>
        <section class="hs"><div class="hs-inner"><?= empty_state('The home page is being set up', 'Sign in to order in the meantime.', '<a class="btn btn-primary" href="' . e(order_link()) . '">Order online</a>') ?></div></section>
    <?php endif; ?>
</main>
<?php require ROOT_PATH . '/components/public-footer.php'; ?>
<?php require ROOT_PATH . '/components/assistant.php'; ?>
<script src="<?= e(asset('scripts/app.js')) ?>"></script>
<script src="<?= e(asset('scripts/home.js')) ?>"></script>
</body>
</html>
