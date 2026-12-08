<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/includes/app.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') { http_response_code(405); header('Allow: POST'); exit('Method not allowed.'); }
require_csrf();
$action = (string)($_POST['action'] ?? '');

// ---------------------------------------------------------------------------
// Throttle helpers — operate on the session array by reference
// ---------------------------------------------------------------------------

/**
 * Returns true if the current session is currently blocked from logging in.
 * Also resets the failure window when the window period has elapsed.
 */
function is_login_blocked(array &$session, int $window): bool {
  if (isset($session['login_block_until']) && time() < (int)$session['login_block_until']) {
    return true;
  }
  if (empty($session['login_window']) || time() - (int)$session['login_window'] > $window) {
    $session['login_window'] = time();
    $session['login_failures'] = 0;
  }
  return false;
}

/**
 * Records a login failure. Sets the block timestamp when the failure threshold is reached.
 */
function record_login_failure(array &$session, int $threshold, int $blockSeconds): void {
  $session['login_failures'] = (int)($session['login_failures'] ?? 0) + 1;
  if ($session['login_failures'] >= $threshold) {
    $session['login_block_until'] = time() + $blockSeconds;
  }
}

// ---------------------------------------------------------------------------
// Dispatcher
// ---------------------------------------------------------------------------

if ($action === 'logout') {
  $_SESSION = [];
  if (ini_get('session.use_cookies')) {
    $params = session_get_cookie_params();
    setcookie(session_name(), '', time() - 42000, $params['path'], $params['domain'], $params['secure'], $params['httponly']);
  }
  session_destroy();
  redirect(site_url('admin/login.php?logged_out=1'));
}

if ($action !== 'login') { http_response_code(400); exit('Unknown action.'); }

$email = strtolower(trim((string)($_POST['email'] ?? '')));
$password = (string)($_POST['password'] ?? '');
$window = 600; // seconds — both the failure-window and the block duration

if (is_login_blocked($_SESSION, $window)) {
  flash('error', 'Too many attempts. Wait a few minutes and try again.');
  redirect(site_url('admin/login.php'));
}

$stmt = app_db()->prepare('SELECT oa.person_id,oa.password_hash FROM officer_account oa JOIN member m ON m.person_id=oa.person_id JOIN role r ON r.role_id=m.role_id WHERE LOWER(oa.email)=? AND oa.is_active=1 AND m.is_active=1 AND r.can_approve=1 LIMIT 1');
$stmt->bind_param('s', $email); $stmt->execute(); $account = $stmt->get_result()->fetch_assoc(); $stmt->close();

if (!$account || !password_verify($password, $account['password_hash'])) {
  record_login_failure($_SESSION, 8, 600);
  flash('error', 'Email or password was not recognized.');
  redirect(site_url('admin/login.php'));
}

session_regenerate_id(true);
unset($_SESSION['login_failures'], $_SESSION['login_window'], $_SESSION['login_block_until']);
$_SESSION['officer_person_id'] = (int)$account['person_id'];
$_SESSION['csrf_token'] = bin2hex(random_bytes(32));
redirect(site_url('admin/index.php'));
