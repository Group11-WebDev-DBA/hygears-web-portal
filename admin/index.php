<?php
require_once dirname(__DIR__) . '/includes/app.php';
$officer = require_officer();
$pageTitle = 'Officer dashboard';
$activePage = '';
$officerPage = 'dashboard';
$db = app_db();

// ---------------------------------------------------------------------------
// Data queries
// ---------------------------------------------------------------------------

function fetch_pending_requests(mysqli $db): array {
  return $db->query("SELECT q.request_id,q.request_code,q.requested_at,q.pickup_date,q.status,p.first_name,p.last_name,p.student_id,GROUP_CONCAT(CONCAT(i.name,' × ',rl.quantity) ORDER BY i.name SEPARATOR ', ') AS items,MIN(rl.due_date) AS due_date FROM item_request q JOIN member m ON m.person_id=q.requested_by JOIN person p ON p.person_id=m.person_id LEFT JOIN request_line rl ON rl.request_id=q.request_id LEFT JOIN item i ON i.item_id=rl.item_id WHERE q.status='pending' GROUP BY q.request_id ORDER BY q.requested_at")->fetch_all(MYSQLI_ASSOC);
}

function fetch_active_requests(mysqli $db): array {
  return $db->query("SELECT q.request_id,q.request_code,q.status,q.pickup_date,p.first_name,p.last_name,p.student_id,GROUP_CONCAT(CONCAT(i.name,' × ',rl.quantity) ORDER BY i.name SEPARATOR ', ') AS items,MIN(rl.due_date) AS due_date FROM item_request q JOIN member m ON m.person_id=q.requested_by JOIN person p ON p.person_id=m.person_id LEFT JOIN request_line rl ON rl.request_id=q.request_id LEFT JOIN item i ON i.item_id=rl.item_id WHERE q.status IN ('approved','picked_up') GROUP BY q.request_id ORDER BY q.pickup_date")->fetch_all(MYSQLI_ASSOC);
}

function fetch_stock_overview(mysqli $db): array {
  return $db->query('SELECT item_id,name,item_type,quantity_available,reorder_level FROM v_item_stock WHERE is_active=1 ORDER BY name')->fetch_all(MYSQLI_ASSOC);
}

function fetch_recent_applications(mysqli $db, int $limit = 10): array {
  return $db->query("SELECT application_id,full_name,student_id,course,year_section,preferred_committee,status,submitted_at FROM application ORDER BY submitted_at DESC LIMIT " . (int)$limit)->fetch_all(MYSQLI_ASSOC);
}

$pending = fetch_pending_requests($db);
$activeRequests = fetch_active_requests($db);
$stock = fetch_stock_overview($db);
$apps = fetch_recent_applications($db);
$newApps = count(array_filter($apps, fn($application) => $application['status'] === 'new'));

require dirname(__DIR__) . '/includes/header.php';
?>
<section class="page-head"><div class="wrap"><div class="admin-title"><div><h1>Good day, <?= h($officer['first_name']) ?></h1><p class="t-lead">Review requests, check stock, and manage Hygears updates.</p></div><form method="post" action="<?= h(site_url('backend/auth.php')) ?>"><?= csrf_field() ?><input type="hidden" name="action" value="logout"><button class="btn btn--secondary" type="submit">Sign out</button></form></div></div></section>
<section class="block"><div class="wrap">
  <?= flash_markup() ?>
  <div class="stat-grid"><div class="stat-card"><strong><?= count($pending) ?></strong>Requests to review</div><div class="stat-card"><strong><?= count($activeRequests) ?></strong>Active requests</div><div class="stat-card"><strong><?= $newApps ?></strong>New applications</div><div class="stat-card"><strong><?= count(array_filter($stock, fn($i) => $i['quantity_available'] <= 0)) ?></strong>Items unavailable</div></div>
  <section class="admin-section" aria-labelledby="pending-h"><h2 id="pending-h">Requests to review</h2><?php if (!$pending): ?><p class="empty-state">No requests waiting for review.</p><?php else: ?><div class="table-wrap"><table class="data-table table-stack"><thead><tr><th>Reference</th><th>Member</th><th>Items</th><th>Pickup / return</th><th>Actions</th></tr></thead><tbody><?php foreach ($pending as $request): ?><tr><td class="mono" data-label="Reference"><?= h($request['request_code']) ?></td><td data-label="Member"><?= h($request['first_name'] . ' ' . $request['last_name']) ?><br><span class="t-small muted"><?= h($request['student_id']) ?></span></td><td data-label="Items"><?= h($request['items'] ?? '') ?></td><td data-label="Pickup / return"><?= $request['pickup_date'] ? h(date('j M Y', strtotime($request['pickup_date']))) : '—' ?><?= $request['due_date'] ? '<br>Return ' . h(date('j M Y', strtotime($request['due_date']))) : '' ?></td><td><div class="inline-form"><form method="post" action="<?= h(site_url('backend/admin.php')) ?>"><?= csrf_field() ?><input type="hidden" name="_return" value="<?= h(site_url('admin/index.php')) ?>"><input type="hidden" name="action" value="request_decision"><input type="hidden" name="request_id" value="<?= (int)$request['request_id'] ?>"><input type="hidden" name="decision" value="approve"><button class="btn btn--primary btn--sm" type="submit">Approve</button></form><form method="post" action="<?= h(site_url('backend/admin.php')) ?>" data-confirm="Decline this request?"><?= csrf_field() ?><input type="hidden" name="_return" value="<?= h(site_url('admin/index.php')) ?>"><input type="hidden" name="action" value="request_decision"><input type="hidden" name="request_id" value="<?= (int)$request['request_id'] ?>"><input type="hidden" name="decision" value="reject"><button class="btn btn--secondary btn--sm" type="submit">Decline</button></form></div></td></tr><?php endforeach; ?></tbody></table></div><?php endif; ?></section>
  <section class="admin-section" aria-labelledby="active-h"><h2 id="active-h">Approved and out</h2><?php if (!$activeRequests): ?><p class="empty-state">Nothing is awaiting pickup or return.</p><?php else: ?><div class="table-wrap"><table class="data-table table-stack"><thead><tr><th>Reference</th><th>Member</th><th>Items</th><th>Status / due date</th><th>Action</th></tr></thead><tbody><?php foreach ($activeRequests as $request): ?><tr><td class="mono" data-label="Reference"><?= h($request['request_code']) ?></td><td data-label="Member"><?= h($request['first_name'] . ' ' . $request['last_name']) ?><br><span class="t-small muted"><?= h($request['student_id']) ?></span></td><td data-label="Items"><?= h($request['items'] ?? '') ?></td><td data-label="Status / due date"><?= h(request_status_label($request['status'])) ?><?= $request['due_date'] ? '<br>Return ' . h(date('j M Y', strtotime($request['due_date']))) : '' ?></td><td><form method="post" action="<?= h(site_url('backend/admin.php')) ?>"><?= csrf_field() ?><input type="hidden" name="_return" value="<?= h(site_url('admin/index.php')) ?>"><input type="hidden" name="request_id" value="<?= (int)$request['request_id'] ?>"><?php if ($request['status'] === 'approved'): ?><input type="hidden" name="action" value="request_pickup"><button class="btn btn--secondary btn--sm" type="submit">Mark picked up / issued</button><?php else: ?><input type="hidden" name="action" value="request_return"><button class="btn btn--primary btn--sm" type="submit">Mark returned</button><?php endif; ?></form></td></tr><?php endforeach; ?></tbody></table></div><?php endif; ?></section>
  <section class="admin-section" aria-labelledby="stock-h"><h2 id="stock-h">Current stock</h2><div class="table-wrap"><table class="data-table table-stack"><thead><tr><th>Item</th><th>Type</th><th>Available</th><th>Reorder level</th></tr></thead><tbody><?php foreach ($stock as $item): ?><tr><td data-label="Item"><?= h($item['name']) ?></td><td data-label="Type"><?= h(ucfirst($item['item_type'])) ?></td><td data-label="Available"><?= (int)$item['quantity_available'] ?></td><td data-label="Reorder level"><?= $item['reorder_level'] === null ? '—' : (int)$item['reorder_level'] ?></td></tr><?php endforeach; ?></tbody></table></div></section>
</div></section>
<?php require dirname(__DIR__) . '/includes/footer.php'; ?>
