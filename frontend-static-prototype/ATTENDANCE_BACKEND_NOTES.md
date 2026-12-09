# Attendance History & QR Session — Current Wiring

This table maps the officer prototype (`frontend-static-prototype/attendance-history.html`) to the live PHP + MySQLi code. The feature is already implemented. Do not add a second copy of these pages, actions, or tables.

`attendance`, `purpose`, and `attendance_session` are created by `database/hygears.sql`. A repeatable migration in that file adds nullable `attendance.session_id`, a unique `(session_id, person_id)` key, and the foreign key to `attendance_session`.

| Prototype element | Live code | What the code does now |
| --- | --- | --- |
| Officer navigation (`officer.html`) | `includes/header.php` | The officer menu includes Attendance, linking to `admin/attendance.php`, when `$officerPage` is set. `admin/attendance.php` sets `$officerPage = 'attendance'`. |
| Attendance History page (`attendance-history.html`) | `admin/attendance.php` | Calls `require_officer()`, sets the page title to “Attendance history”, and uses `includes/header.php` and `includes/footer.php`. |
| QR event sessions | `database/hygears.sql` (`attendance_session`) | Stores `event_title`, `purpose_id`, a unique 32-character `token`, `opens_at`, `closes_at`, optional `closed_at`, and `created_by`. |
| Open QR session form | `includes/admin/attendance.php` (`handle_attendance_session_open`), dispatched as `attendance_session_open` | Requires POST, CSRF, and an approving officer (enforced in `backend/admin.php`). Validates the title (1–80 characters), an existing purpose, and `closes_at` later than `opens_at`. Inserts a token from `bin2hex(random_bytes(16))` and flashes success. |
| Close session early | `handle_attendance_session_close` (`attendance_session_close`) | Sets `closed_at = NOW()` only when that session is still open. |
| Active QR display | `admin/attendance.php` and `assets/js/attendance-qr.js` | Loads the latest session with `closed_at IS NULL AND closes_at >= NOW()`. The check-in URL is `$APP_PUBLIC_URL/attendance.php?t=<token>` when `APP_PUBLIC_URL` is set; otherwise it uses the current request scheme and host. `makeQrSvg()` draws the code in the browser. |
| Summary counts | `fetch_attendance_stats()` in `admin/attendance.php` | Counts today’s `time_in` rows, rows with `time_out IS NULL`, and all attendance rows. The page also labels the current session Open, Scheduled, or Closed. |
| Attendance log and filters | `admin/attendance.php` | A GET form filters with `q`, `purpose_id`, and `date`. The query joins `attendance`, `person`, `purpose`, and the optional session, and escapes rendered cells with `h()`. Officers can sign a still-open row out with `attendance_sign_out`. |
| Purpose labels | `handle_purpose_save` and `handle_purpose_remove` | Officers add a `purpose` name from this page. Removal is blocked while attendance, sessions, or item requests still reference that purpose. |
| Member QR check-in | `attendance.php` and `handle_attendance_checkin()` in `backend/public.php` | Reads `?t=`, shows the form only for an open session, and posts `attendance_checkin` with the student number, registered member email, and optional notes. The handler locks the session, requires an active member, and inserts `attendance` inside a transaction. A duplicate `(session_id, person_id)` is reported as already recorded. |
