<?php
declare(strict_types=1);
require_once __DIR__ . '/includes/app.php';

// ---------------------------------------------------------------------------
// Data queries
// ---------------------------------------------------------------------------

function fetch_tools(mysqli $db, string $search, string $category, string $type): array {
  $stmt = $db->prepare("SELECT i.item_id,i.name,i.item_type,s.quantity_total_current AS quantity_total,i.description,i.image_path,c.name AS category_name,s.quantity_available FROM item i JOIN category c ON c.category_id=i.category_id JOIN v_item_stock s ON s.item_id=i.item_id WHERE i.is_active=1 AND (?='' OR i.name LIKE CONCAT('%',?,'%') OR COALESCE(i.description,'') LIKE CONCAT('%',?,'%')) AND (?='' OR c.name=?) AND (?='' OR i.item_type=?) ORDER BY i.name");
  $stmt->bind_param('sssssss', $search, $search, $search, $category, $category, $type, $type);
  $stmt->execute(); $rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC); $stmt->close();
  return $rows;
}

function fetch_tool_categories(mysqli $db): array {
  return array_column($db->query('SELECT DISTINCT c.name FROM category c JOIN item i ON i.category_id=c.category_id WHERE i.is_active=1 ORDER BY c.name')->fetch_all(MYSQLI_NUM), 0);
}

$pageTitle = 'Tools and supplies';
$activePage = 'tools';
$query = trim((string)($_GET['q'] ?? ''));
$category = trim((string)($_GET['category'] ?? ''));
$type = in_array($_GET['type'] ?? '', ['tool','consumable'], true) ? (string)$_GET['type'] : '';
$items = fetch_tools(app_db(), $query, $category, $type);
$categories = fetch_tool_categories(app_db());

require __DIR__ . '/includes/header.php';
?>
<section class="page-head"><div class="wrap"><p class="t-label">Hygears inventory</p><h1>Tools and supplies</h1><p class="t-lead">Search equipment and see what is currently available to active members.</p></div></section>
<section class="block"><div class="wrap">
  <form class="filters" method="get" action="<?= h(site_url('tools.php')) ?>" role="search">
    <div class="field"><label for="q">Search items</label><input id="q" name="q" type="search" value="<?= h($query) ?>" placeholder="e.g. multimeter"></div>
    <div class="field"><label for="category">Category</label><select id="category" name="category"><option value="">All categories</option><?php foreach ($categories as $cat): ?><option value="<?= h($cat) ?>"<?= $category === $cat ? ' selected' : '' ?>><?= h($cat) ?></option><?php endforeach; ?></select></div>
    <div class="field"><label for="type">Item type</label><select id="type" name="type"><option value="">All types</option><option value="tool"<?= $type === 'tool' ? ' selected' : '' ?>>Tools</option><option value="consumable"<?= $type === 'consumable' ? ' selected' : '' ?>>Consumables</option></select></div>
    <div class="btn-row"><button class="btn btn--primary" type="submit">Find items</button><a class="btn btn--secondary" href="<?= h(site_url('tools.php')) ?>">Clear</a></div>
  </form>
  <p class="t-small muted" role="status">Showing <?= count($items) ?> item<?= count($items) === 1 ? '' : 's' ?>.</p>
  <?php if ($items): ?><ul class="cards cards--3"><?php foreach ($items as $item) echo tool_card($item); ?></ul><?php else: ?><p class="empty-state">No items match those filters. Try another search or check back later.</p><?php endif; ?>
</div></section>
<section class="block" id="rules"><div class="wrap grid"><div class="span-4"><h2>Borrowing rules</h2></div><ol class="rows span-8"><li><h3>Who can borrow</h3><p>Active Hygears members can reserve tools using the student number and email on their membership record.</p></li><li><h3>Reserve first</h3><p>Submit a request and check its status. Pick up the item only after an officer approves it.</p></li><li><h3>Pickup</h3><p>Bring your PUP ID on the approved pickup date.</p></li><li><h3>Return tools on time</h3><p>Return tools clean and complete by the return date.</p></li><li><h3>Consumable items are used up</h3><p>Take only what the project needs; consumables are not returned.</p></li><li><h3>Report damage</h3><p>Tell an officer if an item is damaged or incomplete.</p></li></ol></div></section>
<?php require __DIR__ . '/includes/footer.php'; ?>
