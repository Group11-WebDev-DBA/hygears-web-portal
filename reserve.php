<?php
declare(strict_types=1);
require_once __DIR__ . '/includes/app.php';

// ---------------------------------------------------------------------------
// Data query
// ---------------------------------------------------------------------------

function fetch_reservable_items(mysqli $db): array {
  return $db->query("SELECT i.item_id,i.name,i.item_type,s.quantity_available FROM item i JOIN v_item_stock s ON s.item_id=i.item_id WHERE i.is_active=1 AND s.quantity_available>0 ORDER BY i.name")->fetch_all(MYSQLI_ASSOC);
}

$pageTitle = 'Reserve a tool or supply';
$activePage = 'tools';
$old = pull_form_input('reserve');
$items = fetch_reservable_items(app_db());
$selected = array_key_exists('item_id', $old) ? (int)$old['item_id'] : (filter_input(INPUT_GET, 'item', FILTER_VALIDATE_INT) ?: 0);
$created = null;
if (isset($_GET['sent'])) $created = $_SESSION['created_request'] ?? null;
unset($_SESSION['created_request']);

require __DIR__ . '/includes/header.php';
?>
<section class="page-head"><div class="wrap"><p class="back"><a class="back__link" href="<?= h(site_url('tools.php')) ?>">← Back to tools</a></p><h1>Reserve a tool or supply</h1><p class="t-lead">Send your request for officer review. Your reference appears here after it is saved.</p></div></section>
<section class="block"><div class="wrap grid">
  <div class="span-7">
    <?= flash_markup() ?>
    <?php if ($created): ?><div class="ticket" role="status"><div class="ticket__head"><div><p class="t-label">Reservation sent · keep this reference</p><p class="ticket__ref mono"><?= h($created['reference']) ?></p></div><span class="badge">Pending</span></div><div class="ticket__body"><p>Request is waiting for an officer to review it. Track updates with this reference.</p><div class="btn-row"><a class="btn btn--primary" href="<?= h(site_url('track.php?reference=' . rawurlencode($created['reference']))) ?>">Track request</a><a class="btn btn--secondary" href="<?= h(site_url('tools.php')) ?>">Back to tools</a></div></div></div><?php endif; ?>
    <form class="form form-card" method="post" action="<?= h(site_url('backend/public.php')) ?>" novalidate>
      <?= csrf_field() ?><input type="hidden" name="action" value="reserve">
      <h2 class="h3-size">Your request</h2>
      <div class="form-grid">
        <div class="field full"><label for="item_id">Item</label><select name="item_id" id="item_id" required><option value="">Choose an available item</option><?php foreach ($items as $item): ?><option value="<?= (int)$item['item_id'] ?>" data-type="<?= h($item['item_type']) ?>"<?= $selected === (int)$item['item_id'] ? ' selected' : '' ?>><?= h($item['name']) ?> — <?= (int)$item['quantity_available'] ?> available<?= $item['item_type'] === 'consumable' ? ' (consumable)' : '' ?></option><?php endforeach; ?></select></div>
        <div class="field"><label for="quantity">Quantity</label><input id="quantity" name="quantity" type="number" min="1" max="999" value="<?= h($old['quantity'] ?? '1') ?>" required></div>
        <div class="field"><label for="pickup_date">Pickup date</label><input id="pickup_date" name="pickup_date" type="date" min="<?= h(date('Y-m-d')) ?>" value="<?= h($old['pickup_date'] ?? '') ?>" required></div>
        <div class="field" id="return-field"><label for="return_date">Return date <span class="muted">(tools only)</span></label><input id="return_date" name="return_date" type="date" min="<?= h(date('Y-m-d')) ?>" value="<?= h($old['return_date'] ?? '') ?>"><span class="hint">Consumables do not need a return date.</span></div>
        <div class="field full"><label for="purpose">Project or purpose</label><textarea id="purpose" name="purpose" maxlength="300" required placeholder="What will you use the item for?"><?= h($old['purpose'] ?? '') ?></textarea></div>
        <div class="field"><label for="student_number">Student number</label><input id="student_number" name="student_number" required pattern="\d{4}-\d{5}-[A-Za-z]{2}-\d" autocomplete="off" placeholder="2023-00123-MN-0" value="<?= h($old['student_number'] ?? '') ?>"></div>
        <div class="field"><label for="email">Member email</label><input id="email" name="email" type="email" required autocomplete="email" value="<?= h($old['email'] ?? '') ?>"><span class="hint">Must match the email on your active member record.</span></div>
      </div>
      <div class="btn-row"><button class="btn btn--primary" type="submit"<?= !$items ? ' disabled' : '' ?>>Send reservation</button></div>
      <?php if (!$items): ?><p class="form-note">No active items currently have stock available.</p><?php endif; ?>
    </form>
  </div>
  <aside class="span-4 start-9 stack-5"><h2 class="h3-size">What happens next</h2><ol class="timeline"><li><span class="dot"></span><span><strong>Officer review</strong><span class="note">The request appears in the officer queue.</span></span></li><li><span class="dot"></span><span><strong>Track status</strong><span class="note">Keep your random reference code.</span></span></li><li><span class="dot"></span><span><strong>Pick up</strong><span class="note">Bring your PUP ID on the approved pickup date.</span></span></li></ol></aside>
</div></section>
<?php require __DIR__ . '/includes/footer.php'; ?>
