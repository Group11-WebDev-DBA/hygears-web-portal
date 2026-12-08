<?php
declare(strict_types=1);
require_once __DIR__ . '/includes/app.php';

// ---------------------------------------------------------------------------
// Data queries
// ---------------------------------------------------------------------------

function fetch_recent_posts(mysqli $db, int $limit = 3): array {
  return $db->query("SELECT post_id,title,category,summary,body,cover_image,cover_alt,published_at FROM post WHERE status='published' AND published_at <= NOW() ORDER BY published_at DESC, post_id DESC LIMIT " . (int)$limit)->fetch_all(MYSQLI_ASSOC);
}

function fetch_featured_items(mysqli $db, int $limit = 4): array {
  return $db->query("SELECT i.item_id,i.name,i.item_type,s.quantity_total_current AS quantity_total,i.description,i.image_path,c.name AS category_name,s.quantity_available FROM item i JOIN category c ON c.category_id=i.category_id JOIN v_item_stock s ON s.item_id=i.item_id WHERE i.is_active=1 AND s.quantity_available>0 ORDER BY i.name LIMIT " . (int)$limit)->fetch_all(MYSQLI_ASSOC);
}

$pageTitle = 'Home';
$activePage = 'home';
$showWelcomeModal = true;
$news = fetch_recent_posts(app_db());
$items = fetch_featured_items(app_db());

require __DIR__ . '/includes/header.php';
?>
<section class="hero">
  <div class="wrap grid hero-split">
    <div class="hero-copy span-6">
      <p class="t-label">PUP student research organization</p>
      <h1>Gear up towards excellence</h1>
      <p class="t-lead">Hygears started as PUP's vehicle development competitor, but today is a multidisciplinary student organization that brings together students who are passionate about engineering, research, innovation and technology.</p>
      <div class="btn-row"><a class="btn btn--primary" href="<?= h(site_url('tools.php')) ?>">Browse tools</a><a class="btn btn--secondary" href="<?= h(site_url('join.php')) ?>">Apply to join</a></div>
    </div>
    <div class="hero-visual span-6"><img src="<?= h(site_url('assets/img/General-Assembly-2026.jpg')) ?>" alt="Hygears General assembly 2026" width="1440" height="653"></div>
  </div>
</section>
<section class="block" aria-labelledby="how-h"><div class="wrap">
  <p class="t-label">Tool reservations</p><h2 id="how-h">From project idea to pickup</h2>
  <ol class="how"><li><span class="how__num">01</span><h3>Find what you need</h3><p>Check current tool and consumable availability.</p></li><li><span class="how__num">02</span><h3>Send a request</h3><p>Active members reserve with their student number and registered email.</p></li><li><span class="how__num">03</span><h3>Track and collect</h3><p>Keep your reference code and check the request status before pickup.</p></li></ol>
</div></section>
<section class="block" aria-labelledby="tools-h"><div class="wrap">
  <div class="section-head--split"><h2 id="tools-h">Available equipment</h2><a class="btn btn--secondary" href="<?= h(site_url('tools.php')) ?>">See all tools</a></div>
  <?php if ($items): ?><ul class="cards cards--4"><?php foreach ($items as $item) echo tool_card($item); ?></ul><?php else: ?><p class="empty-state">The officers are updating the inventory. Please check again soon.</p><?php endif; ?>
</div></section>
<section class="block" aria-labelledby="news-h"><div class="wrap">
  <div class="section-head--split"><h2 id="news-h">News from Hygears</h2><a class="btn btn--secondary" href="<?= h(site_url('news.php')) ?>">All news</a></div>
  <?php if ($news): ?><ul class="cards cards--3"><?php foreach ($news as $post) echo post_card($post); ?></ul><?php else: ?><p class="empty-state">There are no published stories yet.</p><?php endif; ?>
</div></section>
<?php require __DIR__ . '/includes/footer.php'; ?>
