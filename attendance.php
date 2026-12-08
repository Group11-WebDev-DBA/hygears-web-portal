<?php
declare(strict_types=1);
require_once __DIR__ . '/includes/app.php';

// ---------------------------------------------------------------------------
// Data query
// ---------------------------------------------------------------------------

function fetch_session_by_token(mysqli $db, string $token): ?array {
  $stmt = $db->prepare(
    'SELECT s.session_id, s.event_title, u.name AS purpose_name, s.opens_at, s.closes_at, s.closed_at
       FROM attendance_session s
       JOIN purpose u ON u.purpose_id = s.purpose_id
      WHERE s.token = ?
      LIMIT 1'
  );
  $stmt->bind_param('s', $token);
  $stmt->execute();
  $row = $stmt->get_result()->fetch_assoc();
  $stmt->close();
  return $row ?: null;
}

$pageTitle = 'Attendance check-in';
$activePage = '';
$token = strtolower(trim((string)($_GET['t'] ?? '')));
$old = pull_form_input('attendance');
$session = null;
$sessionState = 'missing';

if (preg_match('/^[a-f0-9]{32}$/', $token)) {
  $session = fetch_session_by_token(app_db(), $token);
  if ($session) {
    $now = new DateTimeImmutable('now');
    if ($session['closed_at'] !== null) {
      $sessionState = 'closed';
    } elseif ($now < new DateTimeImmutable($session['opens_at'])) {
      $sessionState = 'scheduled';
    } elseif ($now > new DateTimeImmutable($session['closes_at'])) {
      $sessionState = 'expired';
    } else {
      $sessionState = 'open';
    }
  } else {
    $sessionState = 'invalid';
  }
} elseif ($token !== '') {
  $sessionState = 'invalid';
}

require __DIR__ . '/includes/header.php';
?>
<section class="page-head">
  <div class="wrap">
    <p class="t-label">Clubroom attendance</p>
    <h1>Mark my attendance</h1>
    <p class="t-lead">Check in to an active Hygears session using your student number and registered member email.</p>
  </div>
</section>

<section class="block">
  <div class="wrap">
    <div class="span-7">
      <?= flash_markup() ?>

      <?php if ($sessionState === 'open' && $session): ?>
        <form class="form form-card stack-form" method="post" action="<?= h(site_url('backend/public.php')) ?>">
          <?= csrf_field() ?>
          <input type="hidden" name="action" value="attendance_checkin">
          <input type="hidden" name="token" value="<?= h($token) ?>">
          <h2 class="h3-size"><?= h($session['event_title']) ?></h2>
          <p class="t-small muted"><?= h($session['purpose_name']) ?> &middot; Open until <?= h(date('M j, g:i A', strtotime($session['closes_at']))) ?></p>
          <div class="form-grid">
            <div class="field">
              <label for="student_number">Student number</label>
              <span class="hint">Format: 2023-00001-MN-0</span>
              <input id="student_number" name="student_number" maxlength="20" required value="<?= h($old['student_number'] ?? '') ?>" placeholder="2023-00001-MN-0">
            </div>
            <div class="field">
              <label for="email">Member email</label>
              <span class="hint">Must match your active member record.</span>
              <input id="email" name="email" type="email" maxlength="100" required value="<?= h($old['email'] ?? '') ?>" placeholder="member@example.com">
            </div>
          </div>
          <div class="field">
            <label for="notes">Notes (optional)</label>
            <input id="notes" name="notes" maxlength="255" value="<?= h($old['notes'] ?? '') ?>" placeholder="Optional project or activity note">
          </div>
          <div class="btn-row">
            <button class="btn btn--primary" type="submit">Record my attendance</button>
          </div>
        </form>
      <?php elseif ($sessionState === 'scheduled' && $session): ?>
        <div class="empty-state">
          <p><strong><?= h($session['event_title']) ?></strong> has not opened yet. Check-ins open at <?= h(date('M j, g:i A', strtotime($session['opens_at']))) ?>.</p>
        </div>
      <?php elseif ($sessionState === 'closed' && $session): ?>
        <div class="empty-state">
          <p>The attendance session for <strong><?= h($session['event_title']) ?></strong> has been closed by an officer.</p>
        </div>
      <?php elseif ($sessionState === 'expired' && $session): ?>
        <div class="empty-state">
          <p>The attendance window for <strong><?= h($session['event_title']) ?></strong> ended at <?= h(date('M j, g:i A', strtotime($session['closes_at']))) ?>.</p>
        </div>
      <?php elseif ($sessionState === 'invalid'): ?>
        <div class="empty-state">
          <p>This attendance QR link is invalid or expired. Ask an officer in the clubroom for the current QR code.</p>
        </div>
      <?php else: ?>
        <div class="empty-state">
          <p>Scan the attendance QR code displayed in the clubroom to check in to the current session.</p>
          <p class="mt-3"><a class="btn btn--secondary btn--sm" href="<?= h(site_url('index.php')) ?>">Back to home</a></p>
        </div>
      <?php endif; ?>
    </div>
  </div>
</section>
<?php require __DIR__ . '/includes/footer.php'; ?>
