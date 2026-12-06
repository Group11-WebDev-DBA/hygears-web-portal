</main>
<footer class="footer">
  <div class="wrap">
    <div class="footer__cta">
      <div><h2>Need a tool for your project?</h2><p>Browse the equipment, send a reservation, and track it with your reference.</p></div>
      <a class="btn btn--primary" href="<?= h(site_url('tools.php')) ?>">Browse tools</a>
    </div>
    <div class="grid">
      <div class="span-5 stack-4">
        <p class="footer__brand"><img src="<?= h(site_url('assets/img/hygears-logo.png')) ?>" alt="" width="40" height="40">PUP Hygears</p>
        <p class="footer__signoff">Engineering Innovation &bull; Research &bull; Technology &bull; Leadership</p>
        <p>Student research organization of the Polytechnic University of the Philippines, Sta. Mesa, Manila</p>
      </div>
      <div class="span-3"><h3>Contact</h3><ul>
        <li><a href="https://www.facebook.com/PUPHygears">Facebook: PUPHygears</a></li>
        <li><a href="https://www.instagram.com/puphygears">Instagram: puphygears</a></li>
        <li><a href="mailto:puphygears@gmail.com">puphygears@gmail.com</a></li>
      </ul></div>
      <div class="span-3"><h3>Borrow</h3><ul>
        <li><a href="<?= h(site_url('tools.php')) ?>">Tools</a></li>
        <li><a href="<?= h(site_url('reserve.php')) ?>">Reserve</a></li>
        <li><a href="<?= h(site_url('track.php')) ?>">Track a request</a></li>
        <li><a href="<?= h(site_url('about.php#rules')) ?>">Borrowing rules</a></li>
      </ul></div>
    </div>
    <p class="footer__bottom">#GEARINGUpTowardExcellence</p>
  </div>
</footer>
<?php require __DIR__ . '/welcome-modal.php'; ?>
<script src="<?= h(site_url('assets/js/site.js?v=' . filemtime(__DIR__ . '/../assets/js/site.js'))) ?>" defer></script>
</body>
</html>
