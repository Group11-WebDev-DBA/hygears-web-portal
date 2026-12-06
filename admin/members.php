<?php
require_once dirname(__DIR__) . '/includes/app.php';
$officer = require_officer();
$pageTitle = 'Members';
$activePage = '';
$officerPage = 'members';
$members = app_db()->query('SELECT p.first_name,p.last_name,p.student_id,m.email,m.is_active,m.joined_on,r.name AS role_name FROM member m JOIN person p ON p.person_id=m.person_id JOIN role r ON r.role_id=m.role_id ORDER BY m.is_active DESC,p.last_name,p.first_name')->fetch_all(MYSQLI_ASSOC);
require dirname(__DIR__) . '/includes/header.php';
?>
<section class="page-head"><div class="wrap"><h1>Members</h1><p class="t-lead">Active and inactive Hygears members.</p></div></section>
<section class="block"><div class="wrap">
  <?php if (!$members): ?><p class="empty-state">No member records have been added yet.</p><?php else: ?><div class="table-wrap"><table class="data-table table-stack"><thead><tr><th>Name</th><th>Student number</th><th>Role</th><th>Email</th><th>Status</th><th>Joined</th></tr></thead><tbody><?php foreach ($members as $member): ?><tr><td data-label="Name"><?= h($member['first_name'] . ' ' . $member['last_name']) ?></td><td data-label="Student number"><?= h($member['student_id']) ?></td><td data-label="Role"><?= h($member['role_name']) ?></td><td data-label="Email"><?= h($member['email'] ?? '—') ?></td><td data-label="Status"><?= $member['is_active'] ? 'Active' : 'Inactive' ?></td><td data-label="Joined"><?= h(date('j M Y', strtotime($member['joined_on']))) ?></td></tr><?php endforeach; ?></tbody></table></div><?php endif; ?>
</div></section>
<?php require dirname(__DIR__) . '/includes/footer.php'; ?>
