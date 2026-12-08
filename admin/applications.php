<?php
require_once dirname(__DIR__) . '/includes/app.php';
$officer = require_officer();
$pageTitle = 'Applications';
$activePage = '';
$officerPage = 'applications';
$db = app_db();

// ---------------------------------------------------------------------------
// Data queries
// ---------------------------------------------------------------------------

function fetch_applications(mysqli $db, string $status = ''): array {
  $stmt = $db->prepare(
    'SELECT application_id,student_id,full_name,applicant_first_name,applicant_last_name,email,
            contact_number,facebook_url,member_person_id,course,year_section,preferred_committee,
            reason,recruitment_cycle,status,submitted_at
       FROM application
      WHERE (? = \'\' OR status = ?)
      ORDER BY submitted_at DESC'
  );
  $stmt->bind_param('ss', $status, $status);
  $stmt->execute();
  $rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
  $stmt->close();
  return $rows;
}

$statusFilter = trim((string)($_GET['status'] ?? 'new'));
if (!in_array($statusFilter, ['new', 'reviewing', 'accepted', 'rejected', 'all'], true)) $statusFilter = 'new';
$queryStatus = $statusFilter === 'all' ? '' : $statusFilter;
$applications = fetch_applications($db, $queryStatus);

require dirname(__DIR__) . '/includes/header.php';
?>
<section class="page-head"><div class="wrap"><h1>Membership applications</h1><p class="t-lead">Accepting creates or links an active Member record. Phone and Facebook details are optional.</p></div></section>
<section class="block"><div class="wrap">
  <?= flash_markup() ?>
  <form class="filters--news" method="get"><div class="field"><label for="status-filter">Status</label><select id="status-filter" name="status"><option value="new"<?= $statusFilter === 'new' ? ' selected' : '' ?>>New</option><option value="reviewing"<?= $statusFilter === 'reviewing' ? ' selected' : '' ?>>Reviewing</option><option value="accepted"<?= $statusFilter === 'accepted' ? ' selected' : '' ?>>Accepted</option><option value="rejected"<?= $statusFilter === 'rejected' ? ' selected' : '' ?>>Declined</option><option value="all"<?= $statusFilter === 'all' ? ' selected' : '' ?>>All</option></select></div><button class="btn btn--secondary" type="submit">Filter</button></form>
  <?php if (!$applications): ?>
    <p class="empty-state">No applications match this filter.</p>
  <?php else: ?>
    <div class="table-wrap"><table class="data-table table-stack"><thead><tr><th>Applicant</th><th>Course / section</th><th>Committee</th><th>Reason</th><th>Cycle / status</th><th>Update</th></tr></thead><tbody>
    <?php foreach ($applications as $application):
      $suggestedFirst = (string)($application['applicant_first_name'] ?? '');
      $suggestedLast = (string)($application['applicant_last_name'] ?? '');
      if ($suggestedFirst === '' || $suggestedLast === '') {
        $nameParts = preg_split('/\s+/u', trim((string)$application['full_name']), 2, PREG_SPLIT_NO_EMPTY);
        $suggestedFirst = $suggestedFirst !== '' ? $suggestedFirst : (string)($nameParts[0] ?? '');
        $suggestedLast = $suggestedLast !== '' ? $suggestedLast : (string)($nameParts[1] ?? '');
      }
      $facebookUrl = (string)($application['facebook_url'] ?? '');
      $facebookParts = $facebookUrl !== '' ? parse_url($facebookUrl) : false;
      $facebookHost = strtolower((string)($facebookParts['host'] ?? ''));
      $safeFacebookUrl = $facebookParts && strtolower((string)($facebookParts['scheme'] ?? '')) === 'https' && in_array($facebookHost, ['facebook.com', 'www.facebook.com', 'm.facebook.com'], true) ? $facebookUrl : '';
    ?>
      <tr>
        <td data-label="Applicant"><strong><?= h($application['full_name']) ?></strong><br><?= h($application['student_id']) ?><br><a href="mailto:<?= h($application['email']) ?>"><?= h($application['email']) ?></a><?php if ($safeFacebookUrl !== ''): ?><br><a href="<?= h($safeFacebookUrl) ?>" target="_blank" rel="noopener noreferrer">Facebook profile</a><?php endif; ?><br>Phone: <?= h($application['contact_number'] ?? 'not provided') ?><br><span class="t-small muted">Submitted <?= h(date('j M Y', strtotime($application['submitted_at']))) ?></span></td>
        <td data-label="Course / section"><?= h($application['course']) ?> · <?= h($application['year_section']) ?></td>
        <td data-label="Committee"><?= h($application['preferred_committee']) ?></td>
        <td data-label="Reason"><?= nl2br(h($application['reason'])) ?></td>
        <td data-label="Cycle / status"><?= h($application['recruitment_cycle']) ?><br><strong><?= h(ucfirst($application['status'])) ?></strong><?php if ($application['member_person_id'] !== null): ?><br><span class="t-small">Member record added</span><?php elseif ($application['status'] === 'accepted'): ?><br><span class="t-small">Member record still needed</span><?php endif; ?></td>
        <td><form class="inline-form application-review-form" method="post" action="<?= h(site_url('backend/admin.php')) ?>">
          <?= csrf_field() ?>
          <input type="hidden" name="_return" value="<?= h(site_url('admin/applications.php?status=' . rawurlencode($statusFilter))) ?>">
          <input type="hidden" name="action" value="application_review">
          <input type="hidden" name="application_id" value="<?= (int)$application['application_id'] ?>">
          <label for="app-first-<?= (int)$application['application_id'] ?>">First name</label><input id="app-first-<?= (int)$application['application_id'] ?>" name="applicant_first_name" maxlength="50" value="<?= h($suggestedFirst) ?>">
          <label for="app-last-<?= (int)$application['application_id'] ?>">Last name</label><input id="app-last-<?= (int)$application['application_id'] ?>" name="applicant_last_name" maxlength="50" value="<?= h($suggestedLast) ?>">
          <label for="app-phone-<?= (int)$application['application_id'] ?>">Contact number <span class="muted">(optional)</span></label><input id="app-phone-<?= (int)$application['application_id'] ?>" name="contact_number" type="tel" maxlength="20" pattern="[0-9+(). -]{7,20}" value="<?= h($application['contact_number'] ?? '') ?>">
          <label for="app-status-<?= (int)$application['application_id'] ?>">Decision</label><select id="app-status-<?= (int)$application['application_id'] ?>" name="status" required><?php if ($application['member_person_id'] !== null): ?><option value="accepted" selected>Accepted</option><?php else: ?><option value="reviewing"<?= $application['status'] === 'reviewing' ? ' selected' : '' ?>>Reviewing</option><option value="accepted"<?= $application['status'] === 'accepted' ? ' selected' : '' ?>>Accept</option><option value="rejected"<?= $application['status'] === 'rejected' ? ' selected' : '' ?>>Decline</option><?php endif; ?></select>
          <button class="btn btn--secondary btn--sm" type="submit">Save</button>
        </form></td>
      </tr>
    <?php endforeach; ?>
    </tbody></table></div>
  <?php endif; ?>
</div></section>
<?php require dirname(__DIR__) . '/includes/footer.php'; ?>
