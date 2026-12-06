<dialog class="welcome" id="welcome-dialog" aria-labelledby="welcome-title">
  <div class="welcome__panel">
    <button class="welcome__close" type="button" data-welcome-close aria-label="Close welcome dialog">&times;</button>
    <p class="t-label">PUP Hygears</p>
    <h2 id="welcome-title">Welcome to PUP Hygears</h2>
    <p class="t-lead">What brings you here today? Choose an option to continue.</p>
    <div class="welcome__actions">
      <a class="btn btn--primary" href="<?= h(site_url('attendance.php')) ?>" autofocus>Mark my attendance</a>
      <a class="btn btn--secondary" href="<?= h(site_url('admin/login.php')) ?>">Officer sign in</a>
      <button class="btn btn--secondary" type="button" data-welcome-close>Just look around</button>
    </div>
  </div>
</dialog>
