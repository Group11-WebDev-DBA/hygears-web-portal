# Shared PHP code

- `header.php` and `footer.php` provide shared page chrome. Set `$pageTitle` and `$activePage` before including the header. Officer pages also set `$officerPage` (`dashboard`, `inventory`, `applications`, `members`, `posts` or `settings`); when it is set, the header prints the officer menu and highlights that page.
- `db.php` loads ignored local settings from the project-root `config.php` and opens the MySQL connection as `$conn`.
- Put reusable validation, authorization, and database functions here as the backend grows. Use prepared statements and escape output at render time.
