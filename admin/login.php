<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/includes/app.php';
if (!empty($_SESSION['officer_person_id'])) redirect(site_url('admin/index.php'));
$pageTitle = 'Officer sign in'; $activePage = '';
require dirname(__DIR__) . '/includes/header.php';
?>
<section class="page-head"><div class="wrap"><p class="t-label">Officers only</p><h1>Officer sign in</h1><p class="t-lead">Sign in with an account created for an active officer member.</p></div></section>
<section class="block"><div class="wrap"><div class="login">
  <?php if (isset($_GET['logged_out'])): ?><p class="notice notice--success" role="status">You are signed out.</p><?php endif; ?>
  <?= flash_markup() ?>
  <form class="form form-card" method="post" action="<?= h(site_url('backend/auth.php')) ?>" autocomplete="on">
    <?= csrf_field() ?><input type="hidden" name="action" value="login">
    <div class="field"><label for="email">Officer email</label><input id="email" name="email" type="email" autocomplete="username" maxlength="100" required></div>
    <div class="field"><label for="password">Password</label><input id="password" name="password" type="password" autocomplete="current-password" required></div>
    <div class="btn-row"><button class="btn btn--primary" type="submit">Sign in</button></div>
  </form>
</div></div></section>
<?php require dirname(__DIR__) . '/includes/footer.php'; ?>
