<?php
require_once __DIR__ . '/includes/app.php';
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('Referrer-Policy: no-referrer');
header('X-Content-Type-Options: nosniff');
$token = trim((string)($_POST['token'] ?? $_GET['token'] ?? ''));
$error = '';
$invite = null;
if (!preg_match('/^[A-Za-z0-9_-]{40,50}$/', $token)) {
  $error = 'This officer setup link is invalid. Request a new link from an approver.';
} else {
  $hash = hash('sha256', $token);
  $stmt = app_db()->prepare('SELECT i.invite_id,i.person_id,i.email,m.is_active,r.can_approve FROM officer_invite i JOIN member m ON m.person_id=i.person_id JOIN role r ON r.role_id=m.role_id WHERE i.token_hash=? AND i.used_at IS NULL AND i.revoked_at IS NULL AND i.expires_at>NOW() LIMIT 1');
  $stmt->bind_param('s', $hash); $stmt->execute(); $invite = $stmt->get_result()->fetch_assoc(); $stmt->close();
  if (!$invite || !(bool)$invite['is_active'] || !(bool)$invite['can_approve']) {
    $invite = null;
    $error = 'This setup link is expired, already used, or no longer valid for this member. Request a fresh link from an approver.';
  }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  if (!$invite) { http_response_code(400); }
  else {
    require_csrf();
    $password = (string)($_POST['password'] ?? '');
    $confirm = (string)($_POST['password_confirm'] ?? '');
    if (strlen($password) < 12 || strlen($password) > 200) $error = 'Choose a password that is at least 12 characters long.';
    elseif (!hash_equals($password, $confirm)) $error = 'The passwords do not match.';
    else {
      $db = app_db();
      try {
        $db->begin_transaction();
        // Use the same lock order as role changes so a concurrent demotion
        // cannot race account activation or create a lock-order cycle.
        $db->query('SELECT role_id FROM role ORDER BY role_id FOR UPDATE')->fetch_all(MYSQLI_ASSOC);
        $stmt = $db->prepare('SELECT i.person_id,i.email,m.is_active,r.can_approve FROM officer_invite i JOIN member m ON m.person_id=i.person_id JOIN role r ON r.role_id=m.role_id WHERE i.token_hash=? AND i.used_at IS NULL AND i.revoked_at IS NULL AND i.expires_at>NOW() FOR UPDATE');
        $stmt->bind_param('s', $hash); $stmt->execute(); $lockedInvite = $stmt->get_result()->fetch_assoc(); $stmt->close();
        if (!$lockedInvite || !(bool)$lockedInvite['is_active'] || !(bool)$lockedInvite['can_approve']) throw new DomainException('This setup link is no longer valid. Request a new one from an approver.');
        $passwordHash = password_hash($password, PASSWORD_DEFAULT);
        if ($passwordHash === false) throw new RuntimeException('Password setup failed.');
        $stmt = $db->prepare('INSERT INTO officer_account (person_id,email,password_hash,is_active) VALUES (?,?,?,1) ON DUPLICATE KEY UPDATE email=VALUES(email),password_hash=VALUES(password_hash),is_active=1');
        $stmt->bind_param('iss', $lockedInvite['person_id'], $lockedInvite['email'], $passwordHash); $stmt->execute(); $stmt->close();
        $stmt = $db->prepare('UPDATE officer_invite SET used_at=NOW() WHERE token_hash=? AND used_at IS NULL AND revoked_at IS NULL'); $stmt->bind_param('s', $hash); $stmt->execute();
        if ($stmt->affected_rows !== 1) throw new DomainException('This setup link has already been used.');
        $stmt->close();
        $stmt = $db->prepare('UPDATE officer_invite SET revoked_at=NOW() WHERE person_id=? AND token_hash<>? AND used_at IS NULL AND revoked_at IS NULL'); $stmt->bind_param('is', $lockedInvite['person_id'], $hash); $stmt->execute(); $stmt->close();
        $db->commit();
        flash('success', 'Officer login set up. Sign in using the email and password you just created.');
        redirect(site_url('admin/login.php'));
      } catch (Throwable $exception) {
        $db->rollback();
        if ($exception instanceof DomainException) $error = $exception->getMessage();
        elseif ($exception instanceof mysqli_sql_exception && $exception->getCode() === 1062) $error = 'That email is already used by another officer account. Contact an approver.';
        else { error_log('Hygears officer invitation error: ' . $exception->getMessage()); $error = 'The login could not be set up. Please try again or ask an approver for a new link.'; }
      }
    }
  }
} elseif ($_SERVER['REQUEST_METHOD'] !== 'GET') {
  http_response_code(405); header('Allow: GET, POST'); exit('Method not allowed.');
}
$pageTitle = 'Set up officer login';
$activePage = '';
require __DIR__ . '/includes/header.php';
?>
<section class="page-head"><div class="wrap"><p class="t-label">Officer account</p><h1>Set up your login</h1><p class="t-lead">Create a password to access the Hygears officer workspace.</p></div></section>
<section class="block"><div class="wrap"><div class="form-card">
  <?php if ($error !== ''): ?><p class="notice notice--error" role="alert"><?= h($error) ?></p><?php endif; ?>
  <?php if ($invite): ?><p>Invitation sent to <strong><?= h($invite['email']) ?></strong>. Choose a password with at least 12 characters.</p>
  <form method="post" action="<?= h(site_url('officer-invite.php')) ?>" autocomplete="on"><?= csrf_field() ?><input type="hidden" name="token" value="<?= h($token) ?>">
    <label class="field"><span>Password</span><input type="password" name="password" minlength="12" maxlength="200" autocomplete="new-password" required></label>
    <label class="field"><span>Confirm password</span><input type="password" name="password_confirm" minlength="12" maxlength="200" autocomplete="new-password" required></label>
    <button class="btn btn--primary" type="submit">Save password</button>
  </form><?php endif; ?>
</div></div></section>
<?php require __DIR__ . '/includes/footer.php'; ?>
