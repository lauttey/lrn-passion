<?php
/** My account: name, mobile number and password, plus the roles the account holds (and scholar details for staff). */
require dirname(__DIR__) . '/includes/bootstrap.php';
$me = require_page('account');
$codes = user_role_codes((int) $me['user_id']);
$scholar = null;
foreach (staff_members() as $s) {
    if ((int) $s['user_id'] === (int) $me['user_id']) {
        $scholar = $s['scholar'];
    }
}
$grades = in_array('STAFF', $codes, true) ? staff_grades((int) $me['user_id'], 5) : null;

$active = 'account';
$page_title = 'My account';
$page_subtitle = e($me['email']);
$page_class = 'page-narrow';
require ROOT_PATH . '/components/app-start.php';
?>
<div class="two-col">
    <form class="panel" id="profile-form" novalidate>
        <div class="panel-head"><h2>Profile</h2></div>
        <div class="panel-body stack">
            <div class="form-grid">
                <div class="field"><label for="p-first">First name</label><input class="input" id="p-first" name="first_name" value="<?= e($me['first_name']) ?>" required data-check="name" data-label="first name" maxlength="50"></div>
                <div class="field"><label for="p-last">Last name</label><input class="input" id="p-last" name="last_name" value="<?= e($me['last_name']) ?>" required data-check="name" data-label="last name" maxlength="50"></div>
                <div class="field span-2"><label for="p-phone">Mobile number</label><input class="input" id="p-phone" name="contact_number" type="tel" data-check="mobile" data-required inputmode="tel" maxlength="20" value="<?= e($me['contact_number']) ?>"></div>
                <div class="field span-2"><label for="p-email">E-mail</label><input class="input" id="p-email" value="<?= e($me['email']) ?>" readonly><span class="help">Ask an admin to change your sign-in e-mail.</span></div>
            </div>
            <hr style="margin:4px 0">
            <h3>Change password <span class="faint small">(optional)</span></h3>
            <div class="form-grid">
                <div class="field span-2"><label for="p-cur">Current password</label><input class="input" id="p-cur" name="current_password" type="password" autocomplete="current-password"></div>
                <div class="field span-2"><label for="p-new">New password</label><input class="input" id="p-new" name="new_password" type="password" autocomplete="new-password"><span class="help">8 or more characters, with a letter and a number</span></div>
            </div>
            <p class="form-error" data-error></p>
        </div>
        <div class="panel-foot"><button class="btn btn-primary" type="submit">Save changes</button></div>
    </form>
    <div class="stack">
        <section class="panel">
            <div class="panel-head"><h2>Roles</h2></div>
            <div class="panel-body stack">
                <p><?= role_chips($codes) ?></p>
                <p class="small muted">Each role adds its own pages to the menu on the left. Admins give the Staff and Admin roles on Manage users.</p>
            </div>
        </section>
        <?php if ($scholar): $prog = training_progress($scholar); ?>
        <section class="panel">
            <div class="panel-head"><h2>Scholar</h2><span class="tag"><?= e($scholar['scholar_no']) ?></span></div>
            <div class="panel-body stack">
                <dl class="kv">
                    <dt>Batch</dt><dd><?= e($scholar['batch']['batch_name'] ?? '') ?></dd>
                    <dt>Training</dt><dd><?= e(fmt_date($scholar['training_start'])) ?> to <?= e(fmt_date($scholar['training_end'])) ?></dd>
                </dl>
                <div><div class="spread small"><span>Training progress</span><strong><?= (int) round($prog * 100) ?>%</strong></div><div class="progress" style="margin-top:6px"><span style="width:<?= (int) round($prog * 100) ?>%"></span></div></div>
            </div>
        </section>
        <?php endif; ?>
        <?php if ($grades && $grades['count']): ?>
        <section class="panel">
            <div class="panel-head"><h2>Recent grades</h2><span class="badge tone-<?= grade_tone((int) round($grades['average'])) ?>">Average <?= e($grades['average']) ?></span></div>
            <div class="panel-body">
                <?php foreach ($grades['grades'] as $g): ?>
                <div class="spread small" style="padding:6px 0;border-bottom:1px solid var(--line)"><span><?= e(fmt_date($g['duty_date'], 'D, M j')) ?><?= $g['remarks'] ? ' · <span class="muted">' . e($g['remarks']) . '</span>' : '' ?></span><span class="badge tone-<?= grade_tone((int) $g['grade']) ?>"><?= (int) $g['grade'] ?></span></div>
                <?php endforeach; ?>
                <p style="margin-top:10px"><a href="<?= e(url(has_role('SUPERVISOR') ? 'pages/admin/schedule.php?view=me' : 'pages/staff/schedule.php?view=me')) ?>">See my schedule</a></p>
            </div>
        </section>
        <?php endif; ?>
    </div>
</div>
<script>
document.addEventListener("DOMContentLoaded", () => {
  const f = document.getElementById("profile-form");
  f.addEventListener("submit", (e) => {
    e.preventDefault();
    App.busy(f.querySelector("[type=submit]"), async () => {
      try { await App.api("api/account.php", Object.assign({ action: "save" }, App.formData(f))); App.reloadWith("Saved."); }
      catch (err) { f.querySelector("[data-error]").textContent = err.message; }
    });
  });
});
</script>
<?php require ROOT_PATH . '/components/app-end.php'; ?>
