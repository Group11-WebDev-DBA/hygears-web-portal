<?php
require_once dirname(__DIR__) . '/includes/app.php';
$officer = require_officer();
$pageTitle = 'Members';
$activePage = '';
$officerPage = 'members';
$db = app_db();

// ---------------------------------------------------------------------------
// Data queries
// ---------------------------------------------------------------------------

function fetch_members_with_invite_status(mysqli $db): array {
  return $db->query("SELECT p.person_id,p.first_name,p.last_name,p.student_id,m.email,m.is_active,m.joined_on,m.role_id,r.name AS role_name,r.can_approve,oa.is_active AS account_active,oi.email AS invite_email,oi.expires_at AS invite_expires,oi.used_at AS invite_used FROM member m JOIN person p ON p.person_id=m.person_id JOIN role r ON r.role_id=m.role_id LEFT JOIN officer_account oa ON oa.person_id=m.person_id LEFT JOIN officer_invite oi ON oi.invite_id=(SELECT i.invite_id FROM officer_invite i WHERE i.person_id=m.person_id ORDER BY i.created_at DESC,i.invite_id DESC LIMIT 1) ORDER BY m.is_active DESC,p.last_name,p.first_name")->fetch_all(MYSQLI_ASSOC);
}

function fetch_role_change_history(mysqli $db, int $limit = 200): array {
  return $db->query('SELECT p.first_name,p.last_name,old_role.name AS old_role,new_role.name AS new_role,actor.first_name AS actor_first,actor.last_name AS actor_last,change_log.changed_at FROM member_role_change change_log JOIN member m ON m.person_id=change_log.person_id JOIN person p ON p.person_id=m.person_id JOIN role old_role ON old_role.role_id=change_log.old_role_id JOIN role new_role ON new_role.role_id=change_log.new_role_id JOIN person actor ON actor.person_id=change_log.changed_by ORDER BY change_log.changed_at DESC,change_log.role_change_id DESC LIMIT ' . (int)$limit)->fetch_all(MYSQLI_ASSOC);
}

$members = fetch_members_with_invite_status($db);
$roles = $db->query('SELECT role_id,name,can_approve FROM role WHERE name IN (\'Member\',\'Officer\',\'President\',\'Adviser\') ORDER BY FIELD(name,\'Member\',\'Officer\',\'President\',\'Adviser\')')->fetch_all(MYSQLI_ASSOC);
$history = fetch_role_change_history($db);

require dirname(__DIR__) . '/includes/header.php';
?>
<section class="page-head"><div class="wrap"><h1>Members</h1><p class="t-lead">Review membership and manage roles. Approving roles can access the officer workspace.</p></div></section>
<section class="block"><div class="wrap">
  <?= flash_markup() ?>
  <?php if (!$members): ?><p class="empty-state">No member records have been added yet.</p><?php else: ?>
  <div class="table-wrap"><table class="data-table table-stack"><thead><tr><th>Member</th><th>Role</th><th>Email</th><th>Status</th><th>Joined</th><th>Role control</th></tr></thead><tbody>
  <?php foreach ($members as $member):
    $fullName = $member['first_name'] . ' ' . $member['last_name'];
    $hasActiveAccount = (bool)($member['account_active'] ?? false);
    $needsInviteEmail = !$hasActiveAccount;
    $showEmailNow = (bool)$member['can_approve'] && $needsInviteEmail;
  ?><tr>
    <td data-label="Member"><strong><?= h($fullName) ?></strong><br><span class="t-small muted mono"><?= h($member['student_id']) ?></span></td>
    <td data-label="Role"><span class="badge"><?= h($member['role_name']) ?></span></td>
    <td data-label="Email"><?= h($member['email'] ?? '—') ?></td>
    <td data-label="Status"><?= $member['is_active'] ? 'Active' : 'Inactive' ?></td>
    <td data-label="Joined" class="nowrap"><?= h(date('j M Y', strtotime($member['joined_on']))) ?></td>
    <td class="stack-full" data-label="Role control"><?php if ($member['is_active'] && (int)$member['person_id'] !== (int)$officer['person_id']): ?>
      <form class="role-control" method="post" action="<?= h(site_url('backend/admin.php')) ?>" data-has-account="<?= $hasActiveAccount ? '1' : '0' ?>">
        <?= csrf_field() ?><input type="hidden" name="_return" value="<?= h(site_url('admin/members.php')) ?>"><input type="hidden" name="action" value="member_role_change"><input type="hidden" name="person_id" value="<?= (int)$member['person_id'] ?>">
        <div class="role-control__row">
          <label class="field"><span class="sr-only">Role for <?= h($fullName) ?></span><select name="role_id" required><?php foreach ($roles as $role): ?><option value="<?= (int)$role['role_id'] ?>" data-can-approve="<?= (int)$role['can_approve'] ?>"<?= (int)$member['role_id'] === (int)$role['role_id'] ? ' selected' : '' ?>><?= h($role['name']) ?></option><?php endforeach; ?></select></label>
          <button class="btn btn--secondary btn--sm" type="submit">Save role</button>
        </div>
        <?php if ($needsInviteEmail): ?>
          <label class="field role-control__email"<?= $showEmailNow ? '' : ' hidden' ?>><span class="t-small muted">Officer login email</span><input type="email" name="officer_email" maxlength="100" value="<?= h($member['invite_email'] ?: ($member['email'] ?? '')) ?>" placeholder="name@example.com"></label>
        <?php endif; ?>
      </form>
      <?php if ((bool)$member['can_approve']): ?>
        <?php if ($hasActiveAccount): ?>
          <p class="t-small muted role-control__status">Active officer login</p>
        <?php else: ?>
          <p class="t-small muted role-control__status"><?php if ($member['invite_used']): ?>Setup link used.<?php elseif ($member['invite_expires'] && strtotime($member['invite_expires']) > time()): ?>Setup link pending until <?= h(date('j M Y H:i', strtotime($member['invite_expires']))) ?>.<?php elseif ($member['invite_expires']): ?>Setup link expired.<?php else: ?>No login setup link sent yet.<?php endif; ?></p>
          <details class="role-control__invite">
            <summary class="link t-small">Send / resend setup email</summary>
            <form class="role-control mt-2" method="post" action="<?= h(site_url('backend/admin.php')) ?>">
              <?= csrf_field() ?><input type="hidden" name="_return" value="<?= h(site_url('admin/members.php')) ?>"><input type="hidden" name="action" value="member_invite_resend"><input type="hidden" name="person_id" value="<?= (int)$member['person_id'] ?>">
              <div class="role-control__row">
                <label class="field"><span class="sr-only">Officer login email</span><input type="email" name="officer_email" maxlength="100" value="<?= h($member['invite_email'] ?: ($member['email'] ?? '')) ?>" placeholder="name@example.com" required></label>
                <button class="btn btn--secondary btn--sm" type="submit">Send link</button>
              </div>
            </form>
          </details>
        <?php endif; ?>
      <?php endif; ?>
    <?php else: ?><span class="muted">Read only<?= (int)$member['person_id'] === (int)$officer['person_id'] ? ' (your account)' : '' ?></span><?php endif; ?></td>
  </tr><?php endforeach; ?></tbody></table></div><?php endif; ?>

  <section class="admin-section" aria-labelledby="role-history-heading"><h2 id="role-history-heading">Role change history</h2><p class="t-small muted">Most recent 200 changes, including who made each change.</p><?php if (!$history): ?><p class="empty-state">No role changes recorded.</p><?php else: ?><div class="table-wrap"><table class="data-table table-stack"><thead><tr><th>Member</th><th>Previous role</th><th>New role</th><th>Changed by</th><th>Time</th></tr></thead><tbody><?php foreach ($history as $change): ?><tr><td data-label="Member"><?= h($change['first_name'] . ' ' . $change['last_name']) ?></td><td data-label="Previous role"><?= h($change['old_role']) ?></td><td data-label="New role"><?= h($change['new_role']) ?></td><td data-label="Changed by"><?= h($change['actor_first'] . ' ' . $change['actor_last']) ?></td><td data-label="Time"><?= h(date('j M Y H:i', strtotime($change['changed_at']))) ?></td></tr><?php endforeach; ?></tbody></table></div><?php endif; ?></section>
</div></section>
<?php require dirname(__DIR__) . '/includes/footer.php'; ?>
