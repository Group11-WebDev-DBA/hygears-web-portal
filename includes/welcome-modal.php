<dialog class="welcome" id="welcome-dialog" aria-labelledby="welcome-title"<?= !empty($showWelcomeModal) ? ' data-welcome-auto' : '' ?>>
  <div class="welcome__panel">
    <svg class="welcome__wave" viewBox="0 0 1200 420" preserveAspectRatio="none" aria-hidden="true" focusable="false">
      <defs>
        <linearGradient id="welcome-wave-back" x1="0" y1="0" x2="0" y2="1">
          <stop offset="0" stop-color="#e5534a"/>
          <stop offset="1" stop-color="#c31c15"/>
        </linearGradient>
        <linearGradient id="welcome-wave-mid" x1="0" y1="0" x2="1" y2="1">
          <stop offset="0" stop-color="#d7261e"/>
          <stop offset="1" stop-color="#8f1511"/>
        </linearGradient>
        <linearGradient id="welcome-wave-front" x1="0" y1="0" x2="0" y2="1">
          <stop offset="0" stop-color="#b51e17"/>
          <stop offset="1" stop-color="#5e0d10"/>
        </linearGradient>
      </defs>
      <path d="M0 236 C 150 150 320 142 470 205 C 620 268 700 300 850 246 C 990 196 1080 178 1200 206 L 1200 420 L 0 420 Z" fill="url(#welcome-wave-back)" opacity="0.5"/>
      <path d="M0 300 C 170 228 340 212 500 262 C 660 312 780 338 920 298 C 1040 264 1120 250 1200 276 L 1200 420 L 0 420 Z" fill="url(#welcome-wave-mid)" opacity="0.65"/>
      <path d="M0 352 C 160 302 320 292 480 322 C 640 352 760 382 900 356 C 1030 332 1120 320 1200 336 L 1200 420 L 0 420 Z" fill="url(#welcome-wave-front)" opacity="0.55"/>
    </svg>
    <button class="welcome__close" type="button" data-welcome-close aria-label="Close welcome dialog">
      <svg width="18" height="18" viewBox="0 0 18 18" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><path d="M4 4l10 10M14 4L4 14"/></svg>
    </button>
    <header class="welcome__head">
      <p class="welcome__eyebrow">Welcome to</p>
      <h2 id="welcome-title">PUP Hygears</h2>
      <p class="welcome__lead">Please click or tap the option that matches what you need.</p>
    </header>
    <div class="welcome__body">
      <div class="welcome__brand">
        <img src="<?= h(site_url('assets/img/hygears-logo.png')) ?>" alt="PUP Hygears logo" width="222" height="224">
      </div>
      <nav class="welcome__actions" aria-label="Welcome options">
        <a class="welcome__action is-active" href="<?= h(site_url('attendance.php')) ?>" autofocus>
          <svg class="welcome__icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M9 4H7a2 2 0 0 0-2 2v13a2 2 0 0 0 2 2h10a2 2 0 0 0 2-2V6a2 2 0 0 0-2-2h-2"/><path d="M9 4V3h6v1"/><path d="m9 14 2 2 4-4"/></svg>
          <span>Mark my attendance</span>
        </a>
        <a class="welcome__action welcome__action--secondary" href="<?= h(site_url('admin/login.php')) ?>">
          <svg class="welcome__icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="8" r="4"/><path d="M4 21a8 8 0 0 1 16 0"/></svg>
          <span>Officer sign in</span>
        </a>
        <button class="welcome__action welcome__action--secondary" type="button" data-welcome-close>
          <svg class="welcome__icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M2 12s3.6-6 10-6 10 6 10 6-3.6 6-10 6S2 12 2 12Z"/><circle cx="12" cy="12" r="3"/></svg>
          <span>Just look around</span>
        </button>
      </nav>
    </div>
  </div>
</dialog>
