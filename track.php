<?php
declare(strict_types=1);
require_once __DIR__ . '/includes/app.php';

// ---------------------------------------------------------------------------
// Data queries
// ---------------------------------------------------------------------------

function fetch_request_by_reference(mysqli $db, string $reference): ?array {
  $stmt = $db->prepare('SELECT request_id,request_code,status,pickup_date,requested_at FROM item_request WHERE request_code=? LIMIT 1');
  $stmt->bind_param('s', $reference); $stmt->execute(); $row = $stmt->get_result()->fetch_assoc(); $stmt->close();
  return $row ?: null;
}

function fetch_request_lines(mysqli $db, int $requestId): array {
  $stmt = $db->prepare('SELECT i.name,i.item_type,rl.quantity,rl.due_date,rl.returned_at FROM request_line rl JOIN item i ON i.item_id=rl.item_id WHERE rl.request_id=? ORDER BY i.name');
  $stmt->bind_param('i', $requestId); $stmt->execute(); $rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC); $stmt->close();
  return $rows;
}

$pageTitle = 'Track a reservation';
$activePage = 'track';
$reference = strtoupper(trim((string)($_GET['reference'] ?? '')));
$request = null;
$lines = [];
if ($reference !== '' && preg_match('/^HYG-\d{4}-[A-F0-9]{32}$/', $reference)) {
  $request = fetch_request_by_reference(app_db(), $reference);
  if ($request) {
    $lines = fetch_request_lines(app_db(), (int)$request['request_id']);
  }
}

require __DIR__ . '/includes/header.php';
?>
<section class="page-head"><div class="wrap"><p class="t-label">Request tracking</p><h1>Track a reservation</h1><p class="t-lead">Enter the long reference code shown after you submit your request.</p></div></section>
<section class="block"><div class="wrap grid"><div class="span-5">
  <form class="form form-card" method="get" action="<?= h(site_url('track.php')) ?>"><div class="field"><label for="reference">Reference code</label><input id="reference" name="reference" class="mono" value="<?= h($reference) ?>" maxlength="48" autocapitalize="characters" autocomplete="off" required placeholder="HYG-2026-…"></div><div class="btn-row"><button class="btn btn--primary" type="submit">Track request</button></div></form>
  <?php if ($reference !== ''): ?>
    <?php if ($request): ?><div class="ticket mt-5"><div class="ticket__head"><div><p class="t-label">Reference</p><p class="ticket__ref mono"><?= h($request['request_code']) ?></p></div><span class="badge<?= in_array($request['status'], ['rejected','completed'], true) ? ' badge--done' : '' ?>"><?= h(request_status_label($request['status'])) ?></span></div><div class="ticket__body"><p>Submitted <?= h(date('j M Y, g:i a', strtotime($request['requested_at']))) ?>.</p><p>Pickup date: <strong><?= $request['pickup_date'] ? h(date('j M Y', strtotime($request['pickup_date']))) : 'Not set' ?></strong></p><ul class="rows"><?php foreach ($lines as $line): ?><li><strong><?= h($line['name']) ?> × <?= (int)$line['quantity'] ?></strong><span><?= $line['item_type'] === 'tool' ? 'Return by ' . ($line['due_date'] ? h(date('j M Y', strtotime($line['due_date']))) : 'not set') : 'Consumable' ?></span></li><?php endforeach; ?></ul></div></div><?php else: ?><p class="notice" role="status">No request matches that reference. Check the code and try again.</p><?php endif; ?>
  <?php endif; ?>
</div><aside class="span-5 start-7 stack-4"><h2 class="h3-size">Keep your reference safe</h2><p>The reference code is private. Anyone who has it can view the request status and item details.</p><p class="t-small muted">Request status: Pending → Approved → Picked up → Returned. Declined requests show as Declined.</p></aside></div></section>
<?php require __DIR__ . '/includes/footer.php'; ?>
