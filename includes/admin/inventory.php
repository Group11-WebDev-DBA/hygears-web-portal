<?php
declare(strict_types=1);

function handle_category_save(mysqli $db, array $post): void {
  $name = trim((string)($post['category_name'] ?? ''));
  if (mb_strlen($name, 'UTF-8') > 50) throw new InvalidArgumentException('One of the form fields is too long.');
  if ($name === '') throw new InvalidArgumentException('Enter a category name.');
  $stmt = $db->prepare('INSERT INTO category (name) VALUES (?)');
  $stmt->bind_param('s', $name); $stmt->execute(); $stmt->close();
  flash('success', 'Category added. It is now available in the item form.');
}

function handle_category_remove(mysqli $db, array $post): void {
  $categoryId = filter_var($post['category_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
  if (!$categoryId) throw new InvalidArgumentException('Choose a valid category.');
  $check = $db->prepare('SELECT COUNT(*) AS total FROM item WHERE category_id=?');
  $check->bind_param('i', $categoryId); $check->execute(); $inUse = (int)$check->get_result()->fetch_assoc()['total']; $check->close();
  if ($inUse > 0) throw new DomainException("This category cannot be removed because $inUse item(s) still use it. Reassign or remove those items first.");
  $stmt = $db->prepare('DELETE FROM category WHERE category_id=?');
  $stmt->bind_param('i', $categoryId); $stmt->execute(); $affected = $stmt->affected_rows; $stmt->close();
  if ($affected < 1) throw new DomainException('Category not found.');
  flash('success', 'Category removed.');
}

function handle_stock_adjust(mysqli $db, array $officer, array $post): void {
  $itemId = filter_var($post['item_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
  $delta = filter_var($post['quantity_delta'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => -1000000, 'max_range' => 1000000]]);
  $reason = trim((string)($post['reason'] ?? ''));
  if (mb_strlen($reason, 'UTF-8') > 255) throw new InvalidArgumentException('One of the form fields is too long.');
  if (!$itemId || $delta === false || $delta === null || $delta === 0 || $reason === '') throw new InvalidArgumentException('Enter a non-zero stock change and the reason for it.');

  $db->begin_transaction();
  $stmt = $db->prepare('SELECT item_id FROM item WHERE item_id=? FOR UPDATE');
  $stmt->bind_param('i', $itemId); $stmt->execute(); $exists = $stmt->get_result()->fetch_row(); $stmt->close();
  if (!$exists) throw new DomainException('Item not found.');
  $stmt = $db->prepare('SELECT quantity_available FROM v_item_stock WHERE item_id=?');
  $stmt->bind_param('i', $itemId); $stmt->execute(); $stock = $stmt->get_result()->fetch_assoc(); $stmt->close();
  $available = (int)($stock['quantity_available'] ?? 0);
  if (!$stock || $available + $delta < 0) throw new DomainException('That decrease would make available stock negative.');
  if ($available + $delta > 1000000) throw new DomainException('Available stock cannot exceed 1,000,000.');
  $personId = (int)$officer['person_id'];
  $stmt = $db->prepare('INSERT INTO stock_adjustment (item_id,quantity_delta,reason,adjusted_by) VALUES (?,?,?,?)');
  $stmt->bind_param('iisi', $itemId, $delta, $reason, $personId); $stmt->execute(); $stmt->close();
  $db->commit();
  flash('success', 'Stock adjustment recorded.');
}

function handle_restock(mysqli $db, array $post): void {
  $itemId = filter_var($post['item_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
  $quantity = filter_var($post['quantity'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 1000000]]);
  $notes = trim((string)($post['notes'] ?? ''));
  if (mb_strlen($notes, 'UTF-8') > 255) throw new InvalidArgumentException('One of the form fields is too long.');
  if (!$itemId || !$quantity) throw new InvalidArgumentException('Choose an item and positive restock quantity.');

  $db->begin_transaction();
  $stmt = $db->prepare("SELECT item_type FROM item WHERE item_id=? AND is_active=1 FOR UPDATE"); $stmt->bind_param('i', $itemId); $stmt->execute(); $item = $stmt->get_result()->fetch_assoc(); $stmt->close();
  if (!$item || $item['item_type'] !== 'consumable') throw new DomainException('Restock entries are for active consumable items.');
  $stmt = $db->prepare('INSERT INTO restock (item_id,quantity,restocked_on,notes) VALUES (?,?,CURDATE(),?)'); $stmt->bind_param('iis', $itemId, $quantity, $notes); $stmt->execute(); $stmt->close();
  $db->commit();
  flash('success', 'Restock recorded.');
}

/**
 * Handle inventory_save action (insert or update an item).
 * Returns the uploaded file path string, or null if no upload occurred.
 * The dispatcher assigns the return value to $uploadedPath so the outer catch can delete it on error.
 */
function handle_inventory_save(mysqli $db, array $post, array $files): ?string {
  $uploadedPath = null;
  $itemId = filter_var($post['item_id'] ?? 0, FILTER_VALIDATE_INT, ['options' => ['min_range' => 0]]);
  $categoryId = filter_var($post['category_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
  $name = trim((string)($post['name'] ?? ''));
  if (mb_strlen($name, 'UTF-8') > 100) throw new InvalidArgumentException('One of the form fields is too long.');
  $type = (string)($post['item_type'] ?? '');
  $quantity = $itemId === 0 ? filter_var($post['quantity_total'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 0, 'max_range' => 1000000]]) : null;
  $reorder = trim((string)($post['reorder_level'] ?? ''));
  $description = trim((string)($post['description'] ?? ''));
  if (mb_strlen($description, 'UTF-8') > 500) throw new InvalidArgumentException('One of the form fields is too long.');
  $image = (string)($post['image_path'] ?? '');
  $images = ['', 'assets/img/tools/crimper.svg','assets/img/tools/drill.svg','assets/img/tools/epoxy.svg','assets/img/tools/goggles.svg','assets/img/tools/heatgun.svg','assets/img/tools/heatshrink.svg','assets/img/tools/multimeter.svg','assets/img/tools/pla.svg','assets/img/tools/soldering.svg','assets/img/tools/tape.svg','assets/img/tools/torque.svg','assets/img/tools/zipties.svg'];
  $reorderValue = $reorder === '' ? null : filter_var($reorder, FILTER_VALIDATE_INT, ['options' => ['min_range' => 0, 'max_range' => 1000000]]);
  if ($itemId === false || $itemId === null || !$categoryId || $name === '' || !in_array($type, ['tool','consumable'], true) || ($itemId === 0 && $quantity === false) || ($reorder !== '' && $reorderValue === false)) throw new InvalidArgumentException('Check the item name, category, type, and quantities.');

  $existing = null;
  if ($itemId > 0) {
    $stmt = $db->prepare('SELECT item_type,image_path FROM item WHERE item_id=?'); $stmt->bind_param('i', $itemId); $stmt->execute(); $existing = $stmt->get_result()->fetch_assoc(); $stmt->close();
    if (!$existing) throw new DomainException('Item not found.');
    if ($existing['item_type'] !== $type) {
      $check = $db->prepare('SELECT (SELECT COUNT(*) FROM request_line WHERE item_id=?) + (SELECT COUNT(*) FROM restock WHERE item_id=?) + (SELECT COUNT(*) FROM stock_adjustment WHERE item_id=?) AS count'); $check->bind_param('iii', $itemId, $itemId, $itemId); $check->execute(); $used = (int)$check->get_result()->fetch_assoc()['count']; $check->close();
      if ($used > 0) throw new DomainException('Item type cannot change after the item has appeared in a request.');
    }
  }

  $isBuiltInImage = in_array($image, $images, true);
  $isCurrentUpload = $existing && $image !== '' && $image === $existing['image_path'] && preg_match('~^uploads/[a-f0-9]{32}\.(?:jpg|jpeg|png|webp)$~i', $image) && is_file(dirname(__DIR__, 2) . '/' . $image);
  if (!$isBuiltInImage && !$isCurrentUpload) throw new InvalidArgumentException('Choose an available illustration or upload a new image.');
  if (isset($post['remove_image'])) $image = '';

  if (isset($files['illustration']) && $files['illustration']['error'] !== UPLOAD_ERR_NO_FILE) {
    $file = $files['illustration'];
    if ($file['error'] !== UPLOAD_ERR_OK || $file['size'] > 2097152 || !is_uploaded_file($file['tmp_name'])) throw new InvalidArgumentException('Choose an illustration under 2 MB.');
    $mime = (new finfo(FILEINFO_MIME_TYPE))->file($file['tmp_name']);
    $extension = ['image/jpeg'=>'jpg','image/png'=>'png','image/webp'=>'webp'][$mime] ?? null;
    if (!$extension) throw new InvalidArgumentException('Illustration must be JPEG, PNG, or WebP.');
    $filename = bin2hex(random_bytes(16)) . '.' . $extension;
    $target = dirname(__DIR__, 2) . '/uploads/' . $filename;
    if (!move_uploaded_file($file['tmp_name'], $target)) throw new RuntimeException('The illustration could not be saved.');
    $uploadedPath = 'uploads/' . $filename;
    $image = $uploadedPath;
  }

  if ($itemId > 0) {
    $stmt = $db->prepare('UPDATE item SET category_id=?,name=?,item_type=?,reorder_level=?,description=?,image_path=? WHERE item_id=?');
    $stmt->bind_param('ississi', $categoryId, $name, $type, $reorderValue, $description, $image, $itemId);
  } else {
    $stmt = $db->prepare('INSERT INTO item (category_id,name,item_type,quantity_total,reorder_level,description,image_path) VALUES (?,?,?,?,?,?,?)');
    $stmt->bind_param('issiiss', $categoryId, $name, $type, $quantity, $reorderValue, $description, $image);
  }
  $stmt->execute(); $stmt->close();
  flash('success', $itemId ? 'Item updated.' : 'Item added.');
  return $uploadedPath;
}

function handle_inventory_deactivate(mysqli $db, array $post): void {
  $itemId = filter_var($post['item_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
  if (!$itemId) throw new InvalidArgumentException('Choose a valid item.');
  $stmt = $db->prepare('UPDATE item SET is_active=0 WHERE item_id=?'); $stmt->bind_param('i', $itemId); $stmt->execute(); $stmt->close();
  flash('success', 'Item removed from the public catalogue. Historical request records are retained.');
}

function handle_inventory_activate(mysqli $db, array $post): void {
  $itemId = filter_var($post['item_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
  if (!$itemId) throw new InvalidArgumentException('Choose a valid item.');
  $stmt = $db->prepare('UPDATE item SET is_active=1 WHERE item_id=?'); $stmt->bind_param('i', $itemId); $stmt->execute(); $stmt->close();
  flash('success', 'Item returned to the public catalogue.');
}

function handle_inventory_remove(mysqli $db, array $post): void {
  $itemId = filter_var($post['item_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
  if (!$itemId) throw new InvalidArgumentException('Choose a valid item.');
  $lookup = $db->prepare('SELECT image_path FROM item WHERE item_id=?');
  $lookup->bind_param('i', $itemId); $lookup->execute(); $itemToRemove = $lookup->get_result()->fetch_assoc(); $lookup->close();
  if (!$itemToRemove) throw new DomainException('Item not found.');
  $stmt = $db->prepare('DELETE FROM item WHERE item_id=?');
  $stmt->bind_param('i', $itemId); $stmt->execute();
  if (!$stmt->affected_rows) throw new DomainException('Item not found.');
  $stmt->close();
  $imageToRemove = (string)($itemToRemove['image_path'] ?? '');
  if (preg_match('~^uploads/[a-f0-9]{32}\.(?:jpg|jpeg|png|webp)$~i', $imageToRemove)) {
    $check = $db->prepare('SELECT (SELECT COUNT(*) FROM item WHERE image_path=?) + (SELECT COUNT(*) FROM post WHERE cover_image=?) AS refs');
    $check->bind_param('ss', $imageToRemove, $imageToRemove); $check->execute(); $imageRefs = (int)$check->get_result()->fetch_assoc()['refs']; $check->close();
    if ($imageRefs === 0) @unlink(dirname(__DIR__, 2) . '/' . $imageToRemove);
  }
  flash('success', 'Item permanently removed.');
}
