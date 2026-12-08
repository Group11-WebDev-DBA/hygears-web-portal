<?php
declare(strict_types=1);

/**
 * Handle recruitment_save action.
 * Upserts the singleton recruitment_settings row (settings_id=1).
 */
function handle_recruitment_save(mysqli $db, array $officer, array $post): void {
  $cycle = trim((string)($post['cycle_key'] ?? ''));
  if (mb_strlen($cycle, 'UTF-8') > 40) throw new InvalidArgumentException('One of the form fields is too long.');
  $displayName = trim((string)($post['display_name'] ?? ''));
  if (mb_strlen($displayName, 'UTF-8') > 80) throw new InvalidArgumentException('One of the form fields is too long.');
  $opens = trim((string)($post['opens_at'] ?? ''));
  if (mb_strlen($opens, 'UTF-8') > 16) throw new InvalidArgumentException('One of the form fields is too long.');
  $closes = trim((string)($post['closes_at'] ?? ''));
  if (mb_strlen($closes, 'UTF-8') > 16) throw new InvalidArgumentException('One of the form fields is too long.');
  $enabled = isset($post['is_enabled']) ? 1 : 0;

  $openDate = DateTimeImmutable::createFromFormat('!Y-m-d\TH:i', $opens); $openErrors = DateTimeImmutable::getLastErrors();
  $closeDate = DateTimeImmutable::createFromFormat('!Y-m-d\TH:i', $closes); $closeErrors = DateTimeImmutable::getLastErrors();
  $openValid = $openDate && $openDate->format('Y-m-d\TH:i') === $opens && (!$openErrors || ($openErrors['warning_count'] === 0 && $openErrors['error_count'] === 0));
  $closeValid = $closeDate && $closeDate->format('Y-m-d\TH:i') === $closes && (!$closeErrors || ($closeErrors['warning_count'] === 0 && $closeErrors['error_count'] === 0));
  if (!preg_match('/^[A-Za-z0-9_-]{1,40}$/', $cycle) || $displayName === '' || !$openValid || !$closeValid || $closeDate <= $openDate) {
    throw new InvalidArgumentException('Enter a cycle key and a valid opening and closing date.');
  }

  $personId = (int)$officer['person_id'];
  $openSql = $openDate->format('Y-m-d H:i:s');
  $closeSql = $closeDate->format('Y-m-d H:i:s');
  $stmt = $db->prepare('INSERT INTO recruitment_settings (settings_id,cycle_key,display_name,opens_at,closes_at,is_enabled,updated_by) VALUES (1,?,?,?,?,?,?) ON DUPLICATE KEY UPDATE cycle_key=VALUES(cycle_key),display_name=VALUES(display_name),opens_at=VALUES(opens_at),closes_at=VALUES(closes_at),is_enabled=VALUES(is_enabled),updated_by=VALUES(updated_by)');
  $stmt->bind_param('ssssii', $cycle, $displayName, $openSql, $closeSql, $enabled, $personId); $stmt->execute(); $stmt->close();
  flash('success', 'Recruitment settings saved.');
}
