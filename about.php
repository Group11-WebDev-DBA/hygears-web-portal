<?php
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
</ul></div></section>
<section class="block"><div class="wrap grid"><h2 class="span-4">Contact the officers</h2><ul class="rows rows--contact span-8"><li><span class="t-label">Facebook</span><a href="https://www.facebook.com/PUPHygears">PUPHygears</a></li><li><span class="t-label">Instagram</span><a href="https://www.instagram.com/puphygears">puphygears</a></li><li><span class="t-label">Email</span><a href="mailto:puphygears@gmail.com">puphygears@gmail.com</a></li>
<li><span class="t-label">Linkedin</span><a href="https://www.linkedin.com/company/pup-hygears/">Linkedin: PUP Hygears</a></li></ul></div></section>
<?php require __DIR__ . '/includes/footer.php'; ?>