<?php
require_once __DIR__ . '/includes/app.php';
$id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT) ?: 0;
$stmt = app_db()->prepare("SELECT p.post_id,p.title,p.category,p.summary,p.body,p.cover_image,p.cover_alt,p.caption_by,p.published_at FROM post p WHERE p.post_id=? AND p.status='published' AND DATE(p.published_at)<=CURRENT_DATE() LIMIT 1");
$stmt->bind_param('i', $id); $stmt->execute(); $post = $stmt->get_result()->fetch_assoc(); $stmt->close();
if (!$post) { http_response_code(404); }
$pageTitle = $post ? $post['title'] : 'Story not found'; $activePage = 'news';
// Render the body: new posts store sanitised HTML; legacy posts store plain text.
// Detect plain-text bodies (no block-level tags) and convert them on the fly.
function render_post_body(string $body): string {
  if ($body === '') return '';
  if (!preg_match('/<(p|h[2-4]|ul|ol|blockquote|figure)\b/i', $body)) {
    // Legacy plain text — convert to paragraphs, then escape.
    $paras = preg_split('/\n{2,}/', trim($body));
    return implode('', array_map(fn($p) => '<p>' . nl2br(htmlspecialchars($p, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8')) . '</p>', $paras));
  }
  return $body; // already sanitised HTML from the rich-text editor
}
require __DIR__ . '/includes/header.php';
?>
<section class="page-head"><div class="wrap"><p class="back"><a class="back__link" href="<?= h(site_url('news.php')) ?>">← All news</a></p><?php if ($post): ?><p class="t-label"><?= h($post['category']) ?> · <?= h(date('j M Y', strtotime($post['published_at']))) ?></p><h1><?= h($post['title']) ?></h1><?php if ($post['summary']): ?><p class="t-lead"><?= h($post['summary']) ?></p><?php endif; ?><?php else: ?><h1>Story not found</h1><p class="t-lead">This story may have been unpublished or removed.</p><?php endif; ?></div></section>
<?php if ($post): ?><article class="block"><div class="wrap">
  <?php if (preg_match('~^uploads/[a-f0-9_-]+\.(?:jpg|jpeg|png|webp)$~i', (string)$post['cover_image'])): ?><img class="post-cover" src="<?= h(site_url($post['cover_image'])) ?>" alt="<?= h($post['cover_alt']) ?>"><?php endif; ?>
  <div class="article-body mt-5"><?= render_post_body((string)$post['body']) ?><?php if ($post['caption_by']): ?><p class="t-small muted mt-5">Story by <?= h($post['caption_by']) ?></p><?php endif; ?></div>
</div></article><?php endif; ?>
<?php require __DIR__ . '/includes/footer.php'; ?>
