# Hygears Web Portal: Project Guide

This guide describes how the checked-in PHP application is organized and how its main workflows fit together. It complements the root [README](README.md), which is the step-by-step local XAMPP setup guide. Database definitions and setup are in [database/README.md](database/README.md), and the shared helpers and backend pages have shorter notes in their own directories.

## 1. Project at a glance

PUP Hygears is a PHP and MySQL/MariaDB website for a student research organization at Polytechnic University of the Philippines, Sta. Mesa. The application combines a public site with tools for officers to maintain inventory, process reservations, review membership applications, publish news, record attendance, and set recruitment dates.

The live site is server-rendered PHP. Apache serves the PHP entry points from the project root and `admin/`; those pages use MySQLi to read and write the `hygears_db` database. `composer.json` requires PHP 8.1 or newer and PHPMailer. Run `composer install` so officer setup email can load that library. There is no npm build step. `frontend-static-prototype/` is an older, separate HTML demonstration and is not connected to PHP or the database.

## 2. Runtime and configuration

### Requirements

- Windows with XAMPP (Apache, PHP 8.1 or newer, and MySQL/MariaDB).
- PHP with the `mysqli` extension enabled. The application also uses standard PHP functions/extensions such as sessions, JSON, and password hashing; the application code uses `mb_strlen` for some validation. Composer is required only to install PHPMailer.
- MySQL or MariaDB compatible with the SQL features used by `database/hygears.sql` (including views, triggers, stored procedures, and `RANDOM_BYTES`).
- A browser. MySQL Workbench or phpMyAdmin is optional and useful for importing SQL and inspecting the local database.

### Configuration path

The project root `config.php` supplies `$DB_HOST`, `$DB_USER`, `$DB_PASS`, `$DB_NAME`, and `$DB_PORT`. The same private file can set `$APP_PUBLIC_URL`, `$SMTP_HOST`, `$SMTP_PORT`, `$SMTP_ENCRYPTION`, `$SMTP_USERNAME`, `$SMTP_PASSWORD`, `$SMTP_FROM_ADDRESS`, and `$SMTP_FROM_NAME` for officer invitation email. `includes/db.php` loads `config.php` by default, or the file named by the `HYGEARS_CONFIG_PATH` environment variable, and creates the shared MySQLi connection. Use `config.example.php` as the template and set the same port and credentials used by the XAMPP database that imported the schema. The example currently uses port `3307`, but this is specific to the original development setup; verify the local XAMPP port instead of assuming it.

The root README documents the complete install, import, first officer setup, and troubleshooting steps. The short version is: start Apache and MySQL in XAMPP, import `database/hygears.sql`, configure `config.php`, and browse to `http://localhost/<project-folder>/`.

### Important environment boundary

The database and uploaded files are local to each developer's machine. GitHub contains the PHP/HTML/CSS/JS source and schema, not the records entered in a developer's database. Do not commit local credentials, SQL data exports, real member/application records, officer passwords, or private uploads. Use synthetic records for development.

## 3. Application map

| Path | Responsibility |
| --- | --- |
| `index.php`, `about.php`, `tools.php`, `news.php`, `article.php`, `join.php`, `reserve.php`, `track.php`, `attendance.php` | Public, database-backed PHP pages. `attendance.php` is the member QR check-in page. |
| `officer-invite.php` | Officer password-setup page linked from invitation emails. Renders a form, validates the one-time token, and handles its own POST to set the officer's initial password. |
| `admin/` | Officer login and protected management pages for requests, applications, members, inventory, posts, attendance, recruitment settings, and the officer password. |
| `backend/public.php` | POST handler for reservation, membership application, and attendance check-in submissions. |
| `backend/auth.php` | Officer login and logout handling. |
| `backend/admin.php` | POST dispatcher for officer management actions. Each action is implemented in `includes/admin/`. |
| `backend/create-officer.php` | CLI-only initial officer account bootstrap. |
| `includes/app.php` | Shared application helpers: session, CSRF, database accessor, authorization, validation, rendering, request references, stock, flashes, and redirects. |
| `includes/admin/` | Officer action handlers grouped by feature: roles, requests, applications, inventory, posts, recruitment, attendance, and password. |
| `includes/officer-invites.php` | Officer setup-token creation and PHPMailer delivery. |
| `includes/db.php` | Database configuration loader (`config.php` or `HYGEARS_CONFIG_PATH`) and MySQLi connection. |
| `includes/header.php`, `includes/footer.php`, `includes/welcome-modal.php` | Shared page chrome. Pages set `$pageTitle` and `$activePage` before including the header. Officer pages also set `$officerPage`. |
| `assets/css/` | `style.css` and `site.css`, both linked from the shared header. |
| `assets/js/` | `site.js` is loaded by the live PHP pages (navigation, welcome dialog, form and image preview). `attendance-qr.js` draws the officer QR code. `app.js` is the older prototype script and is not referenced by PHP pages. Server-side PHP remains authoritative for validation. |
| `assets/img/` | Tracked public brand, team, and tool images. |
| `uploads/` | Officer-uploaded images stored on the local server. The directory is kept in Git with `.gitkeep` and `.htaccess` (which blocks directory listing and script execution inside `uploads/`). Officer-uploaded images are ignored by Git and live only on the local server. |
| `database/hygears.sql` | Canonical schema, repeatable migration logic, triggers, views, and baseline lookup values. |
| `frontend-static-prototype/` | Older HTML prototype. Treat as a visual/workflow reference only. |
| `README.md` | XAMPP setup, first officer bootstrap, feature overview, security/data-sharing guidance, and troubleshooting. |
| `ui-requirements.md` | Interface checklist derived from project coursework. |
| `Start Tunnel.bat` | Root-level convenience shortcut that runs `deploy\portal\start-portal-tunnel.ps1`. Equivalent to the PowerShell command documented in `deploy/README.md`. |

Root PHP files are intentional: the site uses plain paths under XAMPP `htdocs`, rather than a framework router or a public document-root subdirectory.

## 4. Public pages and workflows

### Home

`index.php` shows the organization introduction, a short reservation flow, up to four available items, and the three latest published posts. Item availability comes from the database stock view; news comes from posts whose status is published and whose publish time has arrived.

### Tools catalogue

`tools.php` lists active inventory with available stock. It supports text search by item name/description, category filtering, and item type filtering (`tool` or `consumable`). The catalogue reads the `v_item_stock` view and links available items into the reservation flow.

### Reservation submission

`reserve.php` displays currently active, in-stock items and collects the selected item, quantity, pickup date, optional tool return date, purpose, student number, and member email. `backend/public.php` then:

1. Requires POST and a valid CSRF token.
2. Validates the fields again on the server.
3. Looks up an active member by student number and registered email.
4. Confirms the item is active and enough stock remains while holding a transaction lock.
5. Creates a pending `item_request` and its `request_line` in a transaction with a random tracking reference.
6. Commits and shows the reference to the requester.

The form currently creates one item line per request. A reservation does not immediately subtract stock at submission time. The stock view accounts for inventory and request lifecycle; officers approve before pickup. A tool request needs a return date on or after pickup; a consumable does not.

### Tracking

`track.php` accepts a request code in the form `HYG-<year>-<32 hex characters>`. It displays the status, pickup date, and item details for a matching request. The reference is a bearer secret: anyone who has it can see these details, so users should keep it private. Tracking does not ask for a login or member verification.

The stored statuses are `pending`, `approved`, `picked_up`, `rejected`, and `completed`. `request_status_label()` labels `rejected` as "Declined" and `completed` as "Returned / completed". The public tracking help text describes the normal approved-to-pickup-to-return flow; the database calls the returned terminal state `completed`.

### News

`news.php` lists only published posts with a publish date no later than today and supports category filtering. `article.php?id=<post_id>` displays an individual published post; unavailable/unpublished posts return HTTP 404. New posts store sanitised HTML from the officer editor (`sanitise_post_html()`). `render_post_body()` prints that HTML as stored, and still turns older plain-text bodies into escaped paragraphs.

### Membership applications

`join.php` shows the application form only while the enabled recruitment cycle is within its opening and closing timestamps. The backend repeats this check when submitted. Applications capture a student number, name, email, optional contact/Facebook link, course, year/section, preferred committee, and reason. The student number is unique per recruitment cycle; duplicate submissions are reported as a user-facing validation error.

The five allowed committee values are defined in both the application form and backend validation. When an officer accepts an application, the backend links the application to an existing member or creates an active member with the ordinary `Member` role. Acceptance and member creation are handled together transactionally.

### About

`about.php` contains organization information, borrowing rules, and contact/social links. These are static page contents rather than database records.

### Attendance check-in

`attendance.php?t=<token>` is the member check-in page for one officer-opened QR session. The token is 32 hexadecimal characters. The page shows the form only while the matching `attendance_session` is open (not closed, and the current time is between `opens_at` and `closes_at`). Submitting posts `attendance_checkin` to `backend/public.php` with the student number and the email stored for an active member. The handler records one `attendance` row for that session. A duplicate scan for the same member and session is rejected.

## 5. Officer area

The officer pages require an authenticated session. `require_officer()` resolves the officer account to its member record and checks that the member is active and has a role with `can_approve = 1`. Management actions also use POST, CSRF validation, prepared statements, server-side validation, and authorization checks.

| Page | Purpose |
| --- | --- |
| `admin/login.php` | Sign in with the officer email and password. |
| `admin/index.php` | Officer dashboard and queue overview. |
| `admin/applications.php` | Review applications and accept/reject or update application status. |
| `admin/inventory.php` | Add/edit/deactivate/reactivate inventory, adjust stock, restock consumables, and inspect recent adjustments. |
| `admin/members.php` | View member records and statuses, manage active member roles, send officer setup links, and review recent role changes. |
| `admin/posts.php` | Create/edit draft and published news posts, upload covers, and toggle publication. |
| `admin/attendance.php` | Open and close QR attendance sessions, manage purpose labels, sign members out, and review the attendance log. |
| `admin/settings.php` | Configure the active recruitment cycle, date range, and enabled state. |
| `admin/password.php` | Change the signed-in officer account password. The new password must be at least 12 characters. |

Every signed-in officer page shows the same officer menu (Dashboard, Inventory, Applications, Members, Posts, Attendance, Recruitment, Password). Each page sets `$officerPage` to `dashboard`, `inventory`, `applications`, `members`, `posts`, `attendance`, `settings`, or `password`. `includes/header.php` prints the menu with the current page highlighted. On phones and tablets (below 1024px) officer tables use the `table-stack` class, so each row shows as a card and each cell shows its column name from its `data-label` attribute.

`backend/admin.php` accepts POST, checks the officer and CSRF token, then `match`es the `action` field to a function in `includes/admin/`. The action names are `member_role_change`, `member_invite_resend`, `request_decision`, `request_pickup`, `request_return`, `application_review`, `category_save`, `category_remove`, `stock_adjust`, `restock`, `inventory_save`, `inventory_deactivate`, `inventory_activate`, `inventory_remove`, `post_image_upload`, `post_save`, `post_toggle`, `recruitment_save`, `attendance_session_open`, `attendance_session_close`, `attendance_sign_out`, `purpose_save`, `purpose_remove`, and `password_change`. `post_image_upload` returns JSON; the other actions flash a message and redirect to `_return` when that path stays under `admin/`. Request decisions record the deciding officer and timestamp. An officer may not approve their own request (also enforced by a database constraint/trigger).

Approvers can change roles for other active members; self-role edits and removal of the last active approver are blocked. Changes are recorded in `member_role_change` with old/new roles, actor, and timestamp. Assigning an approving role to a member without an active login requires an emailed, hashed, single-use setup token (`officer_invite`) that expires after 24 hours. The recipient sets a password of at least 12 characters. Demotions revoke unused invitation links. Invitations use PHPMailer over SMTP. The private `config.php` (or external file named by `HYGEARS_CONFIG_PATH`) must contain an HTTPS `APP_PUBLIC_URL` and SMTP settings. Install dependencies with `composer install`; do not store SMTP secrets in the repository. A failed or unconfigured mail send rolls back the associated role change or invitation.

### First officer account

The SQL seed deliberately creates no officer accounts. A trusted developer must first create or import an authorized active member in the local database and assign a role with approval permission. Then run the CLI command documented in the root README:

```powershell
& 'C:\xampp\php\php.exe' backend\create-officer.php 'STUDENT_NUMBER' 'officer@example.com'
```

The CLI command checks for the matching active approving member, generates an initial random password, and stores a password hash. Save the one-time printed password in a password manager. There is no default officer password and no public officer registration page.

## 6. Data model

`database/hygears.sql` is the authoritative database definition. It creates `hygears_db`, tables, repeatable migration logic, triggers, views, and initial lookup values. It is designed not to drop the database or its records; nevertheless, back up important local data before schema changes.

### Main entities

| Table | What it represents |
| --- | --- |
| person | A person's name and optional student/contact/affiliation details. Visitors can exist without a member row. |
| `role` | Role names and the `can_approve` permission flag. Baseline role values are Member, Officer, President, and Adviser. |
| `member` | Membership linked one-to-one with `person`, with role, email, active flag, and join date. A trigger requires a student number for a member. |
| purpose, ttendance, ttendance_session | Purpose labels, attendance sign-in/out rows, and timed QR sessions. Members check in through ttendance.php. Officers open sessions and maintain purposes from dmin/attendance.php. A reservation does not write purpose; it stores the member's free-text reason in item_request.purpose_details. |
| `category`, `item` | Inventory catalogue, type, description, image path, active flag, and base quantity. |
| `restock` | Consumable stock replenishment history. |
| `stock_adjustment` | Audited signed stock changes with reason, member, and timestamp. |
| `item_request`, `request_line` | Request header and requested inventory lines, including lifecycle, pickup/return dates, and unique tracking code. |
| `officer_account` | Officer login identity and password hash, linked to a member. |
| `member_role_change` | Role changes with previous/new roles, actor, and timestamp. |
| `officer_invite` | Hashed, expiring, one-use officer setup tokens and lifecycle timestamps. |
| `application`, `recruitment_settings` | Recruitment submissions and the active application cycle configuration. |
| `post` | News content, publication status/date, category, and optional uploaded cover. |

### Stock and request lifecycle

`v_item_stock` exposes current total and available quantities for the public catalogue and admin view. `v_low_stock` identifies items at or below their configured reorder level. `v_open_loans` exposes outstanding picked-up tools. The database triggers enforce important rules such as active member requests, valid approving members for decisions, and consumable/request constraints. Review the view and trigger definitions in `database/hygears.sql` before changing stock logic; do not calculate or mutate stock independently in a page.

Foreign keys preserve related records. For example, inventory with request/restock/adjustment history may not be deletable. The officer interface supports deactivation so historical records remain available while an item is hidden from the public catalogue.

### Application data

`application` stores the submitted recruitment cycle key and application details. When accepted, it records the member link so the action can be audited and is not repeated as a second membership. Older rows may have only a full name; the review interface can suggest first/last name values for an officer to check.

## 7. Request handling and security conventions

- **Use POST for changes.** State-changing public and officer handlers reject other methods and validate CSRF tokens.
- **Validate on the server.** HTML constraints and JavaScript improve the form experience but do not replace backend checks.
- **Use prepared SQL.** Dynamic user values should be bound as parameters; avoid interpolating form input into SQL.
- **Escape rendered text.** Use the shared `h()` helper (`htmlspecialchars`) for user/database text in HTML.
- **Keep officer access centralized.** Protected pages call `require_officer()`; backend actions also check the officer rather than trusting that a page hid a button.
- **Hash credentials.** Officer passwords use `password_hash()` and `password_verify()`; never seed plaintext passwords.
- **Use transactions for multi-row changes.** Reservation creation and application acceptance must not leave orphaned partial records.
- **Keep uploads constrained.** Inventory illustrations and post covers accept JPEG, PNG, or WebP up to 2 MB. Images inserted inside a post also accept GIF and are limited to 4 MB. Uploaded names are generated and files go into the ignored `uploads/` directory. Preserve those checks when extending upload handling.
- **Keep secrets and personal data out of Git.** `config.php` and generated uploads are ignored, but confirm what Git tracks before committing. Never add real roster data or database dumps.

The public tracking code is intentionally usable without login; it should be treated as sensitive. Do not add personal member contact information to the public tracking response.

## 8. Frontend and prototype boundary

The active site links `assets/css/style.css` and `assets/css/site.css`. PHP pages share the header and footer includes and load `assets/js/site.js`. The officer attendance page also loads `assets/js/attendance-qr.js`. `assets/js/app.js` belongs to the static prototype and is not loaded by PHP. Tracked images used by the public site live under `assets/img/`. Uploaded images are local operational data, not shared site assets. `uploads/.htaccess` is tracked by Git and blocks directory listing and PHP/script execution inside the uploads directory.

`frontend-static-prototype/` is not the production frontend. It contains standalone HTML mock pages whose demonstration behavior uses browser `localStorage`, and its asset/script references are incomplete in this checkout. It does not call `backend/`, use `config.php`, or synchronize with MySQL. Make functional changes in the root PHP application unless the task explicitly concerns the prototype.

## 9. Change guide

### Add or edit a public page

1. Add/edit a root PHP page so the existing XAMPP URL structure continues to work.
2. Include `includes/app.php`, set `$pageTitle` and `$activePage`, and include `includes/header.php` and `includes/footer.php`.
3. Use shared escaping and rendering helpers; use prepared queries for database reads.
4. If the page changes data, submit to an appropriate backend handler using POST, CSRF protection, server validation, authorization when needed, and a transaction for related writes.

### Change the schema

1. Update the canonical `database/hygears.sql` with repeatable, additive migration logic that preserves local data.
2. Update `database/README.md` and this guide if the model or workflow changes.
3. Update the code that reads/writes affected tables and preserve foreign keys/views/triggers invariants.
4. Back up local data before applying the updated script. Never add a normal setup step that drops the database.

### Add an officer action

1. Add a POST form with an action name, CSRF field, and safe return path.
2. Add a `match` arm in `backend/admin.php` that calls a handler in `includes/admin/`. The dispatcher already re-checks active approving officer access before the match.
3. Validate inputs and ownership/state transitions on the server, bind SQL parameters, and use transactions where multiple records must stay consistent.
4. Give the officer clear success/error feedback and preserve history when deactivation or status changes are safer than deletion.

### Add an upload

Validate both size and actual file type server-side, generate the storage name, avoid trusting the original filename, store under `uploads/`, and ensure output paths are constrained. Keep uploads out of Git unless a specific approved image is meant to become a tracked public asset in `assets/`.

## 10. Known scope and limitations

- The current application targets local XAMPP development. A production deployment would need a separately designed hosting, access-control, backup, and upload strategy. `deploy/README.md` documents a temporary local demo and a password-gated Cloudflare Quick Tunnel; those are not production hosting.
- Each developer's data is independent. There is no shared hosted database or synchronization mechanism in this repository.
- Officer setup invitations are the only outbound email. There is no general notification mailer and no member-facing account. Members identify themselves for reservations and attendance with a student number plus the registered member email. Officers have `officer_account` passwords and can change them at `admin/password.php`.
- Public reservations currently contain a single item line per submission.
- The static prototype is not wired to the live app and should not be mistaken for a second working implementation.
- This guide describes the checked-in code and schema; it is not a claim that deployment, accessibility, or security has been independently audited.

## 11. Where to look next

- [README.md](README.md) — XAMPP install, database import, officer bootstrap, feature overview, and troubleshooting.
- [database/README.md](database/README.md) — schema import and database-specific notes.
- [backend/README.md](backend/README.md) — backend handlers and security conventions.
- [admin/README.md](admin/README.md) — officer page requirements.
- [includes/README.md](includes/README.md) — shared PHP code conventions.
- [ui-requirements.md](ui-requirements.md) — original interface requirements checklist.