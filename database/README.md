# Database setup

`hygears.sql` is the single canonical, self-contained database setup for the website. It creates `hygears_db` if needed, preserves existing data, creates core and website tables, refreshes views and triggers, and inserts baseline lookup values without duplicating them.

## Import on XAMPP

1. Start MySQL in the XAMPP Control Panel.
2. Import `hygears.sql` into the XAMPP server using phpMyAdmin, or use MySQL Workbench configured for the XAMPP host and port. In this installation XAMPP MariaDB listens on port `3307`; the separate Workbench `Local instance MySQL80` on port `3306` is not the website database. If using the CLI, run `C:\xampp\mysql\bin\mysql.exe -u root --port=3307 -e "source C:/xampp/htdocs/hygears-web-portal/database/hygears.sql"` and adjust the port/path to your local settings.
3. Copy the root `config.example.php` to `config.php` and set the same database credentials. `config.php` is ignored by Git.

The SQL does not drop the database. Its repeatable migrations add tracking, application-onboarding, optional-contact, and adjustment-history fields/tables to existing data. Back up important databases before applying schema updates.

## Tables

The import includes people, roles, members, attendance, inventory, restocks, audited stock adjustments, item requests and lines, news posts, recruitment applications, and officer accounts. Officer accounts link to members; requests are restricted to active members. Request records include a pickup date, optional purpose, and unique `request_code`; the request-creation transaction must generate and store that code. Applications include separate applicant names, optional contact and Facebook details, and a link to the member record created when an officer accepts the application. Existing application rows remain intact; legacy full names are suggested as first/last names for an officer to review when completing acceptance.

The `purpose` lookup is referenced by `attendance.purpose_id` and by the optional `item_request.purpose_id` foreign key. No current PHP form populates either lookup field: the reservation form stores the member's free-text reason in `item_request.purpose_details`.

No officer account or real member credentials are seeded by this SQL file. Each developer's XAMPP database is local and can contain records they added separately; those rows are not included in the repository. Before creating the first officer account on a new setup, add/import the authorized member record into that same XAMPP database, including an approving role, then use the CLI bootstrap described in the project README. Keep real member data private and out of repository commits. The XAMPP port is installation-specific; `3307` is used on the original development computer, while the separate Workbench server may use `3306`.
