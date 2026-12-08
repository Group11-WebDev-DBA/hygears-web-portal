<?php
require_once dirname(__DIR__) . '/includes/app.php';
$officer = require_officer();
$pageTitle = 'Inventory';
$activePage = '';
$officerPage = 'inventory';
$db = app_db();

// ---------------------------------------------------------------------------
// Data queries
// ---------------------------------------------------------------------------

function fetch_categories_with_count(mysqli $db): array {
  return $db->query('SELECT c.category_id,c.name,COUNT(i.item_id) AS item_count FROM category c LEFT JOIN item i ON i.category_id=c.category_id GROUP BY c.category_id,c.name ORDER BY c.name')->fetch_all(MYSQLI_ASSOC);
}

function fetch_inventory_with_stock(mysqli $db): array {
  return $db->query('SELECT i.item_id,i.category_id,i.name,i.item_type,i.quantity_total,s.quantity_total_current,i.reorder_level,i.description,i.image_path,i.is_active,c.name AS category_name,s.quantity_available FROM item i JOIN category c ON c.category_id=i.category_id JOIN v_item_stock s ON s.item_id=i.item_id ORDER BY i.is_active DESC,i.name')->fetch_all(MYSQLI_ASSOC);
}

function fetch_item_adjustment_history(mysqli $db, int $itemId, int $limit = 15): array {
  $stmt = $db->prepare('SELECT a.quantity_delta,a.reason,a.adjusted_at,p.first_name,p.last_name FROM stock_adjustment a JOIN member m ON m.person_id=a.adjusted_by JOIN person p ON p.person_id=m.person_id WHERE a.item_id=? ORDER BY a.adjusted_at DESC,a.adjustment_id DESC LIMIT ' . (int)$limit);
  $stmt->bind_param('i', $itemId); $stmt->execute(); $rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC); $stmt->close();
  return $rows;
}

$categories = fetch_categories_with_count($db);
$items = fetch_inventory_with_stock($db);
$editId = filter_input(INPUT_GET, 'edit', FILTER_VALIDATE_INT) ?: 0;
$editing = null;
foreach ($items as $entry) if ((int)$entry['item_id'] === $editId) $editing = $entry;
$adjustments = $editing ? fetch_item_adjustment_history($db, $editId) : [];
$pageReturn = site_url('admin/inventory.php');
$editReturn = $editing ? $pageReturn . '?edit=' . (int)$editing['item_id'] : $pageReturn;
$preview = $editing ? tool_image_path($editing) : null;
$icons = ['crimper','drill','epoxy','goggles','heatgun','heatshrink','multimeter','pla','soldering','tape','torque','zipties'];

require dirname(__DIR__) . '/includes/header.php';
?>
<section class="page-head"><div class="wrap"><h1>Inventory</h1><p class="t-lead">Maintain the catalogue, illustrations, and auditable stock levels.</p></div></section>
<section class="block"><div class="wrap">
  <?= flash_markup() ?>
  <details class="admin-section category-add"><summary class="btn btn--secondary">Manage categories</summary>
    <div class="form-card stack-4 mt-3">
      <form class="form inline-category-form" method="post" action="<?= h(site_url('backend/admin.php')) ?>">
        <?= csrf_field() ?><input type="hidden" name="action" value="category_save"><input type="hidden" name="_return" value="<?= h($pageReturn) ?>">
        <div class="field"><label for="category_name">New category name</label><input id="category_name" name="category_name" maxlength="50" required></div><button class="btn btn--primary" type="submit">Save category</button>
      </form>
      <?php if ($categories): ?>
        <ul class="manage-list" aria-label="Existing categories">
          <?php foreach ($categories as $category): $used = (int)$category['item_count']; ?>
            <li class="manage-list__item">
              <span><strong><?= h($category['name']) ?></strong> <span class="t-small muted">(<?= $used ?> item<?= $used === 1 ? '' : 's' ?>)</span></span>
              <?php if ($used === 0): ?>
                <form method="post" action="<?= h(site_url('backend/admin.php')) ?>" data-confirm="Remove category <?= h($category['name']) ?>?">
                  <?= csrf_field() ?><input type="hidden" name="action" value="category_remove"><input type="hidden" name="_return" value="<?= h($pageReturn) ?>"><input type="hidden" name="category_id" value="<?= (int)$category['category_id'] ?>">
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

  <form class="form form-card stack-form" method="post" action="<?= h(site_url('backend/admin.php')) ?>" enctype="multipart/form-data">
    <?= csrf_field() ?><input type="hidden" name="action" value="inventory_save"><input type="hidden" name="_return" value="<?= h($pageReturn) ?>"><input type="hidden" name="item_id" value="<?= (int)($editing['item_id'] ?? 0) ?>">
    <h2 class="h3-size"><?= $editing ? 'Edit item' : 'Add an item' ?></h2>
    <div class="form-grid">
      <div class="field"><label for="name">Item name</label><input id="name" name="name" maxlength="100" required value="<?= h($editing['name'] ?? '') ?>"></div>
      <div class="field"><label for="category_id">Category</label><select id="category_id" name="category_id" required><option value="">Choose category</option><?php foreach ($categories as $category): ?><option value="<?= (int)$category['category_id'] ?>"<?= (int)($editing['category_id'] ?? 0) === (int)$category['category_id'] ? ' selected' : '' ?>><?= h($category['name']) ?></option><?php endforeach; ?></select></div>
      <div class="field"><label for="item_type">Type</label><select id="item_type" name="item_type" required><option value="tool"<?= ($editing['item_type'] ?? '') === 'tool' ? ' selected' : '' ?>>Tool</option><option value="consumable"<?= ($editing['item_type'] ?? '') === 'consumable' ? ' selected' : '' ?>>Consumable</option></select></div>
      <?php if ($editing): ?><div class="field"><label>Available stock</label><p class="form-value"><?= (int)$editing['quantity_available'] ?> available out of <?= (int)$editing['quantity_total_current'] ?> total</p><span class="hint">Use the adjustment form below to increase or decrease stock.</span></div>
      <?php else: ?><div class="field"><label for="quantity_total">Starting quantity</label><input id="quantity_total" name="quantity_total" type="number" min="0" max="1000000" required value="0"></div><?php endif; ?>
      <div class="field"><label for="reorder_level">Low-stock alert level <span class="muted">(optional)</span></label><input id="reorder_level" name="reorder_level" type="number" min="0" max="1000000" value="<?= $editing && $editing['reorder_level'] !== null ? (int)$editing['reorder_level'] : '' ?>"></div>
      <div class="field"><label for="image_path">Bundled illustration <span class="muted">(optional)</span></label><select id="image_path" name="image_path"><option value=""<?= empty($editing['image_path']) ? ' selected' : '' ?>>No illustration</option><?php if ($editing && str_starts_with((string)$editing['image_path'], 'uploads/')): ?><option value="<?= h($editing['image_path']) ?>" selected>Keep current uploaded illustration</option><?php endif; ?><?php foreach ($icons as $icon): $iconPath = 'assets/img/tools/' . $icon . '.svg'; ?><option value="<?= h($iconPath) ?>"<?= ($editing['image_path'] ?? '') === $iconPath ? ' selected' : '' ?>><?= h(ucfirst($icon)) ?></option><?php endforeach; ?></select><span class="hint">A newly uploaded image takes precedence over this selection.</span></div>
      <div class="field"><label for="illustration">Upload illustration <span class="muted">(optional)</span></label><input id="illustration" name="illustration" type="file" accept="image/jpeg,image/png,image/webp" data-image-preview="#item-image-preview"><span class="hint">JPEG, PNG, or WebP up to 2 MB.</span></div>
      <div class="field full"><label for="description">Description <span class="muted">(optional)</span></label><textarea id="description" name="description" maxlength="500"><?= h($editing['description'] ?? '') ?></textarea></div>
    </div>
    <?php if ($editing && !empty($editing['image_path'])): ?><label class="check-row"><input type="checkbox" name="remove_image" value="1"><span>Remove current illustration</span></label><?php endif; ?>
    <img id="item-image-preview" class="post-cover-small item-image-preview" src="<?= $preview ? h(site_url($preview)) : '' ?>" alt="Item illustration preview"<?= $preview ? '' : ' hidden' ?>>
    <div class="btn-row"><button class="btn btn--primary" type="submit"><?= $editing ? 'Save item details' : 'Add item' ?></button><?php if ($editing): ?><a class="btn btn--secondary" href="<?= h($pageReturn) ?>">Cancel edit</a><?php endif; ?></div>
  </form>

  <?php if ($editing): ?>
    <section class="admin-section"><h2>Adjust stock for <?= h($editing['name']) ?></h2><p>Enter a positive number to increase stock or a negative number to decrease it. Each adjustment is saved with your name and reason.</p>
      <form class="form form-card stock-adjust-form" method="post" action="<?= h(site_url('backend/admin.php')) ?>">
        <?= csrf_field() ?><input type="hidden" name="action" value="stock_adjust"><input type="hidden" name="_return" value="<?= h($editReturn) ?>"><input type="hidden" name="item_id" value="<?= (int)$editing['item_id'] ?>">
        <div class="field"><label for="quantity_delta">Stock change</label><input id="quantity_delta" name="quantity_delta" type="number" min="-1000000" max="1000000" step="1" required placeholder="e.g. 4 or -2"></div>
        <div class="field"><label for="adjustment_reason">Reason</label><input id="adjustment_reason" name="reason" maxlength="255" required></div>
        <button class="btn btn--primary" type="submit">Record adjustment</button>
      </form>
      <h3 class="mt-5">Recent adjustments</h3><?php if (!$adjustments): ?><p class="empty-state">No manual adjustments have been recorded.</p><?php else: ?><div class="table-wrap"><table class="data-table table-stack"><thead><tr><th>Change</th><th>Reason</th><th>By</th><th>Date</th></tr></thead><tbody><?php foreach ($adjustments as $adjustment): ?><tr><td data-label="Change"><?= (int)$adjustment['quantity_delta'] > 0 ? '+' : '' ?><?= (int)$adjustment['quantity_delta'] ?></td><td data-label="Reason"><?= h($adjustment['reason']) ?></td><td data-label="By"><?= h($adjustment['first_name'] . ' ' . $adjustment['last_name']) ?></td><td data-label="Date"><?= h(date('j M Y, g:i a', strtotime($adjustment['adjusted_at']))) ?></td></tr><?php endforeach; ?></tbody></table></div><?php endif; ?>
    </section>
  <?php endif; ?>

  <section class="admin-section"><h2>Catalogue and stock</h2><?php if (!$items): ?><p class="empty-state">No inventory items yet. Add the first item above.</p><?php else: ?><div class="table-wrap"><table class="data-table table-stack"><thead><tr><th>Item</th><th>Type / category</th><th>Available / total</th><th>Restock</th><th>Actions</th></tr></thead><tbody>
    <?php foreach ($items as $item): ?><tr><td data-label="Item"><strong><?= h($item['name']) ?></strong><br><span class="t-small muted"><?= h($item['description'] ?? '') ?></span></td><td data-label="Type / category"><?= h(ucfirst($item['item_type'])) ?><br><?= h($item['category_name']) ?></td><td data-label="Available / total"><?= (int)$item['quantity_available'] ?> available / <?= (int)$item['quantity_total_current'] ?> total</td><td class="stack-full" data-label="Restock"><?php if ($item['item_type'] === 'consumable' && $item['is_active']): ?><form class="inline-form" method="post" action="<?= h(site_url('backend/admin.php')) ?>"><?= csrf_field() ?><input type="hidden" name="_return" value="<?= h($pageReturn) ?>"><input type="hidden" name="action" value="restock"><input type="hidden" name="item_id" value="<?= (int)$item['item_id'] ?>"><label class="visually-hidden" for="restock-<?= (int)$item['item_id'] ?>">Restock quantity for <?= h($item['name']) ?></label><input id="restock-<?= (int)$item['item_id'] ?>" name="quantity" type="number" min="1" max="1000000" placeholder="Qty" required><input name="notes" maxlength="255" placeholder="Note (optional)" aria-label="Restock note"><button class="btn btn--secondary btn--sm" type="submit">Restock</button></form><?php else: ?>—<?php endif; ?></td><td><div class="inline-form"><a class="btn btn--secondary btn--sm" href="<?= h($pageReturn . '?edit=' . (int)$item['item_id']) ?>">Edit</a><form method="post" action="<?= h(site_url('backend/admin.php')) ?>" data-confirm="<?= $item['is_active'] ? 'Hide this item from the catalogue?' : 'Return this item to the catalogue?' ?>"><?= csrf_field() ?><input type="hidden" name="_return" value="<?= h($pageReturn) ?>"><input type="hidden" name="action" value="<?= $item['is_active'] ? 'inventory_deactivate' : 'inventory_activate' ?>"><input type="hidden" name="item_id" value="<?= (int)$item['item_id'] ?>"><button class="btn btn--secondary btn--sm" type="submit"><?= $item['is_active'] ? 'Deactivate' : 'Reactivate' ?></button></form><form method="post" action="<?= h(site_url('backend/admin.php')) ?>" data-confirm="Permanently remove <?= h($item['name']) ?>? This cannot be undone. If it has request, restock, or adjustment history, the database will prevent deletion."><?= csrf_field() ?><input type="hidden" name="_return" value="<?= h($pageReturn) ?>"><input type="hidden" name="action" value="inventory_remove"><input type="hidden" name="item_id" value="<?= (int)$item['item_id'] ?>"><button class="btn btn--secondary btn--sm" type="submit">Remove</button></form></div></td></tr><?php endforeach; ?>
  </tbody></table></div><?php endif; ?></section>
</div></section>
<?php require dirname(__DIR__) . '/includes/footer.php'; ?>
