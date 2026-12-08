<?php
declare(strict_types=1);

/**
 * Handle request_decision action.
 * Approves or rejects a pending request. Checks stock before approving.
 */
function handle_request_decision(mysqli $db, array $officer, array $post): void {
  $requestId = filter_var($post['request_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
  $decision = (string)($post['decision'] ?? '');
  if (!$requestId || !in_array($decision, ['approve','reject'], true)) throw new InvalidArgumentException('Choose a valid request decision.');

  $db->begin_transaction();
  $stmt = $db->prepare('SELECT status FROM item_request WHERE request_id=? FOR UPDATE');
  $stmt->bind_param('i', $requestId); $stmt->execute(); $request = $stmt->get_result()->fetch_assoc(); $stmt->close();
  if (!$request || $request['status'] !== 'pending') throw new DomainException('That request has already been reviewed. Refresh the dashboard.');

  if ($decision === 'approve') {
    $stmt = $db->prepare('SELECT item_id,quantity FROM request_line WHERE request_id=? ORDER BY item_id');
    $stmt->bind_param('i', $requestId); $stmt->execute(); $lines = $stmt->get_result()->fetch_all(MYSQLI_ASSOC); $stmt->close();
    foreach ($lines as $line) {
      $available = available_stock((int)$line['item_id'], true);
      if ($available === null || $available < (int)$line['quantity']) throw new DomainException('Not enough stock remains to approve every item in that request.');
    }
    $status = 'approved';
  } else {
    $status = 'rejected';
  }

  $personId = (int)$officer['person_id'];
  $stmt = $db->prepare('UPDATE item_request SET status=?,decided_by=?,decided_at=NOW() WHERE request_id=? AND status=\'pending\'');
  $stmt->bind_param('sii', $status, $personId, $requestId); $stmt->execute(); $stmt->close();
  $db->commit();
  flash('success', $decision === 'approve' ? 'Request approved.' : 'Request declined.');
}

/**
 * Handle request_pickup action.
 * Marks an approved request as picked up (tool) or completed (consumable-only).
 */
function handle_request_pickup(mysqli $db, array $post): void {
  $requestId = filter_var($post['request_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
  if (!$requestId) throw new InvalidArgumentException('Choose a valid request.');

  $db->begin_transaction();
  $stmt = $db->prepare('SELECT status FROM item_request WHERE request_id=? FOR UPDATE');
  $stmt->bind_param('i', $requestId); $stmt->execute(); $request = $stmt->get_result()->fetch_assoc(); $stmt->close();
  if (!$request || $request['status'] !== 'approved') throw new DomainException('Only approved requests can be marked as picked up.');

  $stmt = $db->prepare("SELECT COUNT(*) AS count FROM request_line rl JOIN item i ON i.item_id=rl.item_id WHERE rl.request_id=? AND i.item_type='tool'");
  $stmt->bind_param('i', $requestId); $stmt->execute(); $hasTool = (int)$stmt->get_result()->fetch_assoc()['count'] > 0; $stmt->close();
  $status = $hasTool ? 'picked_up' : 'completed';

  $stmt = $db->prepare('UPDATE item_request SET status=? WHERE request_id=? AND status=\'approved\'');
  $stmt->bind_param('si', $status, $requestId); $stmt->execute(); $stmt->close();
  $db->commit();
  flash('success', $hasTool ? 'Request marked as picked up.' : 'Consumables marked as issued.');
}

/**
 * Handle request_return action.
 * Marks tool lines as returned and sets the request to completed.
 */
function handle_request_return(mysqli $db, array $post): void {
  $requestId = filter_var($post['request_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
  if (!$requestId) throw new InvalidArgumentException('Choose a valid request.');

  $db->begin_transaction();
  $stmt = $db->prepare('SELECT status FROM item_request WHERE request_id=? FOR UPDATE');
  $stmt->bind_param('i', $requestId); $stmt->execute(); $request = $stmt->get_result()->fetch_assoc(); $stmt->close();
  if (!$request || $request['status'] !== 'picked_up') throw new DomainException('Only picked-up tool requests can be returned.');

  $stmt = $db->prepare("UPDATE request_line rl JOIN item i ON i.item_id=rl.item_id SET rl.returned_at=NOW() WHERE rl.request_id=? AND i.item_type='tool' AND rl.returned_at IS NULL");
  $stmt->bind_param('i', $requestId); $stmt->execute(); $stmt->close();
  $stmt = $db->prepare('UPDATE item_request SET status=\'completed\' WHERE request_id=? AND status=\'picked_up\'');
  $stmt->bind_param('i', $requestId); $stmt->execute(); $stmt->close();
  $db->commit();
  flash('success', 'Returned tools are back in available stock.');
}
