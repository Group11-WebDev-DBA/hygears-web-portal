# No-card hosting and local demo

## Asia-hosted managed services

The previously considered Oracle Cloud Always Free VM is no longer the active path because signup requires credit-card verification. Continue to consider a managed service only when all of these are confirmed:

- New free accounts are currently available without a credit card.
- The actual application and database are hosted in Asia, not merely the provider's company or marketing site.
- PHP 8.1+ with `mysqli`, HTTPS, persistent uploads, and file/database export are available.
- The database permits the views, triggers, and stored procedures in `database/hygears.sql`.

As checked on 2026-12-06, CWP advertises a Singapore free host, but its support page says signups are not open yet. Its published hosting page says the free plan has no backups or cron jobs, and does not establish whether database routines and triggers are allowed. Treat it as unavailable until signup opens and a synthetic schema import succeeds. InfinityFree is excluded because its free plan does not permit triggers, views, or stored procedures. Other free providers found so far either do not publish an Asia server region or have limitations that do not fit this project's data model.

Do not import real members, applications, or officer accounts into an unverified provider. If a provider requires GitHub-based deployment, stop before pushing and get explicit approval first. The `main` branch and the existing `assets/js/app.js` local change must remain untouched.

## Temporary local demo fallback

The demo uses a separate copy under `C:\xampp\htdocs\hygears-demo`, a separate `hygears_demo_db`, synthetic records, and a dedicated Apache virtual host bound only to `127.0.0.1:8081`. It does not use the usual `/hygears-web-portal` URL, local database, uploads, or `config.php`. The Cloudflare Quick Tunnel email gate is not used because [cloudflared issue #1752](https://github.com/cloudflare/cloudflared/issues/1752) reports quickly expiring PIN sessions; the demo instead uses an Apache shared-password gate.

1. Start XAMPP MySQL and Apache from the control panel. `deploy\demo\prepare-demo.ps1` requires the MySQL command-line client, PHP CLI, and the XAMPP Apache configuration files. It refuses to overwrite an existing demo, existing demo database, or existing demo config.
2. From this repository, run `powershell -ExecutionPolicy Bypass -File .\deploy\demo\prepare-demo.ps1`. Enter the existing XAMPP database administrator credentials when prompted. The script calls `deploy\build-release.ps1` to build an app-only release copy, creates a fresh `hygears_demo_db`, imports the schema after renaming its database target, inserts only the synthetic officer/member/applicant/inventory records from `seed.sql`, creates a separate least-privileged app user, and creates the one-time officer credentials file outside `htdocs`. Run `prepare-demo.ps1`; do not run `build-release.ps1` on its own for the demo.
3. The script adds an Apache listener on `127.0.0.1:8081` and a dedicated vhost. `SetEnv HTTPS on` makes PHP mark officer session cookies `Secure`; `HYGEARS_CONFIG_PATH` points to a config file outside `htdocs`. The regular site and its database port are not connected to the tunnel.
4. Enable the shared password gate by running `powershell -ExecutionPolicy Bypass -File .\deploy\demo\enable-demo-password.ps1`. It creates a random password, stores the bcrypt hash outside `htdocs`, saves the password in the ACL-restricted `C:\xampp\hygears-demo-access.txt`, restarts Apache, and verifies unauthenticated requests get HTTP 401 while authenticated demo pages return HTTP 200. The browser will retain Basic Auth for that site, so page navigation does not ask for another email PIN. Keep the password private and share it only with demo testers.
5. Install the official Cloudflare `cloudflared` release from Cloudflare's official downloads page or the `Cloudflare.cloudflared` winget package. Then run `powershell -ExecutionPolicy Bypass -File .\deploy\demo\start-demo-tunnel.ps1`. The script verifies the Basic Auth gate, the synthetic homepage, and the Secure session cookie before starting a Quick Tunnel to `http://127.0.0.1:8081`.
6. Share the generated URL and shared demo password with selected testers. The password gate protects the whole demo; the officer login remains required for officer actions. Recruitment remains closed and data is synthetic. Stop the foreground `cloudflared` process with Ctrl+C when finished; the URL stops working and a new run gets a different URL.

The demo requires the computer and both XAMPP services to remain running. It is not production hosting and must not contain real member or applicant data. The Apache Basic Auth password gate is an additional access gate; it does not replace the officer login. Keep the credentials file private and delete the demo database and copied site after the demo if they are no longer needed.

<!-- TODO: verify --> `deploy/backup.sh` still dumps MySQL and uploads, encrypts the archive with `age`, and uploads it to Oracle Object Storage. It reads `MYSQL_BACKUP_CNF`, `HYGEARS_ROOT`, `AGE_RECIPIENT`, `OCI_BUCKET`, `OCI_NAMESPACE`, `OCI_REGION`, and `DB_NAME`. That script is not part of the local demo or the portal Quick Tunnel above, and this guide does not treat Oracle hosting as the active path. Confirm with the team before running it.

## Verification

- Confirm the demo Apache listener is bound to `127.0.0.1:8081`, not `0.0.0.0` or a public interface.
- Confirm demo configuration names `hygears_demo_db`, and the original site's config/database are not referenced by the demo vhost.
- Check that membership recruitment is closed, all seeded records are clearly synthetic, and uploads are empty and separate.
- Confirm requests without the shared password receive HTTP 401, while requests with it reach the site; then verify the Secure/HttpOnly/SameSite session cookie, officer login/logout, and synthetic officer pages over the tunnel.
- Confirm the origin port is not externally reachable, and stopping `cloudflared` makes the public URL unavailable.

## Portal Cloudflare Tunnel (New Device & Credentials)

Use `deploy/portal/` when you want to expose the main workspace (`C:\xampp\htdocs\hygears-web-portal`) over a password-gated Cloudflare Quick Tunnel on a loopback-only Apache VirtualHost (`127.0.0.1:8082`).

> **Warning:** Unlike `deploy/demo/`, this exposes your live local `hygears_db` database and `uploads/` directory to anyone who has the Basic Auth password (officer login is still required for `admin/`).

### 1. Prerequisites on a new device

1. Complete the local XAMPP setup in the root [README](../README.md) so `C:\xampp\htdocs\hygears-web-portal\config.php` and `hygears_db` work on `http://localhost/hygears-web-portal/`.
2. Install Cloudflare's `cloudflared` CLI (for example, `winget install Cloudflare.cloudflared` or from Cloudflare's official downloads page).
3. Start **Apache** and **MySQL** in the XAMPP Control Panel.

### 2. First-time setup (generate new credentials)

From `C:\xampp\htdocs\hygears-web-portal`, run:

```powershell
powershell -ExecutionPolicy Bypass -File .\deploy\portal\setup-portal-tunnel.ps1 -NewCredentials
```

This creates:
- `C:\xampp\hygears-portal-access.htpasswd` (bcrypt password hash outside `htdocs`)
- `C:\xampp\hygears-portal-access.txt` (ACL-restricted file with the `portal` username and generated 32-character password)
- `C:\xampp\apache\conf\extra\httpd-hygears-portal.conf` (loopback-only vhost on `127.0.0.1:8082` with `SetEnv HTTPS on` and Basic Auth)

If Apache is running elevated from the XAMPP Control Panel, the script will tell you to click **Stop** and **Start** on **Apache** in the XAMPP Control Panel so port `8082` begins listening.

*(Optional)* If `C:\xampp\hygears-demo-access.htpasswd` already exists from a prior demo setup and you want to reuse those credentials instead, omit `-NewCredentials`.

### 3. Rotating or setting up new credentials later

To replace existing portal credentials with a newly generated password, run:

```powershell
powershell -ExecutionPolicy Bypass -File .\deploy\portal\setup-portal-tunnel.ps1 -ResetCredentials
```

If Apache is running elevated, restart **Apache** in the XAMPP Control Panel afterwards.

### 4. Starting and stopping the tunnel

Run from `C:\xampp\htdocs\hygears-web-portal`:

```powershell
powershell -ExecutionPolicy Bypass -File .\deploy\portal\start-portal-tunnel.ps1
```

Or paste this full-path command into `Win + R` (keeps the window open if an error occurs):

```powershell
powershell -NoExit -ExecutionPolicy Bypass -File "C:\xampp\htdocs\hygears-web-portal\deploy\portal\start-portal-tunnel.ps1"
```

A `Start Tunnel.bat` shortcut in the repository root runs the same script. Double-clicking it in File Explorer opens a PowerShell terminal and starts the tunnel.

Keep the terminal window open while using the generated `https://*.trycloudflare.com` URL. Press `Ctrl+C` (or close the window) to stop the tunnel. Each run generates a new random URL; if you use features that depend on `$APP_PUBLIC_URL` (officer invite emails or QR attendance links), update `$APP_PUBLIC_URL` in `config.php` to match the new URL (or leave it blank so QR links use the current request host).