# Deployment — iFastNet shared hosting (cPanel)

This guide takes the zip produced by `deploy/build-package.sh` to a working
CUC Reporting installation on iFastNet (or any cPanel host with Apache +
PHP 8.3 + MariaDB). No composer, Node, queue daemon or websockets are needed on
the server — everything runs through one cron line.

For the API-only variant (no SPA, docroot pointed straight at `api/public`),
see `docs/hosting-checklist.md` — the package layout below is the recommended
one because it also serves the web app.

## 1. What the package contains

`cuc-reporting-<date>.zip` extracts to a folder with:

```
api/           Laravel code + production vendor/ (composer install --no-dev
               --optimize-autoloader already run — no composer needed on server)
public_html/   upload CONTENTS into the domain's public_html:
                 index.html, _expo/, assets/, favicon.ico, push-sw.js  → SPA at /
                 api/    → Laravel front controller (index.php pre-patched)
                 .htaccess → SPA fallback + /api passthrough
               The Laravel code stays in ~/api, OUTSIDE the web root.
docs/          all documentation
deploy/        README.md, post-deploy.sh, .env.production.example
```

The web build resolves its API base as `<same-origin>/api/v1`, so the same zip
works on any domain — no rebuild needed when the domain changes.

## 2. Server requirements

In cPanel → **Select PHP Version** / **MultiPHP INI Editor**:

- **PHP 8.3+** (the app requires `^8.2`; 8.3 is what it was built/tested on).
- Extensions: `pdo_mysql`, `mbstring`, `openssl`, `zip`, `gd`, `fileinfo`,
  `ctype`, `json`, `curl`, `intl`, `bcmath`.
- **`gmp`** — only for Web Push to browsers. iFastNet usually lacks it; the
  feature self-disables and the in-app notification inbox still works.
- **MariaDB/MySQL** — create one database + one user in cPanel → MySQL
  Databases, and note the four values (host is normally `localhost` or
  `127.0.0.1` on cPanel, not the DB name prefix you type).
- **SSL** — enable AutoSSL/Let's Encrypt in cPanel → SSL/TLS Status. The app
  works over HTTP but push notifications and secure storage require HTTPS.
- Cron access — cPanel → **Cron Jobs**.

## 3. Upload

1. Download `deploy/dist/cuc-reporting-<date>.zip`, extract it locally.
2. In cPanel **File Manager** (or FTP/SFTP), upload:
   - the contents of `public_html/` → into `public_html/` (merge; the folder
     already contains `cgi-bin` — leave it)
   - `api/` → into the home directory, i.e. `~/api` (a **sibling** of
     `public_html`, NOT inside it)
   - `deploy/` and `docs/` → anywhere outside `public_html` (e.g. `~/deploy`,
     `~/docs`) — optional but useful.
3. Resulting layout:

   ```
   /home/USERNAME/
     api/            ← Laravel code
     public_html/
       index.html    ← SPA
       api/          ← Laravel front controller
       .htaccess
     deploy/ docs/
   ```

## 4. Configure `.env`

```bash
# cPanel Terminal (or run deploy/post-deploy.sh which does this for you):
cd ~/api
cp .env.production.example .env
nano .env        # or edit in File Manager
```

Set at minimum:

| Key | Value |
|---|---|
| `APP_NAME` | `CUC Reporting` |
| `APP_ENV` | `production` |
| `APP_DEBUG` | `false` — **never true in production** |
| `APP_URL` | `https://your-domain` (no `/api`, no trailing slash) |
| `FRONTEND_URL` | **required:** the web app's public address, `https://your-domain` when the app is served from the domain root (no trailing slash). Email links and the verify link and QR code printed on every report (`FRONTEND_URL/verify/{code}`, D13, L132) use it; a wrong value prints a QR code that opens nothing. |
| `DB_CONNECTION` | `mysql` |
| `DB_HOST` / `DB_PORT` | `localhost` / `3306` (cPanel) |
| `DB_DATABASE` / `DB_USERNAME` / `DB_PASSWORD` | the cPanel MySQL values |
| `MAIL_*` | a real cPanel mailbox SMTP, or `MAIL_MAILER=log` to disable mail (in-app notifications still work) |
| `VAPID_PUBLIC_KEY` / `VAPID_PRIVATE_KEY` / `VAPID_SUBJECT` | only for Web Push — see §7 |

Leave `QUEUE_CONNECTION=database`, `SESSION_DRIVER=database`,
`CACHE_STORE=database`, `FILESYSTEM_DISK=local` as shipped — they are the
shared-hosting-safe defaults.

Then:

```bash
php artisan key:generate
```

`deploy/post-deploy.sh` automates §4–§6 (it creates `.env` from the template
if missing, generates the key only when empty, migrates, seeds, links storage
and prints the cron line). It is safe to re-run.

## 5. Database

```bash
cd ~/api
php artisan migrate --force     # creates all tables incl. forms/permissions
php artisan db:seed             # roles, conference, admin user, form definitions
```

- `--force` is required outside local env; migrations are idempotent.
- The seeder creates the initial conference admin
  (`conference.admin@example.test`, phone `+256700000001`). Set `SEED_PASSWORD`
  in `.env` **before** seeding to choose the password; otherwise a throwaway
  default is used — change it immediately after first login. The seeder prints
  the credentials it created.
- Re-running `db:seed` does **not** clobber edited data (seeders are
  create-if-missing), but do not re-seed casually on a live system.

## 6. Storage link & permissions

The app serves `/api/storage/*` (uploaded conference logo etc.) through a
symlink that `artisan storage:link` cannot create in this layout (the served
front controller is `public_html/api/`, not `api/public/`). Create it manually:

```bash
ln -sfn ../../api/storage/app/public ~/public_html/api/storage
```

`post-deploy.sh` attempts this automatically and prints the copy fallback if
your host disables `ln -s`.

Permissions: PHP only writes inside `~/api/storage/` and
`~/api/bootstrap/cache/`. `755` usually suffices; use `775`/`777` only if the
host's PHP user differs from the FTP user. **Never** make `public_html/`
writable.

## 7. Push notifications (optional)

- In-app inbox always works.
- **Native app push (Expo)** — nothing server-side; `EXPO_ACCESS_TOKEN` only if
  Expo rate-limits.
- **Web Push (browsers)** — needs the `gmp` PHP extension (usually absent on
  iFastNet → feature self-disables; `GET /api/v1/push/config` returns
  `vapid_public_key: null`). To enable where gmp exists:

  ```bash
  php artisan push:vapid-keys     # prints a VAPID key pair
  # paste into .env, then:
  php artisan config:clear        # only if you ran config:cache (see §9)
  ```

## 8. The one cron line

cPanel → **Cron Jobs** → add (every minute):

```
* * * * * cd /home/USERNAME/api && php artisan schedule:run >> /dev/null 2>&1
```

That single line covers everything (`api/routes/console.php`):

- every minute — `queue:work --stop-when-empty`: drains push-notification jobs
  and queued exports (database queue; no daemon needed);
- daily 07:00 EAT — `reports:notify-overdue`;
- daily 08:00 EAT — `backup:remind` (stale-backup nag to admins);
- weekly Sun 02:00 EAT — `backup:run` → `storage/app/backups/*.sql.gz`.

Verify it fires: `tail ~/api/storage/logs/laravel.log` after a minute, or check
**Backups** in the admin UI after the weekly run.

## 9. Optional optimisations (do AFTER go-live, not before)

- `php artisan config:cache route:cache view:cache` — faster, but **bakes
  `.env` values**: any later `.env` edit requires re-running `config:cache`.
  The package deliberately ships without it.
- `php artisan queue:restart` after each deploy that changes code (the
  scheduler-driven worker picks it up automatically each minute anyway).

## 10. Backups & restore

- Automatic weekly dumps land in `~/api/storage/app/backups/` (retention: last
  10; the PHP dumper is used since `mysqldump` is normally absent on iFastNet).
- Download them from the admin UI (**Backups**) — they stream through a
  permission-checked API route.
- Restore procedure: **docs/backup-restore.md**.
- Also schedule a cPanel-level backup of `~/api/storage/app/backups/` if you
  want dumps outside the app database.

## 11. The official SDA logo

Two layers:

1. **Runtime (no deploy needed):** Admin → Settings accepts a
   PNG, JPEG or WebP logo of 1 MB or less (SVG is refused since phase 2: it could carry script); it replaces the placeholder in the app header
   and generated PDFs immediately.
2. **Before release:** the placeholder files must be replaced with the real
   artwork — `app/assets/brand/sda-logo.placeholder.{png,svg}` (app bundle)
   and `api/resources/brand/sda-logo.placeholder.{png,svg}` (PDFs/exports).
   This is a code change → rebuild `app/dist` (`npx expo export`) and re-run
   `build-package.sh --rebuild`.


### 11a. Build-time brand file (`app/brand.json`, phase 2, L15)

The native app's name, slug and URL scheme cannot change at run time, so they are build
configuration, read by `app/app.config.ts` from `app/brand.json`:

| Key | CUC value | Notes |
|---|---|---|
| `name` | `CUC Reporting` | Name under the icon on the phone |
| `slug` | `cuc-reporting` | Expo project slug |
| `scheme` | `cucreporting` | Deep-link scheme. Set once per deployment: changing it after release breaks links already sent |
| `splashBackgroundColor` | `#003365` | Copy of the navy brand token in `app/src/constants/theme.ts`; change both together |
| `adaptiveIconBackgroundColor` | `#e8ebf7` | Copy of the `neuBase` token |

A copy of the app for another field edits only this file before building. Everything else the
user sees (conference name, app name inside the app, logo, letterhead, level names, currency,
timezone, translations) is a setting the IT admin edits in the app, with no build.

## 12. Verification checklist

- [ ] `https://your-domain/` loads the login screen (SPA)
- [ ] `https://your-domain/api/v1/push/config` returns JSON (API alive)
- [ ] Log in as seeded admin → dashboard loads real data
- [ ] Admin → Backups lists a backup after the weekly cron (or run
      `php artisan backup:run` manually once to confirm)
- [ ] `php artisan schedule:list` shows the four scheduled commands
- [ ] Submit a test report as a pastor → officer can review it
