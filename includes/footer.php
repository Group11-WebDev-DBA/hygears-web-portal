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
          <li></li>
          <li>
            <a href="mailto:puphygears@gmail.com">
              <svg viewBox="0 0 24 24" aria-hidden="true"><path fill="currentColor" d="M20 4H4c-1.1 0-2 .9-2 2v12c0 1.1.9 2 2 2h16c1.1 0 2-.9 2-2V6c0-1.1-.9-2-2-2zm0 4-8 5-8-5V6l8 5 8-5v2z"/></svg>
              <span>puphygears@gmail.com</span>
            </a>
          </li>
          <li>
            <a href="https://facebook.com" target="_blank" rel="noopener noreferrer" aria-label="PUP Hygears on Facebook">
              <svg viewBox="0 0 24 24" aria-hidden="true"><path fill="currentColor" d="M22 12c0-5.52-4.48-10-10-10S2 6.48 2 12c0 4.84 3.44 8.87 8 9.8V15H8v-3h2V9.5C10 7.57 11.57 6 13.5 6H16v3h-2c-.55 0-1 .45-1 1v2h3v3h-3v6.95c5.05-.5 9-4.76 9-9.95z"/></svg>
              <span>@PUPHygears</span>
            </a>
          </li>
          <li>
            <a href="https://instagram.com" target="_blank" rel="noopener noreferrer" aria-label="PUP Hygears on Instagram">
              <svg viewBox="0 0 24 24" aria-hidden="true"><path fill="currentColor" d="M7.8 2h8.4C19.4 2 22 4.6 22 7.8v8.4a5.8 5.8 0 0 1-5.8 5.8H7.8C4.6 22 2 19.4 2 16.2V7.8A5.8 5.8 0 0 1 7.8 2zm-.2 2A3.6 3.6 0 0 0 4 7.6v8.8C4 18.39 5.61 20 7.6 20h8.8a3.6 3.6 0 0 0 3.6-3.6V7.6C20 5.61 18.39 4 16.4 4H7.6zm9.65 1.5a1.25 1.25 0 0 1 1.25 1.25A1.25 1.25 0 0 1 17.25 8 1.25 1.25 0 0 1 16 6.75a1.25 1.25 0 0 1 1.25-1.25zM12 7a5 5 0 0 1 5 5 5 5 0 0 1-5 5 5 5 0 0 1-5-5 5 5 0 0 1 5-5zm0 2a3 3 0 0 0-3 3 3 3 0 0 0 3 3 3 3 0 0 0 3-3 3 3 0 0 0-3-3z"/></svg>
              <span>@puphygears</span>
            </a>
          </li>
          <li>
            <a href="https://linkedin.com" target="_blank" rel="noopener noreferrer" aria-label="PUP Hygears on LinkedIn">
              <svg viewBox="0 0 24 24" aria-hidden="true"><path fill="currentColor" d="M19 3a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h14m-.5 15.5v-5.3a3.26 3.26 0 0 0-3.26-3.26c-.85 0-1.84.52-2.28 1.3v-1.11h-2.79v8.37h2.79v-4.93c0-.77.62-1.4 1.39-1.4a1.4 1.4 0 0 1 1.4 1.4v4.93h2.75M6.88 8.56a1.68 1.68 0 0 0 1.68-1.68c0-.93-.75-1.69-1.68-1.69a1.69 1.69 0 0 0-1.69 1.69c0 .93.76 1.68 1.69 1.68m1.39 9.94v-8.37H5.5v8.37h2.77z"/></svg>
              <span>PUP Hygears</span>
            </a>
          </li>
          <li class="contact-location">
            <svg viewBox="0 0 24 24" aria-hidden="true"><path fill="currentColor" d="M12 2C8.13 2 5 5.13 5 9c0 5.25 7 13 7 13s7-7.75 7-13c0-3.87-3.13-7-7-7zm0 9.5a2.5 2.5 0 0 1 0-5 2.5 2.5 0 0 1 0 5z"/></svg>
            <span>Room 204, CEA Bldg., PUP Sta. Mesa, Manila</span>
          </li>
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
