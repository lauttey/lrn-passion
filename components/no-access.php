<?php
/** Shown when a signed-in account opens a page its roles don't cover. */
$page_css = ['styles/public.css'];
$body_class = 'pub';
require ROOT_PATH . '/components/head.php';
$u = current_user();
?>
<main class="auth-wrap" id="main">
    <div class="auth-card">
        <h1>This page isn't part of your account</h1>
        <p class="muted">It belongs to a role your account doesn't have. If you need it, ask a Passion admin to add the role on Manage users.</p>
        <p><a class="btn btn-primary" href="<?= e($u ? landing_url($u) : url('index.php')) ?>">Back to my pages</a></p>
    </div>
</main>
</body>
</html>
