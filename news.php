<?php
declare(strict_types=1);
require_once __DIR__ . '/includes/app.php';

// ---------------------------------------------------------------------------
// Data query
// ---------------------------------------------------------------------------

function fetch_news_posts(mysqli $db, string $category = ''): array {
  $stmt = $db->prepare("SELECT post_id,title,category,summary,body,cover_image,cover_alt,published_at FROM post WHERE status='published' AND DATE(published_at)<=CURRENT_DATE() AND (?='' OR category=?) ORDER BY published_at DESC,post_id DESC");
  $stmt->bind_param('ss', $category, $category); $stmt->execute(); $rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC); $stmt->close();
  return $rows;
}

$pageTitle = 'News';
$activePage = 'news';
$category = trim((string)($_GET['category'] ?? ''));
$categories = ['Competition','Progress report','Workshop','Announcement','Recruitment'];
if (!in_array($category, $categories, true)) $category = '';
$posts = fetch_news_posts(app_db(), $category);

require __DIR__ . '/includes/header.php';
?>
<section class="page-head"><div class="wrap"><p class="t-label">Stories and updates</p><h1>News from Hygears</h1><p class="t-lead">Competitions, progress reports, workshops, and announcements from the team.</p></div></section>
<section class="block"><div class="wrap">
  <form class="filters--news" method="get" action="<?= h(site_url('news.php')) ?>"><div class="field"><label for="category">Filter by category</label><select id="category" name="category" onchange="this.form.submit()"><option value="">All categories</option><?php foreach (['Competition','Progress report','Workshop','Announcement','Recruitment'] as $option): ?><option<?= $category === $option ? ' selected' : '' ?>><?= h($option) ?></option><?php endforeach; ?></select></div><noscript><button class="btn btn--secondary" type="submit">Filter</button></noscript></form>
  <?php if ($posts): ?><ul class="cards cards--3"><?php foreach ($posts as $post) echo post_card($post); ?></ul><?php else: ?><p class="empty-state">No published stories in this category yet.</p><?php endif; ?>
</div></section>
<?php require __DIR__ . '/includes/footer.php'; ?>
