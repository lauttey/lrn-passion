<?php
require dirname(__DIR__) . '/includes/bootstrap.php';

$next = $_GET['next'] ?? $_POST['next'] ?? null;
$error = null;
$email = '';
if ($u = current_user()) {
    redirect(landing_url($u, $next));
}
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $email = trim((string) ($_POST['email'] ?? ''));
    if (!csrf_ok($_POST['csrf'] ?? null)) {
        $error = 'This page expired. Try again.';
    } else {
        [$ok, $error] = attempt_login($email, (string) ($_POST['password'] ?? ''));
        if ($ok) {
            redirect(landing_url(current_user(true), $next));
        }
    }
}
$demo = [
    ['customer@passion.test', 'Andrea Cruz', 'Customer'],
    ['grace.yu@mail.test', 'Grace Yu', 'New customer'],
    ['staff@passion.test', 'Angelo Bautista', 'Staff + Customer'],
    ['bea.navarro@passion.test', 'Bea Navarro', 'Staff + Admin'],
    ['admin@passion.test', 'Carmela Reyes', 'Admin'],
    ['trainer@passion.test', 'Ramon Dizon', 'Admin (trainer)'],
];
$page_title = 'Sign in';
$page_css = ['styles/app.css', 'styles/public.css'];
$body_class = 'pub auth';
require ROOT_PATH . '/components/head.php';
require ROOT_PATH . '/components/public-header.php';
?>
<main class="auth-wrap" id="main">
    <div class="auth-art">
        <img src="<?= e(url('assets/images/passion-facility.jpg')) ?>" alt="">
        <h2>Fresh from the scholars' ovens.</h2>
        <p>Sign in to order for pickup, dine in, or delivery to your building inside La Rose Noire or anywhere in Pampanga.</p>
    </div>
    <div class="auth-side">
        <form class="auth-card" method="post" novalidate>
            <div>
                <h1>Sign in</h1>
                <p class="muted">Welcome back to Passion.</p>
            </div>
            <?= csrf_field() ?>
            <?php if ($next): ?><input type="hidden" name="next" value="<?= e($next) ?>"><?php endif; ?>
            <?php if ($error): ?><p class="form-error" role="alert"><?= e($error) ?></p><?php endif; ?>
            <div class="field">
                <label for="email">E-mail</label>
                <input class="input" type="email" id="email" name="email" value="<?= e($email) ?>" autocomplete="email" required autofocus>
            </div>
            <div class="field">
                <label for="password">Password</label>
                <div class="pw-wrap">
                    <input class="input" type="password" id="password" name="password" autocomplete="current-password" required>
                    <button type="button" class="icon-btn" data-pw-toggle aria-label="Show password"><?= icon('eye') ?></button>
                </div>
            </div>
            <button class="btn btn-go btn-lg btn-block" type="submit">Sign in</button>
            <p class="auth-switch">New to Passion? <a href="<?= e(url('auth/signup.php' . ($next ? '?next=' . urlencode($next) : ''))) ?>">Create an account</a></p>
            <div class="demo-box">
                <h2>Demo accounts (password: passion123)</h2>
                <div class="demo-list">
                    <?php foreach ($demo as [$em, $name, $role]): ?>
                    <button type="button" data-demo="<?= e($em) ?>"><strong><?= e($name) ?></strong><small><?= e($role) ?></small></button>
                    <?php endforeach; ?>
                </div>
            </div>
        </form>
    </div>
</main>
<div class="toasts" id="toasts"></div>
<script src="<?= e(asset('scripts/app.js')) ?>"></script>
<script>
document.querySelectorAll("[data-demo]").forEach((b) => b.addEventListener("click", () => {
  document.getElementById("email").value = b.dataset.demo;
  document.getElementById("password").value = "passion123";
  b.closest("form").submit();
}));
document.querySelectorAll("[data-pw-toggle]").forEach((b) => b.addEventListener("click", () => {
  const i = b.parentElement.querySelector("input");
  i.type = i.type === "password" ? "text" : "password";
  b.setAttribute("aria-label", i.type === "password" ? "Show password" : "Hide password");
}));
</script>
</body>
</html>
