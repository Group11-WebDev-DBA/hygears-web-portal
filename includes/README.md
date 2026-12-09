# Shared PHP code

- `header.php` and `footer.php` provide shared page chrome. Set `$pageTitle` and `$activePage` before including the header. Officer pages also set `$officerPage` (`dashboard`, `inventory`, `applications`, `members`, `posts`, `attendance`, `settings`, or `password`); when it is set, the header prints the officer menu and highlights that page. The header links `assets/css/style.css` and `assets/css/site.css`. The footer loads `assets/js/site.js`.
- `welcome-modal.php` is the optional home welcome dialog. `app.php` holds session, CSRF, validation, rendering, and database helper functions. `officer-invites.php` creates hashed setup tokens and sends them with PHPMailer.
- `db.php` opens the MySQL connection as `$conn`. It loads the ignored project-root `config.php`, or the file named by the `HYGEARS_CONFIG_PATH` environment variable when that variable is set.
- `admin/` in this folder holds the officer action handlers called by `backend/admin.php`: `roles.php`, `requests.php`, `applications.php`, `inventory.php`, `posts.php`, `recruitment.php`, `attendance.php`, and `password.php`.
- Put reusable validation, authorization, and database functions here as the backend grows. Use prepared statements and escape output at render time.
