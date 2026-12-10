# Deployment Guide

Covers local development (Laragon on Windows), a typical production Linux deployment for the **Laravel API** (backend repo), and the **Next.js app** (public site + all panels, frontend repo). Commands are verified against `composer.json`/`package.json`; production specifics (host, domain, SMTP provider) are placeholders to be filled by the owner.

## 1. Environments

| Env | Purpose | Notes |
|---|---|---|
| Local | Development | Laragon, PHP 8.3, MySQL 8.0.30, Node 22, pnpm 10 |
| Staging (recommended) | Owner acceptance testing with demo data | Same stack as production, separate DB and `.env` |
| Production | Live institution | HTTPS only, `APP_DEBUG=false` |

## 2. Prerequisites

PHP 8.3 with extensions: `pdo_mysql`, `mbstring`, `intl`, `gd`, `zip`, `xml`, `xmlreader`, `xmlwriter`, `simplexml`, `dom`, `iconv`, `fileinfo`, `bcmath`, `openssl`, `curl`, `ctype`, `tokenizer` (PDF files use mPDF: `mbstring`, `gd`; Excel files: `zip`, `xml*`, `gd`). PDF and Excel requests raise their own limits to 512 MB of memory and 180 s, so PHP-FPM's `request_terminate_timeout` and Nginx's `fastcgi_read_timeout` must allow that. Composer 2. MySQL 8. Node 22 + pnpm 10 (Next.js; the backend needs no Node build). Web server: Nginx + PHP-FPM (or Apache). Supervisor (queue worker) and cron (scheduler).

## 3. Local setup (backend)

```bash
cd school-management-system-backend
composer install
cp .env.example .env            # .env already exists locally; keep your values
php artisan key:generate
# MySQL (Laragon): database `school-management-system-backend`, user root, empty password
php artisan migrate --seed      # roles, permissions, base data
php artisan serve               # API on http://localhost:8000  (or the Laragon virtual host)
php artisan storage:link        # uploaded pictures
php artisan schedule:work       # separate terminal: scheduled tasks
php artisan queue:work          # separate terminal: queued emails
```

Useful: `php artisan test --compact`, `vendor/bin/pint --dirty --format agent`, `vendor/bin/phpstan analyse`.
Mail locally uses `MAIL_MAILER=log` (emails appear in `storage/logs`). The queue worker must run for queued emails.

Local setup (frontend): `pnpm install` → create `.env.local` with `API_BASE_URL=http://localhost:8000` (server-only, the origin without `/api/v1`) and `SITE_URL=http://localhost:3000` → `pnpm dev` (http://localhost:3000). Backend `.env` needs `FRONTEND_URL=http://localhost:3000`.

## 4. Environment variables (backend)

| Variable | Production value / note |
|---|---|
| `APP_ENV` | `production` |
| `APP_DEBUG` | `false` |
| `APP_URL` | `https://api.<domain>` (also the address of uploaded pictures, which visitors' browsers load directly) |
| `APP_KEY` | generated once, never rotated casually (invalidates sessions/encrypted data) |
| `APP_TIMEZONE` | `Asia/Dhaka`; the time zone saved under Settings → General replaces it |
| `DB_CONNECTION=mysql`, `DB_HOST`, `DB_PORT`, `DB_DATABASE`, `DB_USERNAME`, `DB_PASSWORD` | dedicated DB user with privileges only on this schema |
| `SANCTUM_TOKEN_EXPIRATION` (minutes) | e.g. `480`; tokens are Bearer tokens held by Next.js in an httpOnly cookie |
| `QUEUE_CONNECTION=database`, `CACHE_STORE=database` | per spec (switchable to Redis later without code change) |
| `MAIL_MAILER=smtp`, `MAIL_HOST`, `MAIL_PORT`, `MAIL_USERNAME`, `MAIL_PASSWORD`, `MAIL_SCHEME`, `MAIL_FROM_ADDRESS`, `MAIL_FROM_NAME` | Fallback mailer. Once a host is saved under Settings → E-mail, that server is used instead |
| `FILESYSTEM_DISK=local` | files under `storage/app` (private) |
| `FRONTEND_URL` | Next.js origin(s): CORS allow-list and base of password-reset links |
| `TRUSTED_PROXIES` | address(es) of the Next.js server and of any proxy between it and PHP; see §6.1 |
| `LIMIT_*` | optional rate limit overrides, see `config/security.php` |
| `LOG_LEVEL` | `warning` or `error` in production |
| `BCRYPT_ROUNDS` | 12 |

Never commit `.env`. The first Super Admin comes from `SEED_ADMIN_EMAIL` and `SEED_ADMIN_PASSWORD`; outside local development that account must choose a new password at first sign-in. Remove the password from `.env` after seeding (then rebuild the config cache).

## 5. Production deployment (backend, Linux)

1. Provision server: Nginx + PHP-FPM 8.3, MySQL 8, Supervisor, cron, Certbot (HTTPS).
2. Create DB and a least-privilege DB user.
3. Deploy code (git pull or release directory): `composer install --no-dev --optimize-autoloader`.
4. `.env` as above; `php artisan key:generate` **only on first install**.
5. No asset build is needed (API only; PDF views are server-rendered Blade).
6. `php artisan migrate --force` (production blocks destructive commands via `DB::prohibitDestructiveCommands`).
7. `php artisan db:seed --force` on first install only (permissions, roles, Super Admin, class and subject setup, exam and fee types). With `APP_ENV=production` no demo data is created.
8. `php artisan storage:link` (website, event and profile pictures; documents stay private). Files are kept by Media Library under `storage/app/public/media` (pictures) and `storage/app/private/media` (documents); back up both. PHP needs `ext-exif`, `ext-fileinfo` and `ext-gd`. On an installation older than 2026-12-10, back up the database and `storage/app` before step 6: it copies existing files into Media Library.
9. Optimize: `php artisan config:cache && php artisan route:cache && php artisan view:cache && php artisan event:cache`.
10. Permissions: `storage` and `bootstrap/cache` writable by the PHP-FPM user (mPDF writes to `storage/framework/cache/mpdf`).
11. Nginx: root → `public/`, `try_files $uri $uri/ /index.php?$query_string`, deny dotfiles, never execute PHP under `public/storage`. Upload limits: `client_max_body_size 30M`, PHP `upload_max_filesize` ≥ 20M, `post_max_size` ≥ 30M, `max_file_uploads` ≥ 20 (the largest single file is a 20 MB lesson video; one request holds up to five 5 MB homework or admission files, or as many gallery photos as fit in 30 MB).

### Queue worker (Supervisor)
```ini
[program:school-queue]
command=php /var/www/school-backend/artisan queue:work --sleep=3 --tries=3 --backoff=60 --max-time=3600
user=www-data
numprocs=1
autostart=true
autorestart=true
stopwaitsecs=3600
stdout_logfile=/var/log/school-queue.log
```
Restart on each deploy: `php artisan queue:restart`.

### Scheduler (cron)
`* * * * * www-data cd /var/www/school-backend && php artisan schedule:run >> /dev/null 2>&1`
Scheduled tasks: publish due notices (every minute), submit expired online exam attempts (every minute), apply late fee fines (00:15). Without the scheduler none of these happen; without the queue worker no e-mail is sent.

## 6. Next.js app — public site + panels (frontend repo)

- Build: `pnpm install --frozen-lockfile && pnpm build`; run: `pnpm start` (Node 22) behind Nginx, kept alive by Supervisor or PM2. It needs a Node server (Server Actions, cookies, caching).
- Env: `API_BASE_URL` (server-only, the API **origin** such as `https://api.<domain>`, without `/api/v1`) and `SITE_URL` (the public address of the website, for canonical links, the sitemap and robots.txt). Set both before `pnpm build`. Only `NEXT_PUBLIC_*` values reach the browser; the API token is never one of them.
- The browser talks only to Next.js, except for uploaded pictures, which it loads from the API origin. Next.js calls the API server-side with the token from the httpOnly cookie.
- Domains (example): `https://<domain>` → Next.js (site + panels); `https://api.<domain>` → Laravel. HTTPS on both: the session cookie is `Secure`.
- `next.config.ts` accepts request bodies up to 30 MB; the proxy in front needs `client_max_body_size 30M` too.

### 6.1 Visitor addresses (required for rate limits and logs)

Every API call comes from the Next.js server, so it has to say who the visitor is:

1. The reverse proxy **in front of the Next.js app must set or append `X-Forwarded-For`**. Next.js keeps a value the visitor sent, so without this anyone can claim any address. Nginx: `proxy_set_header X-Forwarded-For $proxy_add_x_forwarded_for;` (and `Host`, `X-Forwarded-Proto`). Next.js passes on the last entry only.
2. Do not expose the Next.js port to the internet directly.
3. On the API set `TRUSTED_PROXIES` to the address Next.js connects from (`127.0.0.1` when both run on one machine and Next.js calls it locally), plus any proxy that appends to the header between them. Only those addresses are believed.
4. Leave `TRUSTED_PROXIES` empty and every visitor shares one address: the whole website could then send five forms a minute.

Rate limits: sign-in 5/min per account and address, 100/min per address, 20 per 15 minutes per account; password reset 3/min per e-mail and address, 20/min per address; public pages 300/min per address; public forms 5/min and 200/day per address.

## 7. CI (recommended)

The backend repo has `.github/workflows/tests.yml` (GitHub Actions: PHP 8.3, Node 22, `composer setup`, `composer ci:check`). The remote is GitLab, so add an equivalent `.gitlab-ci.yml` (same steps + frontend `pnpm lint`, `pnpm exec tsc --noEmit`, `pnpm build`). Not created yet; to be done on owner request.

## 8. Operations

| Topic | Practice |
|---|---|
| Backups | Spec excludes an in-app backup feature, but production needs **operational** backups: nightly `mysqldump` (with `--single-transaction`) + weekly copy of `storage/app` to off-server storage; test restores quarterly |
| Logs | `storage/logs/laravel.log` (daily rotation, `LOG_LEVEL=warning`); queue worker log; Nginx logs; `php artisan pail` for live tailing |
| Monitoring | `/up` health route for uptime checks; alert on failed jobs growth (`failed_jobs` count) and disk usage |
| Updates | Take a DB backup → deploy → `migrate --force` → `queue:restart` → clear/rebuild caches → smoke test login + one flow per panel |
| Rollback | Redeploy previous release; migrations are reversible via `migrate:rollback --step=N` only for the batch just applied and only if no data was written depends on it — prefer forward fixes |
| Security | HTTPS + HSTS; OS and PHP patches; strong DB/user passwords; restrict MySQL to localhost; `APP_DEBUG=false`; rotate SMTP credentials on staff changes; keep Composer/npm dependencies updated deliberately (no blind upgrades) |
| Data | Soft-deleted people data retained; periodic archive policy decided by the institution |

## 9. Release checklist

- [ ] Backend: tests, Pint, PHPStan green; frontend: `pnpm lint`, `tsc --noEmit`, `pnpm build` green
- [ ] `.env` reviewed (`APP_DEBUG=false`, HTTPS URLs, SMTP, `FRONTEND_URL`)
- [ ] DB backup taken; migrations reviewed
- [ ] Queue worker and scheduler running
- [ ] `TRUSTED_PROXIES` set and the web proxy sends `X-Forwarded-For` (check the IP on a test contact message)
- [ ] Institution name set in Settings (it is printed on every PDF)
- [ ] Super Admin password changed; default demo data absent in production
- [ ] Smoke test: login per role, admission submit from the site, attendance save, invoice + payment, notice email delivered
