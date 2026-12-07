<?php
if (!isset($pageTitle)) $pageTitle = 'PUP Hygears';
if (!isset($activePage)) $activePage = '';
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
<body>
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
      <a class="nav__link nav__sheet-only" href="<?= h(site_url('admin/index.php')) ?>">Officers</a>
      <a class="btn btn--primary nav__sheet-only" href="<?= h(site_url('reserve.php')) ?>">Reserve a tool</a>
    </nav>
    <div class="nav__actions">
      <a class="nav__link" href="<?= h(site_url('admin/index.php')) ?>">Officers</a>
      <a class="btn btn--primary" href="<?= h(site_url('reserve.php')) ?>">Reserve a tool</a>
      <button class="nav__toggle" type="button" aria-expanded="false" aria-controls="site-menu" aria-label="Menu"><svg width="18" height="18" viewBox="0 0 18 18" aria-hidden="true"><path d="M2 5h14M2 13h14" stroke="currentColor" stroke-width="1.6" stroke-linecap="round"/></svg></button>
    </div>
  </div>
</header>
<main id="top">
