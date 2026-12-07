# Backend

`public.php` handles public reservation and membership-application form submissions. `auth.php` handles officer login/logout. `admin.php` handles officer request, application, inventory, post, recruitment, member-role, and officer-invitation actions. Reusable database, session, CSRF, validation, email, and rendering helpers live in `includes/`; public page entry points remain at the project root for XAMPP compatibility.

Create the first approving officer account from the project folder with `C:\xampp\php\php.exe backend\create-officer.php <student-number> <email>`. This CLI-only command verifies that the person is an active member with an approving role, generates a random initial password, and stores only its `password_hash()` result. It does not seed a default account.

All state changes use POST and CSRF tokens. SQL statements use prepared parameters. Officer handlers re-check the active member and approving role for each request. Accepting an application runs in a transaction: it creates or links an active member record with the ordinary `Member` role and records the link on the application. Applicants provide first and last names; phone and Facebook profile links are optional. Legacy accepted applications show a suggested split of the old full name for officer review. Uploads are type and size checked and placed under `uploads/`.

Approver role changes are audited. The handlers lock role rows to serialize concurrent changes, block self-role edits and removing the last active approver, and revoke unused setup links when a member is demoted. To invite/reset an officer login, the mailer hashes a random one-time token in `officer_invite`; only the recipient's successful password setup can activate the account. Email requires PHPMailer (`composer install`) plus HTTPS `APP_PUBLIC_URL` and SMTP settings in private config. SMTP failure rolls back the role or invitation action. Setup pages set `Referrer-Policy: no-referrer` and password hashes use PHP `password_hash()`.

The HTML files in `frontend-static-prototype/` are reference prototypes only; they submit to no backend and save demonstration data in browser `localStorage`.
