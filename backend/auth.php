<?php
require_once dirname(__DIR__) . '/includes/app.php';
if ($_SERVER['REQUEST_METHOD'] !== 'POST') { http_response_code(405); header('Allow: POST'); exit('Method not allowed.'); }
require_csrf();
$action = (string)($_POST['action'] ?? '');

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
$window = 600;
if (isset($_SESSION['login_block_until']) && time() < (int)$_SESSION['login_block_until']) {
  flash('error', 'Too many attempts. Wait a few minutes and try again.');
  redirect(site_url('admin/login.php'));
}
if (empty($_SESSION['login_window']) || time() - (int)$_SESSION['login_window'] > $window) {
  $_SESSION['login_window'] = time(); $_SESSION['login_failures'] = 0;
}

$stmt = app_db()->prepare('SELECT oa.person_id,oa.password_hash FROM officer_account oa JOIN member m ON m.person_id=oa.person_id JOIN role r ON r.role_id=m.role_id WHERE LOWER(oa.email)=? AND oa.is_active=1 AND m.is_active=1 AND r.can_approve=1 LIMIT 1');
$stmt->bind_param('s', $email); $stmt->execute(); $account = $stmt->get_result()->fetch_assoc(); $stmt->close();
if (!$account || !password_verify($password, $account['password_hash'])) {
  $_SESSION['login_failures'] = (int)($_SESSION['login_failures'] ?? 0) + 1;
  if ($_SESSION['login_failures'] >= 8) $_SESSION['login_block_until'] = time() + 600;
  flash('error', 'Email or password was not recognized.');
  redirect(site_url('admin/login.php'));
}
session_regenerate_id(true);
unset($_SESSION['login_failures'], $_SESSION['login_window'], $_SESSION['login_block_until']);
$_SESSION['officer_person_id'] = (int)$account['person_id'];
$_SESSION['csrf_token'] = bin2hex(random_bytes(32));
redirect(site_url('admin/index.php'));
