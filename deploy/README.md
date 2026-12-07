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
2. From this repository, run `powershell -ExecutionPolicy Bypass -File .\deploy\demo\prepare-demo.ps1`. Enter the existing XAMPP database administrator credentials when prompted. The script builds an app-only release copy, creates a fresh `hygears_demo_db`, imports the schema after renaming its database target, inserts only the synthetic officer/member/applicant/inventory records from `seed.sql`, creates a separate least-privileged app user, and creates the one-time officer credentials file outside `htdocs`.
3. The script adds an Apache listener on `127.0.0.1:8081` and a dedicated vhost. `SetEnv HTTPS on` makes PHP mark officer session cookies `Secure`; `HYGEARS_CONFIG_PATH` points to a config file outside `htdocs`. The regular site and its database port are not connected to the tunnel.
4. Enable the shared password gate by running `powershell -ExecutionPolicy Bypass -File .\deploy\demo\enable-demo-password.ps1`. It creates a random password, stores the bcrypt hash outside `htdocs`, saves the password in the ACL-restricted `C:\xampp\hygears-demo-access.txt`, restarts Apache, and verifies unauthenticated requests get HTTP 401 while authenticated demo pages return HTTP 200. The browser will retain Basic Auth for that site, so page navigation does not ask for another email PIN. Keep the password private and share it only with demo testers.
5. Install the official Cloudflare `cloudflared` release from Cloudflare's official downloads page or the `Cloudflare.cloudflared` winget package. Then run `powershell -ExecutionPolicy Bypass -File .\deploy\demo\start-demo-tunnel.ps1`. The script verifies the Basic Auth gate, the synthetic homepage, and the Secure session cookie before starting a Quick Tunnel to `http://127.0.0.1:8081`.
6. Share the generated URL and shared demo password with selected testers. The password gate protects the whole demo; the officer login remains required for officer actions. Recruitment remains closed and data is synthetic. Stop the foreground `cloudflared` process with Ctrl+C when finished; the URL stops working and a new run gets a different URL.

The demo requires the computer and both XAMPP services to remain running. It is not production hosting and must not contain real member or applicant data. The tunnel allowlist is an additional access gate; it does not replace the officer login. Keep the credentials file private and delete the demo database and copied site after the demo if they are no longer needed.

## Verification

- Confirm the demo Apache listener is bound to `127.0.0.1:8081`, not `0.0.0.0` or a public interface.
- Confirm demo configuration names `hygears_demo_db`, and the original site's config/database are not referenced by the demo vhost.
- Check that membership recruitment is closed, all seeded records are clearly synthetic, and uploads are empty and separate.
- Confirm requests without the shared password receive HTTP 401, while requests with it reach the site; then verify the Secure/HttpOnly/SameSite session cookie, officer login/logout, and synthetic officer pages over the tunnel.
- Confirm the origin port is not externally reachable, and stopping `cloudflared` makes the public URL unavailable.
