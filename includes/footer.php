<?php if ($officerPage !== ''): ?>
  </div><!-- /.officer-content -->
</div><!-- /.officer-layout -->
<?php endif; ?>
</main>
<footer class="footer">
  <div class="wrap">
    <div class="grid">
      <div class="span-5 stack-4">
        <p class="footer__brand"><img src="<?= h(site_url('assets/img/hygears-logo.png')) ?>" alt="" width="40" height="40">PUP Hygears</p>
        <p class="footer__signoff">Engineering Innovation &bull; Research &bull; Technology &bull; Leadership</p>
        <p>We, the members of PUP Hygears, an academic and university-wide student
organization of the Polytechnic University of the Philippines, united by our commitment to innovation, technical excellence, leadership, service, and professional development.</p>
      </div>
      <div class="span-3">
        <h3>Contact</h3>
        <ul class="contact-list">
          <li><a href="mailto:puphygears@gmail.com">puphygears@gmail.com</a></li>
          <li><a href="https://www.facebook.com/PUPHygears" target="_blank" rel="noopener noreferrer" aria-label="PUP Hygears on Facebook">Facebook: @PUPHygears</a></li>
          <li><a href="https://www.instagram.com/puphygears" target="_blank" rel="noopener noreferrer" aria-label="PUP Hygears on Instagram">Instagram: @puphygears</a></li>
          <li><a href="https://www.linkedin.com/company/pup-hygears/" target="_blank" rel="noopener noreferrer" aria-label="PUP Hygears on LinkedIn">LinkedIn: PUP Hygears</a></li>
        </ul>
      </div>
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
