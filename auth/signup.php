<?php
require dirname(__DIR__) . '/includes/bootstrap.php';

$next = $_GET['next'] ?? $_POST['next'] ?? null;
$error = null;
$v = ['first_name' => '', 'last_name' => '', 'email' => '', 'contact_number' => ''];
if ($u = current_user()) {
    redirect(landing_url($u, $next));
}
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    foreach ($v as $k => $_) {
        $v[$k] = trim((string) ($_POST[$k] ?? ''));
    }
    if (!csrf_ok($_POST['csrf'] ?? null)) {
        $error = 'This page expired. Try again.';
    } else {
        try {
            $user = signup_customer($_POST);
            session_regenerate_id(true);
            $_SESSION['user_id'] = (int) $user['user_id'];
            flash('Welcome to Passion, ' . $user['first_name'] . '! Add something to your cart to start.');
            redirect(landing_url($user, $next));
        } catch (UserError $e) {
            $error = $e->getMessage();
        }
    }
}
$page_title = 'Create an account';
$page_css = ['styles/app.css', 'styles/public.css'];
$body_class = 'pub auth';
require ROOT_PATH . '/components/head.php';
require ROOT_PATH . '/components/public-header.php';
?>
<main class="auth-wrap" id="main">
    <div class="auth-art">
        <img src="<?= e(url('assets/images/products/Passion-Croissants.webp')) ?>" alt="" style="object-fit:contain;opacity:.35">
        <h2>Every order pays for a scholar's training.</h2>
        <p>Create an account to order ahead, follow each order as it's prepared, and chat with the café about it.</p>
    </div>
    <div class="auth-side">
        <form class="auth-card" method="post" novalidate>
            <div>
                <h1>Create an account</h1>
                <p class="muted">It takes a minute. You can order right after.</p>
            </div>
            <?= csrf_field() ?>
            <?php if ($next): ?><input type="hidden" name="next" value="<?= e($next) ?>"><?php endif; ?>
            <?php if ($error): ?><p class="form-error" role="alert"><?= e($error) ?></p><?php endif; ?>
            <div class="form-grid">
                <div class="field"><label for="first_name">First name</label><input class="input" id="first_name" name="first_name" value="<?= e($v['first_name']) ?>" data-check="name" data-label="first name" maxlength="50" autocomplete="given-name" required></div>
                <div class="field"><label for="last_name">Last name</label><input class="input" id="last_name" name="last_name" value="<?= e($v['last_name']) ?>" data-check="name" data-label="last name" maxlength="50" autocomplete="family-name" required></div>
                <div class="field span-2"><label for="email">E-mail</label><input class="input" type="email" id="email" name="email" value="<?= e($v['email']) ?>" data-check="email" maxlength="150" autocomplete="email" required></div>
                <div class="field span-2"><label for="contact_number">Mobile number</label><input class="input" type="tel" id="contact_number" name="contact_number" value="<?= e($v['contact_number']) ?>" data-check="mobile" inputmode="tel" maxlength="20" autocomplete="tel" placeholder="0917 555 0100" required><span class="help">We text and call this number about your orders.</span></div>
                <div class="field"><label for="password">Password</label><input class="input" type="password" id="password" name="password" autocomplete="new-password" required><span class="help">8 or more characters, with a letter and a number</span></div>
                <div class="field"><label for="password_confirm">Type it again</label><input class="input" type="password" id="password_confirm" name="password_confirm" autocomplete="new-password" required></div>
            </div>
            <button class="btn btn-primary btn-lg btn-block" type="submit">Create account</button>
            <p class="auth-switch">Already have an account? <a href="<?= e(url('auth/login.php' . ($next ? '?next=' . urlencode($next) : ''))) ?>">Sign in</a></p>
        </form>
    </div>
</main>
<div class="toasts" id="toasts"></div>
<script src="<?= e(asset('scripts/app.js')) ?>"></script>
</body>
</html>
