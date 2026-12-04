<?php
/**
 * Customer sign-up. With Gmail set up (includes/mailer.php) it has two steps: the form, then a 6-digit code
 * e-mailed to the address, so the account is only made for an e-mail the person can open. Without Gmail (the demo)
 * the account is made straight from the form.
 */
require dirname(__DIR__) . '/includes/bootstrap.php';
require_once ROOT_PATH . '/includes/mailer.php';

$next = $_GET['next'] ?? $_POST['next'] ?? null;
$error = null;
$notice = null;
$v = ['first_name' => '', 'last_name' => '', 'email' => '', 'contact_number' => ''];
if ($u = current_user()) {
    redirect(landing_url($u, $next));
}
$welcome = function (array $user) use ($next) {
    signup_cancel();
    session_regenerate_id(true);
    $_SESSION['user_id'] = (int) $user['user_id'];
    flash('Welcome to Passion, ' . $user['first_name'] . '! Add something to your cart to start.');
    redirect(landing_url($user, $next));
};
// "Use a different e-mail": back to the form, filled in
if (isset($_GET['change']) && ($p = signup_pending())) {
    $v = array_intersect_key($p['details'], $v);
    signup_cancel();
}
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $step = $_POST['step'] ?? 'form';
    if ($step === 'form') {
        foreach ($v as $k => $_) {
            $v[$k] = trim((string) ($_POST[$k] ?? ''));
        }
    }
    if (!csrf_ok($_POST['csrf'] ?? null)) {
        $error = 'This page expired. Try again.';
    } else {
        try {
            if ($step === 'code') {
                $welcome(signup_create(signup_check_code((string) ($_POST['code'] ?? ''))));
            } elseif ($step === 'resend') {
                signup_send_code();
                $notice = 'We sent a new code. The old one no longer works.';
            } else {
                $details = signup_check($_POST);
                if (mail_ready()) {
                    signup_start($details);   // the account is made once the code is right
                } else {
                    $welcome(signup_create($details));
                }
            }
        } catch (UserError $e) {
            $error = $e->getMessage();
            if ($step === 'form') {
                signup_cancel();   // a code step that never started (the e-mail could not be sent)
            }
        }
    }
}
$pending = signup_pending();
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
        <?php if ($pending): $wait = signup_resend_wait(); ?>
        <form class="auth-card" method="post" novalidate data-code-form>
            <div>
                <h1>Check your e-mail</h1>
                <p class="muted">We sent a 6-digit code to <strong><?= e(mask_email($pending['details']['email'])) ?></strong>. Enter it here to finish making your account. It works for <?= SIGNUP_CODE_MINUTES ?> minutes.</p>
            </div>
            <?= csrf_field() ?>
            <input type="hidden" name="step" value="code">
            <?php if ($next): ?><input type="hidden" name="next" value="<?= e($next) ?>"><?php endif; ?>
            <?php if ($error): ?><p class="form-error" role="alert"><?= e($error) ?></p><?php endif; ?>
            <?php if ($notice): ?><p class="form-note" role="status"><?= e($notice) ?></p><?php endif; ?>
            <div class="field">
                <label for="code">Code</label>
                <input class="input code-input" id="code" name="code" inputmode="numeric" pattern="[0-9 ]*" maxlength="7" autocomplete="one-time-code" placeholder="••••••" required autofocus>
                <span class="help">Not there? Check the spam or promotions folder.</span>
            </div>
            <button class="btn btn-primary btn-lg btn-block" type="submit">Confirm and create account</button>
            <div class="code-actions">
                <button class="btn btn-ghost btn-sm" type="submit" name="step" value="resend" formnovalidate data-resend data-wait="<?= $wait ?>"<?= $wait ? ' disabled' : '' ?>>Send a new code<?= $wait ? ' (' . $wait . 's)' : '' ?></button>
                <a class="btn btn-ghost btn-sm" href="<?= e(url('auth/signup.php?change=1' . ($next ? '&next=' . urlencode($next) : ''))) ?>">Use a different e-mail</a>
            </div>
        </form>
        <?php else: ?>
        <form class="auth-card" method="post" novalidate>
            <input type="hidden" name="step" value="form">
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
        <?php endif; ?>
    </div>
</main>
<div class="toasts" id="toasts"></div>
<script src="<?= e(asset('scripts/app.js')) ?>"></script>
<script>
  // the code step: count down to "Send a new code"; digits only in the code box
  (() => {
    const btn = document.querySelector("[data-resend]");
    if (btn) {
      let left = Number(btn.dataset.wait) || 0;
      const tick = () => {
        btn.disabled = left > 0;
        btn.textContent = "Send a new code" + (left > 0 ? " (" + left + "s)" : "");
        if (left-- > 0) setTimeout(tick, 1000);
      };
      tick();
    }
    const code = document.getElementById("code");
    if (code) code.addEventListener("input", () => { code.value = code.value.replace(/\D/g, "").slice(0, 6); });
  })();
</script>
</body>
</html>
