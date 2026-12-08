<?php
declare(strict_types=1);

/**
 * Handle post_image_upload action.
 * Returns ['url' => string] on success or ['error' => string] on failure.
 * Does NOT emit headers or exit — that is the dispatcher's job.
 */
function handle_post_image_upload(array $files): array {
  if (!isset($files['image']) || $files['image']['error'] === UPLOAD_ERR_NO_FILE) {
    return ['error' => 'No file received.'];
  }
  $file = $files['image'];
  if ($file['error'] !== UPLOAD_ERR_OK || $file['size'] > 4194304 || !is_uploaded_file($file['tmp_name'])) {
    return ['error' => 'The image must be under 4 MB.'];
  }
  $mime = (new finfo(FILEINFO_MIME_TYPE))->file($file['tmp_name']);
  $extension = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp', 'image/gif' => 'gif'][$mime] ?? null;
  if (!$extension) return ['error' => 'Only JPEG, PNG, WebP, or GIF images are accepted.'];
  $filename = bin2hex(random_bytes(16)) . '.' . $extension;
  $target = dirname(__DIR__, 2) . '/uploads/' . $filename;
  if (!move_uploaded_file($file['tmp_name'], $target)) return ['error' => 'The image could not be saved.'];
  return ['url' => site_url('uploads/' . $filename)];
}

/**
 * Handle post_save action (insert or update a post).
 * Returns the uploaded cover path string, or null if no upload occurred.
 */
function handle_post_save(mysqli $db, array $officer, array $post, array $files): ?string {
  $uploadedPath = null;
  $postId = filter_var($post['post_id'] ?? 0, FILTER_VALIDATE_INT, ['options' => ['min_range' => 0]]);
  $title = trim((string)($post['title'] ?? ''));
  if (mb_strlen($title, 'UTF-8') > 150) throw new InvalidArgumentException('One of the form fields is too long.');
  $category = trim((string)($post['category'] ?? ''));
  if (mb_strlen($category, 'UTF-8') > 30) throw new InvalidArgumentException('One of the form fields is too long.');
  $summary = trim((string)($post['summary'] ?? ''));
  if (mb_strlen($summary, 'UTF-8') > 255) throw new InvalidArgumentException('One of the form fields is too long.');
  $rawBody = trim((string)($post['body'] ?? ''));
  if (mb_strlen($rawBody, 'UTF-8') > 60000) throw new InvalidArgumentException('The post body is too long.');
  $body = sanitise_post_html($rawBody);
  $caption = trim((string)($post['caption_by'] ?? ''));
  if (mb_strlen($caption, 'UTF-8') > 100) throw new InvalidArgumentException('One of the form fields is too long.');
  $alt = trim((string)($post['cover_alt'] ?? ''));
  if (mb_strlen($alt, 'UTF-8') > 255) throw new InvalidArgumentException('One of the form fields is too long.');
  $status = (string)($post['status'] ?? 'draft');
  $date = trim((string)($post['published_at'] ?? ''));
  if (mb_strlen($date, 'UTF-8') > 10) throw new InvalidArgumentException('One of the form fields is too long.');

  if ($postId === false || $postId === null || $title === '' || $body === '' || !in_array($category, ['Competition','Progress report','Workshop','Announcement','Recruitment'], true) || !in_array($status, ['draft','published'], true) || !valid_date($date)) {
    throw new InvalidArgumentException('Check the post title, category, date, and body.');
  }
  $publishedAt = $date . ' 12:00:00';

  $stmt = $db->prepare('SELECT cover_image FROM post WHERE post_id=?'); $stmt->bind_param('i', $postId); $stmt->execute(); $existing = $postId ? $stmt->get_result()->fetch_assoc() : null; $stmt->close();
  if ($postId > 0 && !$existing) throw new DomainException('Post not found.');
  $cover = $existing['cover_image'] ?? null;
  if (isset($post['remove_cover'])) $cover = null;

  if (isset($files['cover']) && $files['cover']['error'] !== UPLOAD_ERR_NO_FILE) {
    $file = $files['cover'];
    if ($file['error'] !== UPLOAD_ERR_OK || $file['size'] > 2097152 || !is_uploaded_file($file['tmp_name'])) throw new InvalidArgumentException('Choose an image under 2 MB.');
    $mime = (new finfo(FILEINFO_MIME_TYPE))->file($file['tmp_name']);
    $extension = ['image/jpeg'=>'jpg','image/png'=>'png','image/webp'=>'webp'][$mime] ?? null;
    if (!$extension) throw new InvalidArgumentException('Cover image must be JPEG, PNG, or WebP.');
    $filename = bin2hex(random_bytes(16)) . '.' . $extension;
    $target = dirname(__DIR__, 2) . '/uploads/' . $filename;
    if (!move_uploaded_file($file['tmp_name'], $target)) throw new RuntimeException('The image could not be saved.');
    $uploadedPath = 'uploads/' . $filename;
    $cover = $uploadedPath;
  }

  if ($cover && $alt === '') throw new InvalidArgumentException('Add a description for the cover image.');
  $personId = (int)$officer['person_id'];

  if ($postId && $existing) {
    $stmt = $db->prepare('UPDATE post SET title=?,category=?,summary=?,body=?,cover_image=?,cover_alt=?,caption_by=?,status=?,published_at=? WHERE post_id=?');
    $stmt->bind_param('sssssssssi', $title, $category, $summary, $body, $cover, $alt, $caption, $status, $publishedAt, $postId);
  } else {
    $stmt = $db->prepare('INSERT INTO post (title,category,summary,body,cover_image,cover_alt,caption_by,status,published_at,created_by) VALUES (?,?,?,?,?,?,?,?,?,?)');
    $stmt->bind_param('sssssssssi', $title, $category, $summary, $body, $cover, $alt, $caption, $status, $publishedAt, $personId);
  }
  $stmt->execute(); $stmt->close();
  flash('success', $status === 'published' ? 'Post published.' : 'Draft saved.');
  return $uploadedPath;
}

/**
 * Handle post_toggle action.
 * Toggles a post's status between draft and published.
 */
function handle_post_toggle(mysqli $db, array $post): void {
  $postId = filter_var($post['post_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
  if (!$postId) throw new InvalidArgumentException('Choose a valid post.');
  $stmt = $db->prepare("UPDATE post SET status=IF(status='published','draft','published'),published_at=COALESCE(published_at,NOW()) WHERE post_id=?"); $stmt->bind_param('i', $postId); $stmt->execute(); $stmt->close();
  flash('success', 'Post visibility updated.');
}
