<?php
if (!isset($pageTitle)) $pageTitle = 'PUP Hygears';
if (!isset($activePage)) $activePage = '';
if (!isset($officerPage)) $officerPage = '';
$isAdminPage = $isAdminPage ?? false;
$pageBase = APP_BASE_URL;
?>
<!doctype html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <meta name="theme-color" content="#ffffff">
  <title><?= h($pageTitle) ?> | PUP Hygears</title>
  <link rel="icon" href="<?= h(site_url('assets/img/hygears-logo.png')) ?>" type="image/png">
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Host+Grotesk:wght@400;500;600;700&amp;display=swap" rel="stylesheet">
  <link rel="stylesheet" href="<?= h(site_url('assets/css/style.css?v=' . filemtime(__DIR__ . '/../assets/css/style.css'))) ?>">
  <link rel="stylesheet" href="<?= h(site_url('assets/css/site.css?v=' . filemtime(__DIR__ . '/../assets/css/site.css'))) ?>">
</head>
<body<?= $officerPage !== '' ? ' class="is-officer"' : '' ?>>
<header class="nav">
  <div class="wrap nav__bar">
    <a class="skip-link" href="#top">Skip to content</a>
    <a class="nav__logo" href="<?= h(site_url('index.php')) ?>"><img src="<?= h(site_url('assets/img/hygears-logo.png')) ?>" alt="" width="32" height="32">PUP Hygears</a>
    <nav class="nav__links" id="site-menu" aria-label="Main">
      <a class="nav__link" href="<?= h(site_url('index.php')) ?>"<?= $activePage === 'home' ? ' aria-current="page"' : '' ?>>Home</a>
      <a class="nav__link" href="<?= h(site_url('news.php')) ?>"<?= $activePage === 'news' ? ' aria-current="page"' : '' ?>>News</a>
      <a class="nav__link" href="<?= h(site_url('tools.php')) ?>"<?= $activePage === 'tools' ? ' aria-current="page"' : '' ?>>Tools</a>
      <a class="nav__link" href="<?= h(site_url('track.php')) ?>"<?= $activePage === 'track' ? ' aria-current="page"' : '' ?>>Track</a>
      <a class="nav__link" href="<?= h(site_url('join.php')) ?>"<?= $activePage === 'join' ? ' aria-current="page"' : '' ?>>Join</a>
      <a class="nav__link" href="<?= h(site_url('about.php')) ?>"<?= $activePage === 'about' ? ' aria-current="page"' : '' ?>>About</a>
      <a class="nav__link nav__sheet-only" href="<?= h(site_url('admin/index.php')) ?>"<?= $officerPage !== '' ? ' aria-current="true"' : '' ?>>Officers</a>
      <a class="btn btn--primary nav__sheet-only" href="<?= h(site_url('reserve.php')) ?>">Reserve a tool</a>
    </nav>
    <div class="nav__actions">
      <a class="nav__link" href="<?= h(site_url('admin/index.php')) ?>"<?= $officerPage !== '' ? ' aria-current="true"' : '' ?>>Officers</a>
      <a class="btn btn--primary" href="<?= h(site_url('reserve.php')) ?>">Reserve a tool</a>
      <button class="nav__toggle" type="button" aria-expanded="false" aria-controls="site-menu" aria-label="Menu"><svg class="nav__icon-open" width="18" height="18" viewBox="0 0 18 18" aria-hidden="true"><path d="M2 5h14M2 13h14" stroke="currentColor" stroke-width="1.6" stroke-linecap="round"/></svg><svg class="nav__icon-close" width="18" height="18" viewBox="0 0 18 18" aria-hidden="true"><path d="M4 4l10 10M14 4L4 14" stroke="currentColor" stroke-width="1.6" stroke-linecap="round"/></svg></button>
    </div>
  </div>
</header>
<main id="top">
<?php if ($officerPage !== ''): ?>
<div class="officer-layout">
  <nav class="officer-sidebar" id="officer-sidebar" aria-label="Officer pages">
    <button class="officer-sidebar__toggle" type="button" aria-expanded="true" aria-controls="officer-sidebar-list" aria-label="Collapse sidebar">
      <svg class="officer-sidebar__toggle-icon" width="18" height="18" viewBox="0 0 18 18" aria-hidden="true"><path d="M2 5h14M2 9h14M2 13h14" stroke="currentColor" stroke-width="1.6" stroke-linecap="round"/></svg>
      <span class="officer-sidebar__toggle-label">Menu</span>
    </button>
    <ul class="officer-sidebar__list" id="officer-sidebar-list" role="list">
      <li>
        <a class="officer-sidebar__link" href="<?= h(site_url('admin/index.php')) ?>"<?= $officerPage === 'dashboard' ? ' aria-current="page"' : '' ?>>
          <svg class="officer-sidebar__icon" viewBox="0 0 20 20" fill="none" aria-hidden="true"><rect x="2.5" y="2.5" width="6" height="6" rx="1.5" stroke="currentColor" stroke-width="1.6"/><rect x="11.5" y="2.5" width="6" height="6" rx="1.5" stroke="currentColor" stroke-width="1.6"/><rect x="2.5" y="11.5" width="6" height="6" rx="1.5" stroke="currentColor" stroke-width="1.6"/><rect x="11.5" y="11.5" width="6" height="6" rx="1.5" stroke="currentColor" stroke-width="1.6"/></svg>
          <span class="officer-sidebar__label">Dashboard</span>
        </a>
      </li>
      <li>
        <a class="officer-sidebar__link" href="<?= h(site_url('admin/inventory.php')) ?>"<?= $officerPage === 'inventory' ? ' aria-current="page"' : '' ?>>
          <svg class="officer-sidebar__icon" viewBox="0 0 20 20" fill="none" aria-hidden="true"><path d="M3 6h14M3 10h14M3 14h9" stroke="currentColor" stroke-width="1.6" stroke-linecap="round"/></svg>
          <span class="officer-sidebar__label">Inventory</span>
        </a>
      </li>
      <li>
        <a class="officer-sidebar__link" href="<?= h(site_url('admin/applications.php')) ?>"<?= $officerPage === 'applications' ? ' aria-current="page"' : '' ?>>
          <svg class="officer-sidebar__icon" viewBox="0 0 20 20" fill="none" aria-hidden="true"><rect x="4" y="2.5" width="12" height="15" rx="1.5" stroke="currentColor" stroke-width="1.6"/><path d="M7 7h6M7 10h6M7 13h3" stroke="currentColor" stroke-width="1.6" stroke-linecap="round"/></svg>
          <span class="officer-sidebar__label">Applications</span>
        </a>
      </li>
      <li>
        <a class="officer-sidebar__link" href="<?= h(site_url('admin/members.php')) ?>"<?= $officerPage === 'members' ? ' aria-current="page"' : '' ?>>
          <svg class="officer-sidebar__icon" viewBox="0 0 20 20" fill="none" aria-hidden="true"><circle cx="8" cy="7" r="3" stroke="currentColor" stroke-width="1.6"/><path d="M2 17c0-3.314 2.686-5 6-5s6 1.686 6 5" stroke="currentColor" stroke-width="1.6" stroke-linecap="round"/><circle cx="15" cy="7" r="2" stroke="currentColor" stroke-width="1.6"/><path d="M18 17c0-2.209-1.343-3.5-3-4" stroke="currentColor" stroke-width="1.6" stroke-linecap="round"/></svg>
          <span class="officer-sidebar__label">Members</span>
        </a>
      </li>
      <li>
        <a class="officer-sidebar__link" href="<?= h(site_url('admin/posts.php')) ?>"<?= $officerPage === 'posts' ? ' aria-current="page"' : '' ?>>
          <svg class="officer-sidebar__icon" viewBox="0 0 20 20" fill="none" aria-hidden="true"><path d="M4 5.5h12M4 9.5h12M4 13.5h7" stroke="currentColor" stroke-width="1.6" stroke-linecap="round"/></svg>
          <span class="officer-sidebar__label">Posts</span>
        </a>
      </li>
      <li>
        <a class="officer-sidebar__link" href="<?= h(site_url('admin/attendance.php')) ?>"<?= $officerPage === 'attendance' ? ' aria-current="page"' : '' ?>>
          <svg class="officer-sidebar__icon" viewBox="0 0 20 20" fill="none" aria-hidden="true"><rect x="3" y="4" width="14" height="13" rx="1.5" stroke="currentColor" stroke-width="1.6"/><path d="M3 8.5h14M7 2v4M13 2v4" stroke="currentColor" stroke-width="1.6" stroke-linecap="round"/></svg>
          <span class="officer-sidebar__label">Attendance</span>
        </a>
      </li>
      <li>
        <a class="officer-sidebar__link" href="<?= h(site_url('admin/settings.php')) ?>"<?= $officerPage === 'settings' ? ' aria-current="page"' : '' ?>>
          <svg class="officer-sidebar__icon" viewBox="0 0 20 20" fill="none" aria-hidden="true"><circle cx="10" cy="10" r="2.5" stroke="currentColor" stroke-width="1.6"/><path d="M10 2v2M10 16v2M2 10h2M16 10h2M4.93 4.93l1.41 1.41M13.66 13.66l1.41 1.41M4.93 15.07l1.41-1.41M13.66 6.34l1.41-1.41" stroke="currentColor" stroke-width="1.6" stroke-linecap="round"/></svg>
          <span class="officer-sidebar__label">Recruitment</span>
        </a>
      </li>
      <li>
        <a class="officer-sidebar__link" href="<?= h(site_url('admin/password.php')) ?>"<?= $officerPage === 'password' ? ' aria-current="page"' : '' ?>>
          <svg class="officer-sidebar__icon" viewBox="0 0 20 20" fill="none" aria-hidden="true"><rect x="5" y="9" width="10" height="8.5" rx="1.5" stroke="currentColor" stroke-width="1.6"/><path d="M7.5 9V6.5a2.5 2.5 0 0 1 5 0V9" stroke="currentColor" stroke-width="1.6" stroke-linecap="round"/></svg>
          <span class="officer-sidebar__label">Password</span>
        </a>
      </li>
    </ul>
  </nav>
  <div class="officer-content">
<?php endif; ?>
