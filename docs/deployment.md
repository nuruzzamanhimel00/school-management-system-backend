# Deployment Guide

Covers local development (Laragon on Windows), a typical production Linux deployment for the **Laravel API** (backend repo), and the **Next.js app** (public site + all panels, frontend repo). Commands are verified against `composer.json`/`package.json`; production specifics (host, domain, SMTP provider) are placeholders to be filled by the owner.

## 1. Environments

| Env | Purpose | Notes |
|---|---|---|
| Local | Development | Laragon, PHP 8.3, MySQL 8.0.30, Node 22, pnpm 10 |
| Staging (recommended) | Owner acceptance testing with demo data | Same stack as production, separate DB and `.env` |
| Production | Live institution | HTTPS only, `APP_DEBUG=false` |

## 2. Prerequisites

PHP 8.3 with extensions: `pdo_mysql`, `mbstring`, `intl`, `gd`, `zip`, `xml`, `fileinfo`, `bcmath`, `openssl`, `curl`, `ctype`, `tokenizer`. Composer 2. MySQL 8. Node 22 + pnpm 10 (Next.js; the backend needs no Node build). Web server: Nginx + PHP-FPM (or Apache). Supervisor (queue worker) and cron (scheduler).

## 3. Local setup (backend)

```bash
cd school-management-system-backend
composer install
cp .env.example .env            # .env already exists locally; keep your values
php artisan key:generate
# MySQL (Laragon): database `school-management-system-backend`, user root, empty password
php artisan migrate --seed      # roles, permissions, base data
php artisan serve               # API on http://localhost:8000  (or the Laragon virtual host)
php artisan queue:work          # separate terminal: queued emails
```

Useful: `php artisan test --compact`, `vendor/bin/pint --dirty --format agent`, `vendor/bin/phpstan analyse`.
Mail locally uses `MAIL_MAILER=log` (emails appear in `storage/logs`). The queue worker must run for queued emails.

Local setup (frontend): `pnpm install` → create `.env.local` with `API_BASE_URL=http://localhost:8000/api/v1` (server-only, name finalised in B1 and recorded in frontend `CLAUDE.md`) → `pnpm dev` (http://localhost:3000). Backend `.env` needs `FRONTEND_URL=http://localhost:3000`.

## 4. Environment variables (backend)

| Variable | Production value / note |
|---|---|
| `APP_ENV` | `production` |
| `APP_DEBUG` | `false` |
| `APP_URL` | `https://admin.<domain>` |
| `APP_KEY` | generated once, never rotated casually (invalidates sessions/encrypted data) |
| `APP_TIMEZONE` / settings timezone | `Asia/Dhaka` |
| `DB_CONNECTION=mysql`, `DB_HOST`, `DB_PORT`, `DB_DATABASE`, `DB_USERNAME`, `DB_PASSWORD` | dedicated DB user with privileges only on this schema |
| `SANCTUM_TOKEN_EXPIRATION` (minutes) | e.g. `480`; tokens are Bearer tokens held by Next.js in an httpOnly cookie |
| `QUEUE_CONNECTION=database`, `CACHE_STORE=database` | per spec (switchable to Redis later without code change) |
| `MAIL_MAILER=smtp`, `MAIL_HOST`, `MAIL_PORT`, `MAIL_USERNAME`, `MAIL_PASSWORD`, `MAIL_SCHEME`, `MAIL_FROM_ADDRESS`, `MAIL_FROM_NAME` | SMTP provider of the institution |
| `FILESYSTEM_DISK=local` | files under `storage/app` (private) |
| `FRONTEND_URL` | Next.js origin(s): CORS allow-list and base of password-reset links (added in B1) |
| `LOG_LEVEL` | `warning` or `error` in production |
| `BCRYPT_ROUNDS` | 12 |

Never commit `.env`. Seed credentials for the first Super Admin come from environment variables read by the seeder (`SUPER_ADMIN_EMAIL`, `SUPER_ADMIN_PASSWORD`) and must be changed on first login.

## 5. Production deployment (backend, Linux)

1. Provision server: Nginx + PHP-FPM 8.3, MySQL 8, Supervisor, cron, Certbot (HTTPS).
2. Create DB and a least-privilege DB user.
3. Deploy code (git pull or release directory): `composer install --no-dev --optimize-autoloader`.
4. `.env` as above; `php artisan key:generate` **only on first install**.
5. No asset build is needed (API only; PDF views are server-rendered Blade).
6. `php artisan migrate --force` (production blocks destructive commands via `DB::prohibitDestructiveCommands`).
7. `php artisan db:seed --class=ProductionSeeder` on first install only (roles, permissions, settings defaults, Super Admin).
8. `php artisan storage:link` (public website images only).
9. Optimize: `php artisan config:cache route:cache view:cache event:cache`.
10. Permissions: `storage` and `bootstrap/cache` writable by the PHP-FPM user.
11. Nginx: root → `public/`, `try_files $uri $uri/ /index.php?$query_string`, client_max_body_size ≥ upload limit (30M: a 20 MB lesson video, or five 5 MB homework files), PHP `upload_max_filesize` ≥ 20M and `post_max_size` ≥ 30M, deny dotfiles.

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
Scheduled tasks (added with their modules): publish scheduled notices/lessons, due-fee reminder emails, monthly attendance summary emails, prune old logs.

## 6. Next.js app — public site + panels (frontend repo)

- Build: `pnpm install --frozen-lockfile && pnpm build`; run: `pnpm start` (Node 22) behind Nginx/PM2, or deploy to a Node-capable host (it needs a Node server: Server Actions, cookies and caching are used).
- Env: `API_BASE_URL` (server-only, e.g. `https://api.<domain>/api/v1`), `SITE_URL` for metadata/sitemap, `REVALIDATE_SECRET` for the cache-revalidation webhook. Only `NEXT_PUBLIC_*` values reach the browser; the API token is never one of them.
- The browser talks only to Next.js; Next.js calls the API server-side with the token from the httpOnly cookie. Public content uses `use cache` + `cacheLife` and tag revalidation; panel data is never cached across users.
- Domains (example): `https://<domain>` → Next.js (site + panels); `https://api.<domain>` → Laravel API only. Use HTTPS on both; set the cookie `Secure` in production.
- Read Next.js deployment docs in `node_modules/next/dist/docs/app/getting-started/deploying.md` and `guides/production-checklist.md` before the first deploy.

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
| Security | HTTPS + HSTS; OS and PHP patches; strong DB/user passwords; restrict MySQL to localhost; rotate SMTP credentials on staff changes; keep Composer/npm dependencies updated deliberately (no blind upgrades) |
| Data | Soft-deleted people data retained; periodic archive policy decided by the institution |

## 9. Release checklist

- [ ] Backend: tests, Pint, PHPStan green; frontend: `pnpm lint`, `tsc --noEmit`, `pnpm build` green
- [ ] `.env` reviewed (`APP_DEBUG=false`, HTTPS URLs, SMTP, `FRONTEND_URL`)
- [ ] DB backup taken; migrations reviewed
- [ ] Queue worker and scheduler running
- [ ] Super Admin password changed; default demo data absent in production
- [ ] Smoke test: login per role, admission submit from the site, attendance save, invoice + payment, notice email delivered
