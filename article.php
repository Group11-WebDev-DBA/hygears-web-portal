<?php
declare(strict_types=1);
require_once __DIR__ . '/includes/app.php';

// ---------------------------------------------------------------------------
// Data query
// ---------------------------------------------------------------------------

function fetch_article(mysqli $db, int $id): ?array {
  $stmt = $db->prepare("SELECT p.post_id,p.title,p.category,p.summary,p.body,p.cover_image,p.cover_alt,p.caption_by,p.published_at FROM post p WHERE p.post_id=? AND p.status='published' AND DATE(p.published_at)<=CURRENT_DATE() LIMIT 1");
  $stmt->bind_param('i', $id); $stmt->execute(); $row = $stmt->get_result()->fetch_assoc(); $stmt->close();
  return $row ?: null;
}

$id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT) ?: 0;
$post = fetch_article(app_db(), $id);
if (!$post) { http_response_code(404); }
$pageTitle = $post ? $post['title'] : 'Story not found';
$activePage = 'news';

require __DIR__ . '/includes/header.php';
?>
<section class="page-head"><div class="wrap"><p class="back"><a class="back__link" href="<?= h(site_url('news.php')) ?>">← All news</a></p><?php if ($post): ?><p class="t-label"><?= h($post['category']) ?> · <?= h(date('j M Y', strtotime($post['published_at']))) ?></p><h1><?= h($post['title']) ?></h1><?php if ($post['summary']): ?><p class="t-lead"><?= h($post['summary']) ?></p><?php endif; ?><?php else: ?><h1>Story not found</h1><p class="t-lead">This story may have been unpublished or removed.</p><?php endif; ?></div></section>
<?php if ($post): ?><article class="block"><div class="wrap">
  <?php if (preg_match('~^uploads/[a-f0-9_-]+\.(?:jpg|jpeg|png|webp)$~i', (string)$post['cover_image'])): ?><img class="post-cover" src="<?= h(site_url($post['cover_image'])) ?>" alt="<?= h($post['cover_alt']) ?>"><?php endif; ?>
  <div class="article-body mt-5"><?= render_post_body((string)$post['body']) ?><?php if ($post['caption_by']): ?><p class="t-small muted mt-5">Story by <?= h($post['caption_by']) ?></p><?php endif; ?></div>
</div></article><?php endif; ?>
<?php require __DIR__ . '/includes/footer.php'; ?>
