# PUP Hygears Website

This repository contains the PHP website for PUP Hygears and a separate, older HTML prototype. The PHP website runs on a local computer using XAMPP, PHP, and MySQL/MariaDB.

For a detailed architecture, page/workflow, data model, security, and maintenance guide, see [PROJECT_GUIDE.md](PROJECT_GUIDE.md). This README remains the step-by-step local setup guide.

## Before putting this repository on GitHub

The repository is intended to contain the website code and the database structure, not private member information or passwords.

- Keep `config.php` private. It contains the local database password and is ignored by Git. Share `config.example.php`, never your personal `config.php`.
- Do not add database exports, Workbench backups, member lists, application records, passwords, or real student numbers to the repository. The checked-in `database/hygears.sql` is the setup schema and baseline lookup data; it does not provide a club member roster.
- Files officers upload through the website are kept in `uploads/` on that computer and are ignored by Git. The `uploads/.gitkeep` and `uploads/.htaccess` files are tracked by Git and keep the folder in the repository; `uploads/.htaccess` also blocks directory listing and script execution inside `uploads/`. Officer-uploaded images are ignored by Git and live only on your local machine. If an image should be shared as part of the site, first make sure it is approved for public use, then add it deliberately to the appropriate tracked site assets folder.
- Review the files in the GitHub upload/commit screen before publishing. In particular, do not publish local SQL exports, screenshots containing personal data, passwords, or private member images.
- This project is for local development with XAMPP (for now).

## What you need

On a Windows computer, install:

1. **XAMPP**, which provides Apache (the web server), PHP, and MariaDB (the database server). In the XAMPP Control Panel, the database button is labeled **MySQL** even when the server is MariaDB.
2. **MySQL Workbench** if you want a visual tool for importing the database and viewing tables. It is optional; phpMyAdmin or the MySQL command line can also be used.
3. **Git** to clone the shared repository and send your changes back. You can also download a ZIP from GitHub.

The site uses PHP's `mysqli` extension. The standard XAMPP installation includes it. Officer setup emails use PHPMailer, installed with Composer (`composer install`); other frontend assets remain local/static.

## First-time setup on your computer

### 1. Get the project into XAMPP

The project folder must be inside XAMPP's `htdocs` folder so Apache can serve it. A typical location is:

```text
C:\xampp\htdocs\hygears-web-portal
```

With Git installed, open **Command Prompt** or **PowerShell** and run the following:

```text
cd C:\xampp\htdocs
git clone https://github.com/Group11-WebDev-DBA/hygears-web-portal
```


### 2. Start Apache and MySQL

1. Open the **XAMPP Control Panel**.
2. Click **Start** beside **Apache**.
3. Click **Start** beside **MySQL**.
4. Leave the control panel open while you work on the site.

If either service does not start, another program may already be using its port. Resolve that in XAMPP before continuing. Do not guess the database port: check the XAMPP MySQL configuration/log or ask me.

### 3. Import the website database

The one setup file is `database/hygears.sql`. It creates the `hygears_db` database and its tables, and inserts baseline lookup values. It does not insert club members or officer passwords. The script is designed to be run again to apply repeatable schema updates; it does not drop and recreate the database.

If you use MySQL Workbench:

1. Open Workbench and create a **new connection for XAMPP**. Do not use a different Workbench connection that points to another local MySQL server.
2. Set **Hostname** to `127.0.0.1`, **Port** to the port shown by your XAMPP MySQL server, and **Username** to the local MySQL username (often `root`). Use the password configured for that XAMPP database. In my laptop, XAMPP uses port **3307**; your computer may use **3306** or another port.
3. Test the connection and connect to it.
4. In Workbench, choose **File > Open SQL Script**, select `database/hygears.sql` from your project folder, then click the lightning-bolt **Execute** button to run the script.
5. Refresh the **Schemas** list. You should see `hygears_db` and its tables.

Run the script against your XAMPP connection, not a separate MySQL installation. The same host, port, username, and password will be needed by the PHP website in the next step. For another import option, see [database setup](database/README.md).

### 4. Create your local database configuration

The website reads its connection settings from `config.php`. That file is intentionally not included in Git because everyone's database port and password can differ.

1. In File Explorer, open the project folder.
2. Copy `config.example.php` and paste the copy into the same folder.
3. Rename the copied file to `config.php`. If Windows hides file extensions, check that the filename is not accidentally `config.php.php`.
4. Open `config.php` in a text editor and enter the same host, username, password, database name, and port used for your XAMPP connection.

To enable officer setup invitations, also set `APP_PUBLIC_URL` to the HTTPS base URL and fill in the SMTP host, port, encryption, username/password, and sender address in this private file. Do not commit those values. Install the mail dependency from the repository folder with `composer install`. Without SMTP and the public HTTPS URL, changes that need to create an officer login will fail safely.


### 5. Open the website

With Apache and MySQL still running, visit:

```text
http://localhost/hygears-web-portal/
```

If you used a different folder name, use that name in the address. For example, a folder named `Hygears` is at `http://localhost/Hygears/`.

## Getting started with officer features

The database starts without members or officer accounts. An officer login can only be created for a person who is already an active member with an approving role in this local database. Each teammate's database is separate (for now); adding a member locally does not add it to the GitHub repository or to other teammates' computers.

Since as of this writing the database is local, you will need to setup the first member in your local as a member whose role is an approver. Setup a President for now in your own local copy.

In you SQL editor run this first:

```text
USE hygears_db;
SELECT role_id, name, can_approve
FROM role
WHERE name = 'President' AND can_approve = 1;
```

You should see one President role. If you don't, let me know.

Then replace the example values below with student number, name, phone number, and email. Use the email you want for your officer login.

```text
START TRANSACTION;

INSERT INTO person (student_id, first_name, last_name, contact_number)
VALUES ('2023-00123-MN-0', 'Your First Name', 'Your Last Name', 'Your Phone Number');

SET @person_id = LAST_INSERT_ID();

INSERT INTO member (person_id, role_id, email, is_active, joined_on)
SELECT @person_id, role_id, 'you@example.com', 1, CURDATE()
FROM role
WHERE name = 'President' AND can_approve = 1;

SELECT p.student_id, p.first_name, p.last_name, m.email, m.is_active, r.name AS role
FROM person p
JOIN member m ON m.person_id = p.person_id
JOIN role r ON r.role_id = m.role_id
WHERE p.student_id = '2023-00123-MN-0';
```

Yes, the only things you will modify are:
1. In the VALUES line, replace the example student number, first name, last name, and phone number.
2. In the member insert, replace 'you@example.com' with your officer email.
3. In the final WHERE line, use the same student number you entered in step 1.

Check that the result shows your details, is_active as 1, and role President. If it does, run:

```text
COMMIT;
```
If it doesn't, run ROLLBACK and let me know.

From the project folder, open Command Prompt or PowerShell and run this example, replacing the student number and email with the existing member's matching details:

```text
Set-Location 'C:\xampp\htdocs\hygears-web-portal'
& 'C:\xampp\php\php.exe' backend\create-officer.php 'STUDENT_NUMBER' 'officer@example.com'
```

Replace `STUDENT_NUMBER` and `officer@example.com` with the matching values already stored for that member. The command checks that the member is active and allowed to approve, then prints a randomly generated initial password once. Save it in a password manager. The website stores a password hash, not the original password. No officer credentials are seeded in the SQL file. Sign in at `http://localhost/hygears-web-portal/admin/`.

For ordinary local testing, use synthetic member/application data. Avoid copying real person data to a developer's computer unless approved and the data is handled privately.

## Website features

- Public pages: Home, About, Tools, News, article pages, Membership Application, Reserve Items, Track a Request, and attendance check-in (`attendance.php?t=<token>`).
- Reservations require an active member's student number and the email stored for that member. Successful requests receive a tracking code.
- Membership applications can be submitted while an officer has opened the recruitment cycle. Officers review applications and can accept them into the member roster.
- Officer pages under `/admin/` manage requests, applications, members, inventory, posts, attendance, recruitment settings, and the signed-in officer's password.
- Form state changes use POST requests, CSRF checks, and server-side validation. The app uses database prepared statements.
- Officer setup invitations are emailed with PHPMailer when SMTP and an HTTPS `APP_PUBLIC_URL` are set in the private config. There is no general notification mailer and no member self-service password. Officers sign in with `officer_account` and can change that password from the officer menu.

## Project folder map

| Folder/file | What it is for |
| --- | --- |
| Root `*.php` pages | Public pages served by XAMPP, such as `index.php`, `reserve.php`, `join.php`, and `attendance.php` |
| `officer-invite.php` | The page linked in officer setup invitation emails. Recipients open this URL to set their initial password. It renders a form and handles its own POST; it does not post to `backend/`. |
| `admin/` | Officer login and management pages |
| `backend/` | Form handlers, officer action dispatch, authentication, and first-officer CLI setup |
| `includes/` | Shared PHP database, session, layout, and helper code. Officer action handlers live in `includes/admin/` |
| `assets/` | CSS (`style.css` and `site.css`), JavaScript (`site.js` for the live site, `attendance-qr.js` for officer QR display), and images used by the live PHP website. `assets/js/app.js` is the older prototype script and is not loaded by the PHP pages |
| `uploads/` | Local images uploaded by officers; generated uploads are ignored by Git |
| `database/` | The canonical SQL setup and database instructions |
| `frontend-static-prototype/` | Static HTML prototype for design/workflow reference, not the live PHP website |

The `frontend-static-prototype/` prototype saves demo behavior in browser `localStorage`. Its references to `style.css`, `app.js`, and `frontend/assets/...` are incomplete because those files are not present there. Use the root PHP pages for the live local website; the prototype has not been wired to the PHP database.

## Things to keep in mind

- Make code changes on a branch and share them through reviewed Git commits or pull requests.
- Do not commit `config.php`, database exports, private member records, officer passwords, or local uploaded files. The `.gitignore` covers the local config and uploads, but still review the files GitHub says will be committed.
- Keep database structure changes in `database/hygears.sql` as additive, repeatable migrations. Back up important local database data before applying a schema change. Never add a `DROP DATABASE`/reset step to normal setup.
- Database contents are local to each developer unless a separate authorized shared/test database is arranged. GitHub synchronizes code, not the rows in MySQL.
- Keep approved, non-private site images in `assets/` when they need to be shared with every checkout. Treat member photos and uploaded post images as private until approved for public use.

## Troubleshooting

**The browser says the page cannot be found.** Check that the project folder is directly inside `C:\xampp\htdocs`, that Apache is running, and that the URL's folder name matches the folder name exactly.

**The page reports a database connection error.** Check that MySQL is running in XAMPP and that `config.php` has the same port, username, password, and database name as the Workbench connection you used to import the SQL. A Workbench connection to another server will not make the database available to XAMPP's PHP.

**Workbench connects, but the site still cannot connect.** Workbench may be connected to a different MySQL server. Compare its host and port with the XAMPP MySQL port and the values in `config.php`.

**Officer login or the CLI setup says the member cannot be used.** The member must already exist in this same `hygears_db`, be active, have an approving role, and match the student number/email you entered.

**A group member cannot see my test posts, members, or uploaded images.** Those records and uploaded files live in your local database/folder and are not synchronized through Git. Do not export real member data or private uploads just to share a demo; use synthetic data or approved shared assets.

## More detailed notes

- [Database setup and tables](database/README.md)
- [Backend handlers and officer account setup](backend/README.md)
- [Officer area notes](admin/README.md)
- [Shared PHP code notes](includes/README.md)
- [Interface requirements](ui-requirements.md)
- [Deployment and Cloudflare tunnel setup](deploy/README.md)