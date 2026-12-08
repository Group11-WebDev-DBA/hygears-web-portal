<?php
declare(strict_types=1);
require_once __DIR__ . '/includes/app.php';
$pageTitle = 'Apply to join'; $activePage = 'join';
$old = pull_form_input('join');
$settings = active_recruitment_settings();
$now = new DateTimeImmutable('now');
$isOpen = $settings && (bool)$settings['is_enabled'] && $now >= new DateTimeImmutable($settings['opens_at']) && $now <= new DateTimeImmutable($settings['closes_at']);
require __DIR__ . '/includes/header.php';
?>
<section class="page-head"><div class="wrap"><p class="t-label">Membership</p><h1>Apply to join PUP Hygears</h1><p class="t-lead">Learn through research, design, and hands-on work on the Luna series and other projects.</p><?php if ($isOpen): ?><p class="season"><span class="badge badge--done">Applications open</span> <?= h($settings['display_name']) ?> · closes <?= h(date('j M Y', strtotime($settings['closes_at']))) ?></p><?php else: ?><p class="season"><span class="badge badge--declined">Applications closed</span> Follow Hygears for the next recruitment cycle.</p><?php endif; ?></div></section>
<section class="block"><div class="wrap grid"><div class="span-7">
  <?= flash_markup() ?>
  <?php if ($isOpen): ?>
  <form class="form form-card" method="post" action="<?= h(site_url('backend/public.php')) ?>" novalidate>
    <?= csrf_field() ?><input type="hidden" name="action" value="application">
    <h2 class="h3-size">Membership application</h2>
    <div class="form-grid">
      <div class="field"><label for="first_name">First name</label><input id="first_name" name="first_name" autocomplete="given-name" maxlength="50" required value="<?= h($old['first_name'] ?? '') ?>"></div>
      <div class="field"><label for="last_name">Last name</label><input id="last_name" name="last_name" autocomplete="family-name" maxlength="50" required value="<?= h($old['last_name'] ?? '') ?>"></div>
      <div class="field"><label for="student_number">Student number</label><input id="student_number" name="student_number" pattern="\d{4}-\d{5}-[A-Za-z]{2}-\d" maxlength="20" required placeholder="2023-00123-MN-0" value="<?= h($old['student_number'] ?? '') ?>"></div>
      <div class="field"><label for="email">Email</label><input id="email" name="email" type="email" autocomplete="email" maxlength="100" required value="<?= h($old['email'] ?? '') ?>"></div>
      <div class="field"><label for="contact_number">Contact number <span class="muted">(optional)</span></label><input id="contact_number" name="contact_number" type="tel" autocomplete="tel" maxlength="20" pattern="[0-9+(). -]{7,20}" value="<?= h($old['contact_number'] ?? '') ?>"></div>
      <div class="field"><label for="facebook_url">Facebook profile link <span class="muted">(optional)</span></label><input id="facebook_url" name="facebook_url" type="url" maxlength="255" placeholder="https://www.facebook.com/your.profile" value="<?= h($old['facebook_url'] ?? '') ?>"></div>
      <div class="field"><label for="course">Course</label><input id="course" name="course" maxlength="100" required placeholder="BS Mechanical Engineering" value="<?= h($old['course'] ?? '') ?>"></div>
      <div class="field"><label for="year_section">Year and section</label><input id="year_section" name="year_section" maxlength="30" required placeholder="2-1" value="<?= h($old['year_section'] ?? '') ?>"></div>
      <div class="field full"><label for="committee">Preferred committee</label><select id="committee" name="committee" required><option value="">Choose a committee</option><?php foreach (['Finance and Operations','Internal Affairs','Innovation and Research','External Affairs','Creative Media and Design'] as $committee): ?><option<?= ($old['committee'] ?? '') === $committee ? ' selected' : '' ?>><?= h($committee) ?></option><?php endforeach; ?></select></div>
      <div class="field full"><label for="reason">Reason for joining</label><span class="hint">At least 30 characters: what you want to learn or contribute.</span><textarea id="reason" name="reason" minlength="30" maxlength="3000" required><?= h($old['reason'] ?? '') ?></textarea></div>
    </div>
    <div class="btn-row"><button class="btn btn--primary" type="submit">Send application</button></div>
    <p class="form-note">Officers will review the application and contact you at the email provided.</p>
  </form>
  <?php else: ?><div class="form-card season-closed"><h2 class="h3-size">No applications are being accepted</h2><p>Check Hygears news or social channels for the next recruitment announcement.</p></div><?php endif; ?>
</div><aside class="span-4 start-9 stack-5"><div class="frame frame--photo"><img src="<?= h(site_url('assets/img/General-Assembly-2026.jpg')) ?>" alt="Hygears General assembly 2026" width="1435" height="645" loading="lazy"></div><h2 class="h3-size">The five committees</h2><ul class="rows"><li>Finance and Operations</li><li>Internal Affairs</li><li>Innovation and Research</li><li>External Affairs</li><li>Creative Media and Design</li></ul></aside></div></section>
<?php require __DIR__ . '/includes/footer.php'; ?>
