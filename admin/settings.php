<?php
require_once dirname(__DIR__) . '/includes/app.php';
$officer = require_officer(); $pageTitle = 'Recruitment settings'; $activePage = '';
$settings = active_recruitment_settings();
$openDefault = new DateTimeImmutable('now'); $closeDefault = $openDefault->modify('+30 days');
$openValue = $settings ? date('Y-m-d\TH:i', strtotime($settings['opens_at'])) : $openDefault->format('Y-m-d\TH:i');
$closeValue = $settings ? date('Y-m-d\TH:i', strtotime($settings['closes_at'])) : $closeDefault->format('Y-m-d\TH:i');
require dirname(__DIR__) . '/includes/header.php';
?>
<section class="page-head"><div class="wrap"><p class="t-label"><a class="link" href="<?= h(site_url('admin/index.php')) ?>">← Dashboard</a></p><h1>Recruitment settings</h1><p class="t-lead">Set the active recruitment cycle and application dates.</p></div></section>
<section class="block"><div class="wrap"><div class="span-7">
  <?= flash_markup() ?>
  <form class="form form-card stack-form" method="post" action="<?= h(site_url('backend/admin.php')) ?>">
    <?= csrf_field() ?><input type="hidden" name="action" value="recruitment_save"><input type="hidden" name="_return" value="<?= h(site_url('admin/settings.php')) ?>">
    <h2 class="h3-size">Current cycle</h2>
    <div class="field"><label for="display_name">Display name</label><input id="display_name" name="display_name" maxlength="80" required value="<?= h($settings['display_name'] ?? 'ASCEND recruitment') ?>"></div>
    <div class="field"><label for="cycle_key">Cycle key</label><input id="cycle_key" name="cycle_key" maxlength="40" pattern="[A-Za-z0-9_-]{1,40}" required value="<?= h($settings['cycle_key'] ?? 'ASCEND-2026') ?>"><span class="hint">Use letters, numbers, hyphens, or underscores. New applications are grouped under this key.</span></div>
    <div class="form-grid"><div class="field"><label for="opens_at">Opens</label><input id="opens_at" name="opens_at" type="datetime-local" required value="<?= h($openValue) ?>"></div><div class="field"><label for="closes_at">Closes</label><input id="closes_at" name="closes_at" type="datetime-local" required value="<?= h($closeValue) ?>"></div></div>
    <label class="check-row"><input type="checkbox" name="is_enabled" value="1"<?= $settings && $settings['is_enabled'] ? ' checked' : '' ?>><span>Enable applications during this date range</span></label>
    <div class="btn-row"><button class="btn btn--primary" type="submit">Save recruitment settings</button></div>
  </form>
</div></div></section>
<?php require dirname(__DIR__) . '/includes/footer.php'; ?>
