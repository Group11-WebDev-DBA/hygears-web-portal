<?php
require_once dirname(__DIR__) . '/includes/app.php';
$officer = require_officer();
$pageTitle = 'Attendance history';
$activePage = '';
$officerPage = 'attendance';
$db = app_db();

// ---------------------------------------------------------------------------
// Data queries
// ---------------------------------------------------------------------------

function fetch_purposes_with_usage(mysqli $db): array {
  return $db->query(
    'SELECT u.purpose_id, u.name,
            (SELECT COUNT(*) FROM attendance a WHERE a.purpose_id = u.purpose_id)
            + (SELECT COUNT(*) FROM attendance_session s WHERE s.purpose_id = u.purpose_id)
            + (SELECT COUNT(*) FROM item_request q WHERE q.purpose_id = u.purpose_id) AS usage_count
       FROM purpose u
      ORDER BY u.purpose_id'
  )->fetch_all(MYSQLI_ASSOC);
}

function fetch_active_session(mysqli $db): ?array {
  $row = $db->query(
    "SELECT s.session_id, s.event_title, s.purpose_id, u.name AS purpose_name, s.token, s.opens_at, s.closes_at, s.closed_at
       FROM attendance_session s
       JOIN purpose u ON u.purpose_id = s.purpose_id
      WHERE s.closed_at IS NULL AND s.closes_at >= NOW()
      ORDER BY s.created_at DESC, s.session_id DESC
      LIMIT 1"
  )->fetch_assoc();
  return $row ?: null;
}

function fetch_attendance_stats(mysqli $db): array {
  $stats = $db->query(
    "SELECT
       SUM(CASE WHEN DATE(time_in) = CURDATE() THEN 1 ELSE 0 END) AS today_count,
       SUM(CASE WHEN time_out IS NULL THEN 1 ELSE 0 END) AS in_room_count,
       COUNT(*) AS total_count
     FROM attendance"
  )->fetch_assoc();
  return [
    'today'   => (int)($stats['today_count'] ?? 0),
    'in_room' => (int)($stats['in_room_count'] ?? 0),
    'total'   => (int)($stats['total_count'] ?? 0),
  ];
}

function fetch_attendance_records(mysqli $db, string $search, int $purposeId, string $date, int $limit = 300): array {
  $stmt = $db->prepare(
    "SELECT a.attendance_id, p.first_name, p.last_name, p.student_id, u.name AS purpose_name,
            a.time_in, a.time_out, a.notes, s.event_title
       FROM attendance a
       JOIN person p ON p.person_id = a.person_id
       JOIN purpose u ON u.purpose_id = a.purpose_id
       LEFT JOIN attendance_session s ON s.session_id = a.session_id
      WHERE (? = '' OR p.first_name LIKE CONCAT('%', ?, '%') OR p.last_name LIKE CONCAT('%', ?, '%')
             OR CONCAT(p.first_name, ' ', p.last_name) LIKE CONCAT('%', ?, '%')
             OR COALESCE(p.student_id, '') LIKE CONCAT('%', ?, '%')
             OR COALESCE(a.notes, '') LIKE CONCAT('%', ?, '%')
             OR COALESCE(s.event_title, '') LIKE CONCAT('%', ?, '%'))
        AND (? = 0 OR a.purpose_id = ?)
        AND (? = '' OR DATE(a.time_in) = ?)
      ORDER BY a.time_in DESC, a.attendance_id DESC
      LIMIT " . (int)$limit
  );
  $stmt->bind_param(
    'sssssssiiss',
    $search, $search, $search, $search, $search, $search, $search,
    $purposeId, $purposeId,
    $date, $date
  );
  $stmt->execute();
  $rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
  $stmt->close();
  return $rows;
}

$purposes = fetch_purposes_with_usage($db);
$activeSession = fetch_active_session($db);
$statsData = fetch_attendance_stats($db);
$todayCount = $statsData['today'];
$inRoomCount = $statsData['in_room'];
$totalCount = $statsData['total'];

$sessionStatusLabel = 'Closed';
$activeSessionState = 'closed';
if ($activeSession) {
  $nowTs = time();
  $opensTs = strtotime($activeSession['opens_at']);
  $closesTs = strtotime($activeSession['closes_at']);
  if ($nowTs < $opensTs) {
    $sessionStatusLabel = 'Scheduled';
    $activeSessionState = 'scheduled';
  } elseif ($nowTs <= $closesTs) {
    $sessionStatusLabel = 'Open';
    $activeSessionState = 'open';
  }
}

$checkInUrl = '';
if ($activeSession) {
  global $APP_PUBLIC_URL;
  $baseUrl = rtrim((string)($APP_PUBLIC_URL ?? ''), '/');
  if ($baseUrl !== '') {
    $checkInUrl = $baseUrl . '/attendance.php?t=' . $activeSession['token'];
  } else {
    $scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
    $host = (string)($_SERVER['HTTP_HOST'] ?? 'localhost');
    $checkInUrl = $scheme . '://' . $host . site_url('attendance.php?t=' . $activeSession['token']);
  }
}

$search = trim((string)($_GET['q'] ?? ''));
$purposeFilter = filter_var($_GET['purpose_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) ?: 0;
$dateFilterRaw = trim((string)($_GET['date'] ?? ''));
$dateFilter = valid_date($dateFilterRaw) ? $dateFilterRaw : '';
$hasFilters = $search !== '' || $purposeFilter > 0 || $dateFilter !== '';
$records = fetch_attendance_records($db, $search, $purposeFilter, $dateFilter);

require dirname(__DIR__) . '/includes/header.php';
?>
<section class="page-head" aria-labelledby="page-h">
  <div class="wrap">
    <div class="panel-head">
      <div>
        <h1 id="page-h">Attendance history</h1>
        <p class="t-lead">Review clubroom check-ins and open a timed QR code session so members can mark their attendance for the day.</p>
      </div>
      <button class="btn btn--primary" type="button" id="toggle-qr-btn" aria-expanded="false" aria-controls="qr-panel">Generate QR</button>
    </div>
  </div>
</section>

<section class="block" aria-labelledby="stats-h">
  <div class="wrap">
    <?= flash_markup() ?>
    <h2 id="stats-h" class="visually-hidden">Attendance summary</h2>
    <div class="stat-grid" id="att-stats">
      <div class="stat-card"><strong><?= $todayCount ?></strong>Check-ins today</div>
      <div class="stat-card"><strong><?= h($sessionStatusLabel) ?></strong>QR session</div>
      <div class="stat-card"><strong><?= $inRoomCount ?></strong>Currently in clubroom</div>
      <div class="stat-card"><strong><?= $totalCount ?></strong>Total records</div>
    </div>
    <p class="notice notice--success" id="att-status" role="status" hidden></p>

    <?php if ($activeSession): ?>
    <section class="form-card stack-4" id="active-qr-card" aria-labelledby="active-qr-h"
             data-qr-url="<?= h($checkInUrl) ?>"
             data-opens-at="<?= h(date('c', strtotime($activeSession['opens_at']))) ?>"
             data-closes-at="<?= h(date('c', strtotime($activeSession['closes_at']))) ?>">
      <div class="panel-head">
        <h2 id="active-qr-h" class="h3-size"><?= $activeSessionState === 'open' ? 'Active attendance session' : 'Scheduled attendance session' ?></h2>
      </div>
      <div class="qr-layout">
        <div class="qr-box" id="qr-svg-wrap" role="img" aria-label="Scannable attendance QR code"></div>
        <div class="qr-meta">
          <div>
            <p class="t-label">Event &amp; purpose</p>
            <p><strong><?= h($activeSession['event_title']) ?></strong> &middot; <span class="muted"><?= h($activeSession['purpose_name']) ?></span></p>
          </div>
          <div>
            <p class="t-label">Event duration</p>
            <p><?= h(date('M j, g:i A', strtotime($activeSession['opens_at']))) ?> &mdash; <?= h(date('M j, g:i A', strtotime($activeSession['closes_at']))) ?></p>
            <p class="t-small muted" id="qr-countdown"></p>
          </div>
          <div class="btn-row">
            <button class="btn btn--primary btn--sm" type="button" id="display-qr-btn">Display QR</button>
            <button class="btn btn--secondary btn--sm" type="button" id="print-qr-btn">Print QR</button>
            <button class="btn btn--secondary btn--sm" type="button" id="copy-qr-btn">Copy check-in link</button>
            <form method="post" action="<?= h(site_url('backend/admin.php')) ?>" data-confirm="Close this QR attendance session early?">
              <?= csrf_field() ?>
              <input type="hidden" name="action" value="attendance_session_close">
              <input type="hidden" name="_return" value="<?= h(site_url('admin/attendance.php')) ?>">
              <input type="hidden" name="session_id" value="<?= (int)$activeSession['session_id'] ?>">
              <button class="btn btn--secondary btn--sm" type="submit">Close session early</button>
            </form>
          </div>
        </div>
      </div>
    </section>

    <dialog class="qr-dialog stack-4" id="qr-dialog" aria-labelledby="qr-dialog-h">
      <h2 id="qr-dialog-h" class="h3-size"><?= h($activeSession['event_title']) ?></h2>
      <p class="t-small muted" id="qr-dialog-meta"><?= h($activeSession['purpose_name']) ?> &middot; <?= h(date('M j, g:i A', strtotime($activeSession['opens_at']))) ?> &mdash; <?= h(date('M j, g:i A', strtotime($activeSession['closes_at']))) ?></p>
      <div id="qr-dialog-svg" role="img" aria-label="Full-size scannable attendance QR code"></div>
      <div class="btn-row" style="justify-content:center;">
        <button class="btn btn--secondary btn--sm" type="button" id="close-dialog-btn">Close display</button>
      </div>
    </dialog>
    <?php endif; ?>

    <section class="mt-5" id="qr-panel" hidden aria-labelledby="qr-form-h">
      <form class="form form-card" id="qr-form" method="post" action="<?= h(site_url('backend/admin.php')) ?>" novalidate>
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="attendance_session_open">
        <input type="hidden" name="_return" value="<?= h(site_url('admin/attendance.php')) ?>">
        <div class="panel-head">
          <h2 id="qr-form-h" class="h3-size">Open QR attendance session</h2>
        </div>
        <p class="t-small muted">Members in the clubroom scan the generated QR code during this window to record their attendance for the day.</p>
        <div class="form-grid">
          <div class="field">
            <label for="qr-title">Event or session label</label>
            <span class="hint" id="qr-title-hint">Shown on the QR display and attendance log.</span>
            <input id="qr-title" name="event_title" maxlength="80" required placeholder="e.g. General Assembly or Build Session" aria-describedby="qr-title-hint qr-title-err">
            <p class="field__error" id="qr-title-err" hidden>Enter an event or session label.</p>
          </div>
          <div class="field">
            <label for="qr-purpose">Purpose</label>
            <span class="hint" id="qr-purpose-hint">Matches the database purpose lookup values.</span>
            <select id="qr-purpose" name="purpose_id" required aria-describedby="qr-purpose-hint qr-purpose-err">
              <option value="">Choose a purpose</option>
              <?php foreach ($purposes as $purpose): ?>
                <option value="<?= (int)$purpose['purpose_id'] ?>"><?= h($purpose['name']) ?></option>
              <?php endforeach; ?>
            </select>
            <p class="field__error" id="qr-purpose-err" hidden>Choose a purpose.</p>
          </div>
          <div class="field">
            <label for="qr-opens">Opens</label>
            <span class="hint" id="qr-opens-hint">QR starts accepting scans at this time.</span>
            <input id="qr-opens" name="opens_at" type="datetime-local" required aria-describedby="qr-opens-hint qr-opens-err">
            <p class="field__error" id="qr-opens-err" hidden>Choose when the QR opens.</p>
          </div>
          <div class="field">
            <label for="qr-closes">Closes</label>
            <span class="hint" id="qr-closes-hint">QR stops accepting scans after this time.</span>
            <input id="qr-closes" name="closes_at" type="datetime-local" required aria-describedby="qr-closes-hint qr-closes-err">
            <p class="field__error" id="qr-closes-err" hidden>Closing time must be later than opening time.</p>
          </div>
        </div>
        <div class="btn-row">
          <button class="btn btn--primary" type="submit">Open session &amp; generate QR</button>
          <button class="btn btn--secondary" type="button" id="cancel-qr-btn">Cancel</button>
        </div>
      </form>
    </section>

    <section class="dash-part" aria-labelledby="history-h">
      <details class="admin-section mb-4">
        <summary class="btn btn--secondary">Manage purposes</summary>
        <div class="form-card stack-4 mt-3">
          <form class="form inline-category-form" method="post" action="<?= h(site_url('backend/admin.php')) ?>">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="purpose_save">
            <input type="hidden" name="_return" value="<?= h(site_url('admin/attendance.php')) ?>">
            <div class="field">
              <label for="purpose_name">New purpose name</label>
              <input id="purpose_name" name="purpose_name" maxlength="50" required placeholder="e.g. Competition prep">
            </div>
            <button class="btn btn--primary" type="submit">Save purpose</button>
          </form>
          <?php if ($purposes): ?>
            <ul class="manage-list" aria-label="Existing purposes">
              <?php foreach ($purposes as $purpose): $used = (int)$purpose['usage_count']; ?>
                <li class="manage-list__item">
                  <span><strong><?= h($purpose['name']) ?></strong> <span class="t-small muted">(<?= $used ?> record<?= $used === 1 ? '' : 's' ?>)</span></span>
                  <?php if ($used === 0): ?>
                    <form method="post" action="<?= h(site_url('backend/admin.php')) ?>" data-confirm="Remove purpose <?= h($purpose['name']) ?>?">
                      <?= csrf_field() ?>
                      <input type="hidden" name="action" value="purpose_remove">
                      <input type="hidden" name="_return" value="<?= h(site_url('admin/attendance.php')) ?>">
                      <input type="hidden" name="purpose_id" value="<?= (int)$purpose['purpose_id'] ?>">
                      <button class="btn btn--secondary btn--sm" type="submit">Remove</button>
                    </form>
                  <?php else: ?>
                    <span class="t-small muted">In use</span>
                  <?php endif; ?>
                </li>
              <?php endforeach; ?>
            </ul>
          <?php endif; ?>
        </div>
      </details>

      <div class="panel-head">
        <h2 id="history-h">Attendance log</h2>
        <div class="btn-row">
          <p class="t-small muted">Showing <?= count($records) ?> of <?= $totalCount ?> record<?= $totalCount === 1 ? '' : 's' ?></p>
          <?php if ($hasFilters): ?>
            <a class="btn btn--secondary btn--sm" href="<?= h(site_url('admin/attendance.php')) ?>">Clear filters</a>
          <?php endif; ?>
        </div>
      </div>

      <form class="filters mt-3" method="get" action="<?= h(site_url('admin/attendance.php')) ?>" role="search" aria-label="Filter attendance history">
        <div class="field">
          <label for="f-search">Search member</label>
          <input id="f-search" name="q" type="search" value="<?= h($search) ?>" placeholder="Name, student number, or event">
        </div>
        <div class="field">
          <label for="f-purpose">Purpose</label>
          <select id="f-purpose" name="purpose_id">
            <option value="">All purposes</option>
            <?php foreach ($purposes as $purpose): ?>
              <option value="<?= (int)$purpose['purpose_id'] ?>"<?= $purposeFilter === (int)$purpose['purpose_id'] ? ' selected' : '' ?>><?= h($purpose['name']) ?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <div class="field field--type">
          <label for="f-date">Date</label>
          <input id="f-date" name="date" type="date" value="<?= h($dateFilter) ?>">
        </div>
        <div class="btn-row">
          <button class="btn btn--secondary" type="submit">Filter</button>
        </div>
      </form>

      <?php if (!$records): ?>
        <p class="empty-state mt-3"><?= $hasFilters ? 'No attendance records match your filters.' : 'No attendance records have been recorded yet.' ?></p>
      <?php else: ?>
      <div class="table-wrap mt-3">
        <table class="data-table table-stack">
          <thead>
            <tr>
              <th>Member</th>
              <th>Purpose</th>
              <th>Time in</th>
              <th>Time out</th>
              <th>Event / Notes</th>
            </tr>
          </thead>
          <tbody>
              <?php foreach ($records as $row): ?>
                <?php
                  $fullName = trim($row['first_name'] . ' ' . $row['last_name']);
                  $eventOrNote = $row['event_title'] ?: ($row['notes'] ?: '—');
                  if ($row['event_title'] && $row['notes'] && $row['notes'] !== $row['event_title']) {
                    $eventOrNote = $row['event_title'] . ' — ' . $row['notes'];
                  }
                ?>
                <tr>
                  <td data-label="Member">
                    <strong><?= h($fullName) ?></strong>
                    <?php if (!empty($row['student_id'])): ?>
                      <br><span class="t-small muted mono"><?= h($row['student_id']) ?></span>
                    <?php endif; ?>
                  </td>
                  <td data-label="Purpose"><?= h($row['purpose_name']) ?></td>
                  <td data-label="Time in" class="nowrap"><?= h(date('M j, g:i A', strtotime($row['time_in']))) ?></td>
                  <td data-label="Time out" class="nowrap">
                    <?php if ($row['time_out']): ?>
                      <?= h(date('M j, g:i A', strtotime($row['time_out']))) ?>
                    <?php else: ?>
                      <div class="inline-form">
                        <span class="muted">Signed in</span>
                        <form method="post" action="<?= h(site_url('backend/admin.php')) ?>">
                          <?= csrf_field() ?>
                          <input type="hidden" name="action" value="attendance_sign_out">
                          <input type="hidden" name="_return" value="<?= h(site_url('admin/attendance.php')) ?>">
                          <input type="hidden" name="attendance_id" value="<?= (int)$row['attendance_id'] ?>">
                          <button class="btn btn--secondary btn--sm" type="submit">Sign out</button>
                        </form>
                      </div>
                    <?php endif; ?>
                  </td>
                  <td data-label="Event / Notes"><?= h($eventOrNote) ?></td>
                </tr>
              <?php endforeach; ?>
          </tbody>
        </table>
      </div>
      <?php endif; ?>
    </section>
  </div>
</section>
<script src="<?= h(site_url('assets/js/attendance-qr.js?v=' . filemtime(dirname(__DIR__) . '/assets/js/attendance-qr.js'))) ?>" defer></script>
<?php require dirname(__DIR__) . '/includes/footer.php'; ?>
