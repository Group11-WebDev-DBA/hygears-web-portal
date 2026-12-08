<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/includes/app.php';
require_once dirname(__DIR__) . '/includes/admin/roles.php';
require_once dirname(__DIR__) . '/includes/admin/requests.php';
require_once dirname(__DIR__) . '/includes/admin/applications.php';
require_once dirname(__DIR__) . '/includes/admin/inventory.php';
require_once dirname(__DIR__) . '/includes/admin/posts.php';
require_once dirname(__DIR__) . '/includes/admin/recruitment.php';
require_once dirname(__DIR__) . '/includes/admin/attendance.php';
require_once dirname(__DIR__) . '/includes/admin/password.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') { http_response_code(405); header('Allow: POST'); exit('Method not allowed.'); }
$officer = require_officer(true);
require_csrf();
$action = (string)($_POST['action'] ?? '');
$returnTo = (string)($_POST['_return'] ?? site_url('admin/index.php'));
$uploadedPath = null;

try {
  $db = app_db();
  match ($action) {
    'member_role_change'      => handle_member_role_change($db, $officer, $_POST),
    'member_invite_resend'    => handle_member_invite_resend($db, $officer, $_POST),
    'request_decision'        => handle_request_decision($db, $officer, $_POST),
    'request_pickup'          => handle_request_pickup($db, $_POST),
    'request_return'          => handle_request_return($db, $_POST),
    'application_review'      => handle_application_review($db, $officer, $_POST),
    'category_save'           => handle_category_save($db, $_POST),
    'category_remove'         => handle_category_remove($db, $_POST),
    'stock_adjust'            => handle_stock_adjust($db, $officer, $_POST),
    'restock'                 => handle_restock($db, $_POST),
    'inventory_save'          => ($uploadedPath = handle_inventory_save($db, $_POST, $_FILES)),
    'inventory_deactivate'    => handle_inventory_deactivate($db, $_POST),
    'inventory_activate'      => handle_inventory_activate($db, $_POST),
    'inventory_remove'        => handle_inventory_remove($db, $_POST),
    'post_image_upload'       => (static function () use ($db): never {
                                    header('Content-Type: application/json; charset=utf-8');
                                    echo json_encode(handle_post_image_upload($_FILES));
                                    exit;
                                  })(),
    'post_save'               => ($uploadedPath = handle_post_save($db, $officer, $_POST, $_FILES)),
    'post_toggle'             => handle_post_toggle($db, $_POST),
    'recruitment_save'        => handle_recruitment_save($db, $officer, $_POST),
    'attendance_session_open' => handle_attendance_session_open($db, $officer, $_POST),
    'attendance_session_close'=> handle_attendance_session_close($db, $_POST),
    'attendance_sign_out'     => handle_attendance_sign_out($db, $_POST),
    'purpose_save'            => handle_purpose_save($db, $_POST),
    'purpose_remove'          => handle_purpose_remove($db, $_POST),
    'password_change'         => handle_password_change($db, $officer, $_POST),
    default                   => throw new InvalidArgumentException('Unknown officer action.'),
  };
} catch (Throwable $exception) {
  if (isset($db) && $db instanceof mysqli) $db->rollback();
  if ($uploadedPath) @unlink(dirname(__DIR__) . '/' . $uploadedPath);
  if ($action === 'post_image_upload') {
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(['error' => ($exception instanceof InvalidArgumentException || $exception instanceof DomainException) ? $exception->getMessage() : 'The image could not be saved.']);
    exit;
  }
  if ($exception instanceof InvalidArgumentException || $exception instanceof DomainException) {
    flash('error', $exception->getMessage());
  } elseif ($exception instanceof mysqli_sql_exception && $exception->getCode() === 1062) {
    flash('error', 'That record already exists. Check the name, email, or recruitment cycle.');
  } elseif ($exception instanceof mysqli_sql_exception && $exception->getCode() === 1451) {
    flash('error', 'This item cannot be permanently removed because request, restock, or adjustment history refers to it. Deactivate it to hide it while keeping its history.');
  } else {
    error_log('Hygears admin action error: ' . $exception->getMessage());
    flash('error', 'The change could not be saved. Please try again.');
  }
}
if (!str_starts_with($returnTo, site_url('admin/')) || str_contains($returnTo, "\r") || str_contains($returnTo, "\n")) $returnTo = site_url('admin/index.php');
redirect($returnTo);
