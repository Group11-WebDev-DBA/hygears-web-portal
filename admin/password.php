<?php
require_once dirname(__DIR__) . '/includes/app.php';
$officer = require_officer();
$pageTitle = 'Change password';
$activePage = '';
$officerPage = 'password';
require dirname(__DIR__) . '/includes/header.php';
?>
<section class="page-head">
  <div class="wrap">
    <p class="t-label"><a class="link" href="<?= h(site_url('admin/index.php')) ?>">&larr; Dashboard</a></p>
    <h1>Change password</h1>
    <p class="t-lead">Update the password for your officer account (<?= h($officer['email']) ?>).</p>
  </div>
</section>
<section class="block">
  <div class="wrap">
    <div class="span-7">
      <?= flash_markup() ?>
      <form class="form form-card stack-form" method="post" action="<?= h(site_url('backend/admin.php')) ?>" autocomplete="off">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="password_change">
        <input type="hidden" name="_return" value="<?= h(site_url('admin/password.php')) ?>">
        <h2 class="h3-size">Account password</h2>
        <div class="field">
          <label for="current_password">Current password</label>
          <input id="current_password" name="current_password" type="password" autocomplete="current-password" required>
        </div>
        <div class="field">
          <label for="new_password">New password</label>
          <span class="hint">At least 12 characters.</span>
          <input id="new_password" name="new_password" type="password" minlength="12" maxlength="200" autocomplete="new-password" required>
        </div>
        <div class="field">
          <label for="confirm_password">Confirm new password</label>
          <input id="confirm_password" name="confirm_password" type="password" minlength="12" maxlength="200" autocomplete="new-password" required>
        </div>
        <div class="btn-row">
          <button class="btn btn--primary" type="submit">Update password</button>
          <a class="btn btn--secondary" href="<?= h(site_url('admin/index.php')) ?>">Cancel</a>
        </div>
      </form>
    </div>
  </div>
</section>
<?php require dirname(__DIR__) . '/includes/footer.php'; ?>
