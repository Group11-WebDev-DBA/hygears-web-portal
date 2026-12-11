<?php
  declare(strict_types=1);
  require_once __DIR__ . '/includes/app.php';
  $pageTitle = 'About'; $activePage = 'about';
  require __DIR__ . '/includes/header.php';
?>
<section class="page-head"><div class="wrap grid">
  <div class="span-6 stack-5">
    <p class="t-label">About and contact</p>
    <h1>About PUP Hygears</h1>
    <p class="t-lead">The Polytechnic University of the Philippines (PUP) Hygears is a premier, university-wide organization dedicated to high-impact Research and Development. Founded in 2013, the organization serves as a multidisciplinary hub for students committed to fostering a culture of innovation and collaborative problem-solving. PUP Hygears is a consistent candidate in the Shell Eco-Marathon Asia, a prestigious global engineering competition that challenges students to design, build, and operate the world’s most energy-efficient vehicles. Notably, the organization was a recipient of the Travel Safety Award during the Shell Eco-Marathon Asia 2022. Guided by its mission to develop technically skilled and innovative leaders, PUP Hygears provides its members with essential hands-on experiences and research capabilities. Serving as a dynamic platform for aspiring innovators, PUP Hygears aims to develop its members’ potential, prepare them for academic and professional challenges, and reinforce its role as a vital contributor to the university community.</p>
  </div>
  <div class="frame frame--photo span-6"><img src="<?= h(site_url('assets/img/hygears-logo-alt-1.jpg')) ?>" alt="The PUP Hygears logo" width="1435" height="645"></div></div></section>
  <section class="block"><div class="wrap grid"><h2 class="span-4">The Committees</h2><ul class="rows span-8">
    <li>
      <h3>Finance and Operations</h3>
      <p>Manages the organization's funds, budgets, and records, and keeps day-to-day operations running smoothly, including the tool inventory and logistics for events.</p>
    </li>
    <li>
      <h3>Innovation and Research</h3>
      <p>Leads the technical work behind projects annd competitions, including vehicle design, research, testing, and preparation for competitions like the Shell Eco-marathon (SEMA).</p>
    </li>
    <li>
      <h3>Internal Affairs</h3>
      <p>Looks after the members: onboarding, attendance, welfare, and activities that build teamwork and a strong organizational culture.</p>
    </li>
    <li>
      <h3>External Affairs</h3>
      <p>Handles partnerships, sponsorships, and relationships with other organizations, schools, and industry, and represents Hygears outside the university.</p>
    </li>
    <li>
      <h3>Creative Media and Design</h3>
      <p>Produces the organization's visuals, social media content, and publicity materials, and documents its events and projects.</p>
    </li>
  </ul>
</div>
</section>
<section class="block" id="rules">
  <div class="wrap grid">
    <div class="span-4">
      <h2>Borrowing rules</h2>
    </div>
    <ol class="rows span-8">
      <li><h3>Who can borrow</h3>
        <p>Active Hygears members can reserve tools using the student number and email on their membership record.</p>
      </li>
      <li><h3>Reserve first</h3>
        <p>Submit a request and check its status. Pick up the item only after an officer approves it.</p>
      </li>
      <li><h3>Pickup</h3>
        <p>Bring your PUP ID on the approved pickup date.</p>
      </li>
      <li><h3>Return tools on time</h3>
        <p>Return tools clean and complete by the return date.</p>
      </li>
      <li>
        <h3>Consumables are used up</h3>
        <p>Take only what the project needs. Consumable items are not returned.</p>
      </li>
      <li><h3>Report damage</h3>
        <p>Tell an officer if an item is damaged or incomplete.</p>
      </li>
    </ol>
  </div>
</section>
<section class="block">
  <div class="wrap grid">
    <h2 class="span-4">Contact the officers</h2>
    <ul class="rows rows--contact span-8">
      <li>
        <span class="t-label contact-label">
          <svg viewBox="0 0 24 24" aria-hidden="true"><path fill="currentColor" d="M20 4H4c-1.1 0-2 .9-2 2v12c0 1.1.9 2 2 2h16c1.1 0 2-.9 2-2V6c0-1.1-.9-2-2-2zm0 4-8 5-8-5V6l8 5 8-5v2z"/></svg>
          Email
        </span>
        <a href="mailto:puphygears@gmail.com">puphygears@gmail.com</a>
      </li>
      <li>
        <span class="t-label contact-label">
          <svg viewBox="0 0 24 24" aria-hidden="true"><path fill="currentColor" d="M22 12c0-5.52-4.48-10-10-10S2 6.48 2 12c0 4.84 3.44 8.87 8 9.8V15H8v-3h2V9.5C10 7.57 11.57 6 13.5 6H16v3h-2c-.55 0-1 .45-1 1v2h3v3h-3v6.95c5.05-.5 9-4.76 9-9.95z"/></svg>
          Facebook
        </span>
        <a href="https://www.facebook.com/PUPHygears" target="_blank" rel="noopener noreferrer" aria-label="PUP Hygears on Facebook">@PUPHygears</a>
      </li>
      <li>
        <span class="t-label contact-label">
          <svg viewBox="0 0 24 24" aria-hidden="true"><path fill="currentColor" d="M7.8 2h8.4C19.4 2 22 4.6 22 7.8v8.4a5.8 5.8 0 0 1-5.8 5.8H7.8C4.6 22 2 19.4 2 16.2V7.8A5.8 5.8 0 0 1 7.8 2zm-.2 2A3.6 3.6 0 0 0 4 7.6v8.8C4 18.39 5.61 20 7.6 20h8.8a3.6 3.6 0 0 0 3.6-3.6V7.6C20 5.61 18.39 4 16.4 4H7.6zm9.65 1.5a1.25 1.25 0 0 1 1.25 1.25A1.25 1.25 0 0 1 17.25 8 1.25 1.25 0 0 1 16 6.75a1.25 1.25 0 0 1 1.25-1.25zM12 7a5 5 0 0 1 5 5 5 5 0 0 1-5 5 5 5 0 0 1-5-5 5 5 0 0 1 5-5zm0 2a3 3 0 0 0-3 3 3 3 0 0 0 3 3 3 3 0 0 0 3-3 3 3 0 0 0-3-3z"/></svg>
          Instagram
        </span>
        <a href="https://www.instagram.com/puphygears" target="_blank" rel="noopener noreferrer" aria-label="PUP Hygears on Instagram">@puphygears</a>
      </li>
      <li>
        <span class="t-label contact-label">
          <svg viewBox="0 0 24 24" aria-hidden="true"><path fill="currentColor" d="M19 3a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h14m-.5 15.5v-5.3a3.26 3.26 0 0 0-3.26-3.26c-.85 0-1.84.52-2.28 1.3v-1.11h-2.79v8.37h2.79v-4.93c0-.77.62-1.4 1.39-1.4a1.4 1.4 0 0 1 1.4 1.4v4.93h2.75M6.88 8.56a1.68 1.68 0 0 0 1.68-1.68c0-.93-.75-1.69-1.68-1.69a1.69 1.69 0 0 0-1.69 1.69c0 .93.76 1.68 1.69 1.68m1.39 9.94v-8.37H5.5v8.37h2.77z"/></svg>
          LinkedIn
        </span>
        <a href="https://www.linkedin.com/company/pup-hygears/" target="_blank" rel="noopener noreferrer" aria-label="PUP Hygears on LinkedIn">PUP Hygears</a>
      </li>
      <li>
        <span class="t-label contact-label">
          <svg viewBox="0 0 24 24" aria-hidden="true"><path fill="currentColor" d="M12 2C8.13 2 5 5.13 5 9c0 5.25 7 13 7 13s7-7.75 7-13c0-3.87-3.13-7-7-7zm0 9.5a2.5 2.5 0 0 1 0-5 2.5 2.5 0 0 1 0 5z"/></svg>
          Location
        </span>
        <span>Room 204, CEA Bldg., Anonas St. cor. Pureza St., Sta. Mesa, Manila</span>
      </li>
    </ul>
  </div>
</section>

<?php require __DIR__ . '/includes/footer.php'; ?>