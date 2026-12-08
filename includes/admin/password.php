<?php
declare(strict_types=1);

/**
 * Handle password_change action.
 * Verifies the current password, hashes the new one, updates the account.
 * Regenerates the session ID on success as a security measure.
 */
function handle_password_change(mysqli $db, array $officer, array $post): void {
  $currentPassword = (string)($post['current_password'] ?? '');
  $newPassword = (string)($post['new_password'] ?? '');
  $confirmPassword = (string)($post['confirm_password'] ?? '');

  if ($currentPassword === '') throw new InvalidArgumentException('Enter your current password.');
  if (strlen($newPassword) < 12 || strlen($newPassword) > 200) throw new InvalidArgumentException('Choose a new password that is at least 12 characters long.');
  if (!hash_equals($newPassword, $confirmPassword)) throw new InvalidArgumentException('The new passwords do not match.');

  $personId = (int)$officer['person_id'];
  $stmt = $db->prepare('SELECT password_hash FROM officer_account WHERE person_id=? AND is_active=1 LIMIT 1');
  $stmt->bind_param('i', $personId); $stmt->execute(); $account = $stmt->get_result()->fetch_assoc(); $stmt->close();
  if (!$account || !password_verify($currentPassword, $account['password_hash'])) {
    throw new DomainException('Your current password is incorrect.');
  }

  $newHash = password_hash($newPassword, PASSWORD_DEFAULT);
  if ($newHash === false) throw new RuntimeException('Password update failed.');
  $stmt = $db->prepare('UPDATE officer_account SET password_hash=? WHERE person_id=?');
  $stmt->bind_param('si', $newHash, $personId); $stmt->execute(); $stmt->close();

  session_regenerate_id(true);
  flash('success', 'Your password has been updated.');
}
