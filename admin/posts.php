<?php
require_once dirname(__DIR__) . '/includes/app.php';
$officer = require_officer();
$pageTitle = 'News posts';
$activePage = '';
$officerPage = 'posts';
$db = app_db();

// ---------------------------------------------------------------------------
// Data queries
// ---------------------------------------------------------------------------

function fetch_posts_for_admin(mysqli $db): array {
  return $db->query('SELECT post_id,title,category,status,published_at FROM post ORDER BY COALESCE(published_at,\'1970-01-01\') DESC,post_id DESC')->fetch_all(MYSQLI_ASSOC);
}

$posts = fetch_posts_for_admin($db);
$editId = filter_input(INPUT_GET, 'edit', FILTER_VALIDATE_INT) ?: 0;
$editing = null;
if ($editId) {
  $stmt = $db->prepare('SELECT * FROM post WHERE post_id=?');
  $stmt->bind_param('i', $editId); $stmt->execute(); $editing = $stmt->get_result()->fetch_assoc(); $stmt->close();
}

require dirname(__DIR__) . '/includes/header.php';
?>
<section class="page-head"><div class="wrap"><h1>News posts</h1><p class="t-lead">Publish a story or save a draft for later editing.</p></div></section>
<section class="block"><div class="wrap">
  <?= flash_markup() ?>
  <section class="admin-section"><h2>Posts</h2><?php if (!$posts): ?><p class="empty-state">No posts yet.</p><?php else: ?><div class="table-wrap"><table class="data-table table-stack"><thead><tr><th>Title</th><th>Category</th><th>Publish date</th><th>Status</th><th>Actions</th></tr></thead><tbody><?php foreach ($posts as $post): ?><tr><td data-label="Title"><?= h($post['title']) ?></td><td data-label="Category"><?= h($post['category']) ?></td><td data-label="Publish date"><?= $post['published_at'] ? h(date('j M Y', strtotime($post['published_at']))) : '—' ?></td><td data-label="Status"><?= h(ucfirst($post['status'])) ?></td><td><div class="inline-form"><a class="btn btn--secondary btn--sm" href="<?= h(site_url('admin/posts.php?edit=' . (int)$post['post_id'])) ?>">Edit</a><form method="post" action="<?= h(site_url('backend/admin.php')) ?>"><?= csrf_field() ?><input type="hidden" name="_return" value="<?= h(site_url('admin/posts.php')) ?>"><input type="hidden" name="action" value="post_toggle"><input type="hidden" name="post_id" value="<?= (int)$post['post_id'] ?>"><button class="btn btn--secondary btn--sm" type="submit"><?= $post['status'] === 'published' ? 'Unpublish' : 'Publish' ?></button></form><?php if ($post['status'] === 'published'): ?><a class="btn btn--secondary btn--sm" href="<?= h(site_url('article.php?id=' . (int)$post['post_id'])) ?>" target="_blank" rel="noopener">View</a><?php endif; ?></div></td></tr><?php endforeach; ?></tbody></table></div><?php endif; ?></section>
  <section class="admin-section"><h2><?= $editing ? 'Edit post' : 'New post' ?></h2><form class="form form-card stack-form" method="post" action="<?= h(site_url('backend/admin.php')) ?>" enctype="multipart/form-data">
    <?= csrf_field() ?><input type="hidden" name="action" value="post_save"><input type="hidden" name="_return" value="<?= h(site_url('admin/posts.php')) ?>"><input type="hidden" name="post_id" value="<?= (int)($editing['post_id'] ?? 0) ?>">
    <div class="form-grid"><div class="field full"><label for="title">Title</label><input id="title" name="title" maxlength="150" required value="<?= h($editing['title'] ?? '') ?>"></div>
      <div class="field"><label for="category">Category</label><select id="category" name="category" required><option value="">Choose a category</option><?php foreach (['Competition','Progress report','Workshop','Announcement','Recruitment'] as $category): ?><option<?= ($editing['category'] ?? '') === $category ? ' selected' : '' ?>><?= h($category) ?></option><?php endforeach; ?></select></div>
      <div class="field"><label for="published_at">Post date</label><input id="published_at" name="published_at" type="date" required value="<?= $editing && $editing['published_at'] ? h(date('Y-m-d', strtotime($editing['published_at']))) : h(date('Y-m-d')) ?>"></div>
      <div class="field full"><label for="cover">Cover image <span class="muted">(optional)</span></label><span class="hint">JPEG, PNG, or WebP image up to 2 MB.</span><input id="cover" name="cover" type="file" accept="image/jpeg,image/png,image/webp" data-current-cover="<?= !empty($editing['cover_image']) ? '1' : '0' ?>" data-image-preview="#cover-preview"><?php if (!empty($editing['cover_image'])): ?><p class="check-row"><input type="checkbox" name="remove_cover" id="remove_cover"><label for="remove_cover">Remove current cover image</label></p><?php endif; ?><img id="cover-preview" class="post-cover-small" src="<?= !empty($editing['cover_image']) ? h(site_url($editing['cover_image'])) : '' ?>" alt="Cover preview"<?= empty($editing['cover_image']) ? ' hidden' : '' ?>></div>
      <div class="field full"><label for="cover_alt">Cover description <span class="muted">(optional unless a cover image is used)</span></label><input id="cover_alt" name="cover_alt" maxlength="255" value="<?= h($editing['cover_alt'] ?? '') ?>"<?= !empty($editing['cover_image']) ? ' required' : '' ?>><span class="hint">Required when a cover image is used.</span></div>
      <div class="field full"><label for="summary">Summary <span class="muted">(optional)</span></label><textarea id="summary" name="summary" maxlength="255" class="short"><?= h($editing['summary'] ?? '') ?></textarea></div>
      <div class="field full"><label for="body">Story</label>
        <div class="rte-wrap">
          <div class="rte-toolbar" aria-label="Formatting" role="toolbar">
            <button class="rte-btn" type="button" data-cmd="bold" title="Bold"><b>B</b></button>
            <button class="rte-btn" type="button" data-cmd="italic" title="Italic"><i>I</i></button>
            <span class="rte-sep" aria-hidden="true"></span>
            <button class="rte-btn" type="button" data-cmd="h2" title="Heading 2">H2</button>
            <button class="rte-btn" type="button" data-cmd="h3" title="Heading 3">H3</button>
            <span class="rte-sep" aria-hidden="true"></span>
            <button class="rte-btn" type="button" data-cmd="blockquote" title="Blockquote">"</button>
            <button class="rte-btn" type="button" data-cmd="ul" title="Bullet list">• List</button>
            <button class="rte-btn" type="button" data-cmd="ol" title="Numbered list">1. List</button>
            <span class="rte-sep" aria-hidden="true"></span>
            <button class="rte-btn" type="button" data-cmd="link" title="Insert link">Link</button>
            <button class="rte-btn rte-btn--image" type="button" data-cmd="image" title="Insert image">
              <svg width="16" height="16" viewBox="0 0 16 16" fill="none" aria-hidden="true"><rect x="1.5" y="2.5" width="13" height="11" rx="1.5" stroke="currentColor" stroke-width="1.4"/><circle cx="5.5" cy="6" r="1.25" stroke="currentColor" stroke-width="1.2"/><path d="M1.5 11l3.5-3.5 2.5 2.5 2-2 4 4" stroke="currentColor" stroke-width="1.3" stroke-linecap="round" stroke-linejoin="round"/></svg>
              Image
            </button>
            <input class="rte-file-input" id="rte-image-input" type="file" accept="image/jpeg,image/png,image/webp,image/gif" aria-label="Choose an image to insert" hidden>
          </div>
          <div class="rte-editor" id="body-editor" contenteditable="true" role="textbox" aria-multiline="true" aria-label="Story body" data-upload-url="<?= h(site_url('backend/admin.php')) ?>"><?= $editing && $editing['body'] !== '' ? $editing['body'] : '' ?></div>
          <p class="rte-hint" aria-live="polite" id="rte-status"></p>
        </div>
        <input type="hidden" name="body" id="body-hidden">
      </div>
      <div class="field"><label for="caption_by">Caption writer <span class="muted">(optional)</span></label><input id="caption_by" name="caption_by" maxlength="100" value="<?= h($editing['caption_by'] ?? '') ?>"></div>
      <div class="field"><label for="status">Save as</label><select id="status" name="status"><option value="draft"<?= ($editing['status'] ?? 'draft') === 'draft' ? ' selected' : '' ?>>Draft</option><option value="published"<?= ($editing['status'] ?? '') === 'published' ? ' selected' : '' ?>>Published</option></select></div>
    </div>
    <div class="btn-row"><button class="btn btn--primary" type="submit"><?= $editing ? 'Save changes' : 'Save post' ?></button><?php if ($editing): ?><a class="btn btn--secondary" href="<?= h(site_url('admin/posts.php')) ?>">Cancel edit</a><?php endif; ?></div>
  </form></section>
</div></section>
<?php require dirname(__DIR__) . '/includes/footer.php'; ?>
