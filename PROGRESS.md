# Project Progress

> Backend: `d:\laragon\www\school-management-system-backend`. Companion: `d:\laragon\www\school-management-system-frontend` (has its own `PROGRESS.md`).
> Status legend: ✅ completed and verified · 🟡 partial · ⏳ pending · ❌ broken

## 1. Project Overview

Laravel backend for a school management system, to serve the Next.js frontend. As of 2026-12-09 it is a fresh Laravel React/Inertia starter-kit scaffold; no school-management features exist.

## 2. Technology Stack

PHP 8.3 (local 8.3.10) · Laravel 13.46.0 · Inertia Laravel 3.8.0 + `@inertiajs/react` ^3 · Wayfinder 0.1.23 · React ^19.2 / TypeScript ^5.7 · Tailwind ^4 · Vite via vite-plus 1.8.0 · Pest 4.7.8 · Larastan 3.16.0 (level 7) · Pint 1.32.3 · Laravel Boost 2.11.1 · SQLite · session/cache/queue on the `database` driver.

## 3. Completed Modules

| Item | Status | Notes |
|---|---|---|
| Laravel scaffold + Inertia/React welcome page | ✅ | `GET /` route `home` |
| Framework tables (users, password_reset_tokens, sessions, cache, jobs, failed_jobs…) | ✅ | migrations exist; applied state of local DB not checked |
| `User` model + factory | ✅ | uses `#[Fillable]`/`#[Hidden]` attributes |
| App defaults (CarbonImmutable, prod destructive-command guard, prod password rules) | ✅ | `AppServiceProvider::configureDefaults` |
| Health check `/up` | ✅ | |
| CI workflow | ✅ | `.github/workflows/tests.yml` (GitHub Actions syntax; repo remote is GitLab, so it won't run there) |
| Claude Code configuration (`CLAUDE.md`, `PROGRESS.md`, project skill) | ✅ | Added 2026-12-09 |

## 4. In-Progress Modules

None.

## 5. Pending Tasks

Scope is defined by `docs/School & College Management System – Final MVP Module List.txt` (22 MVP sections). **All are ⏳ pending (0 implemented):**

1. Super Admin & Admin management (dashboard, admins, roles/permissions, system settings, activity logs)
2. Academic management (sessions, classes, groups, sections, shifts, subjects, routines, calendar, promotion/transfer)
3. Teacher management · 4. Teacher class & routine management
5. Student management (admission, profile, academics) · 6. Student panel
7. Lesson & study material · 8. Attendance (student, teacher, guardian emails)
9. Examination · 10. Result & grading (configurable BD grading)
11. Parent/guardian management & panel
12. Fees & manual payments (no online gateway) · 13. Teacher salary (admin side only)
14. Notices & email notifications (queued) · 15. Website & online admission
16. Online exam & e-learning (URL-based live class) · 17. Certificates & documents
18. Basic events · 19. Basic reports & export (PDF/Excel) · 20. Roles & permissions (8 initial roles)

Cross-cutting prerequisites (all ⏳): REST API routing (`routes/api.php`) · Sanctum auth · Spatie Laravel Permission · MySQL switch for dev/prod · PDF + Excel libraries · CORS for the Next.js origin · audit-log mechanism · i18n (Bangla/English) strategy · Form Requests, API Resources, policies, factories/seeders per model · Pest feature tests · decide the fate of the Inertia/React UI.

## 6. Known Issues

- `tests/Feature/ExampleTest` fails with HTTP 500 (`ViteManifestNotFoundException`) because `public/build/manifest.json` doesn't exist; resolved by `npm run build`. Environment prerequisite, not a code bug.
- `tests/Pest.php` has starter-kit stubs (`toBeOne`, `something()`).
- `composer.json` name `laravel/blank-react-starter-kit`; `APP_NAME=Laravel` default.
- `docs/` contains only the MVP spec and is untracked in git.
- Spec vs reality: spec specifies MySQL, but local `.env` uses SQLite; spec specifies Sanctum, Spatie Permission, PDF and Excel libraries, none installed.
- `.gitignore` excludes `CLAUDE.md`, `AGENTS.md`, `.claude/`, `.mcp.json`, `boost.json`, so Claude configuration here is local-only unless the ignore rules change.
- `.github/workflows/tests.yml` targets GitHub but the remote is GitLab.

## 7. Architecture & Integration

- Monolith-style starter kit: Inertia pages in `resources/js/pages`, Blade root `resources/views/app.blade.php`. No service/repository layer.
- **Integration with frontend: not started.** No API routes; CORS defaults only (`api/*`, any origin, no credentials); no Sanctum. JSON error rendering already forced for `api/*`.
- Decided by the spec: Sanctum for auth, Spatie Laravel Permission for roles/permissions (backend-validated), MySQL, Laravel Queue (database driver) for email, single institution / no tenancy, Next.js frontend with separate Admin/Teacher/Student/Parent panels, DB transactions for financial operations, audit logs.
- Still open (need user approval): Sanctum SPA-cookie vs bearer-token mode; CORS origin config; API versioning and response envelope; keep or drop the Inertia UI; timing of the SQLite→MySQL switch.
- Wayfinder output is local to this repo's Vite bundle and cannot serve the Next.js app.
- Rules and conventions: `CLAUDE.md` §9–10 and the `exposing-api-for-nextjs` skill.

## 8. Recent Changes

| Date | Change | Files |
|---|---|---|
| 2026-12-09 | (User) added the product spec `docs/School & College Management System – Final MVP Module List.txt`; setup docs below were updated to reflect it. | `docs/` |
| 2026-12-09 | Added Claude Code configuration: project `CLAUDE.md` (imports Boost `AGENTS.md`), this file, and skill `exposing-api-for-nextjs`. Existing Boost skills, `AGENTS.md`, `.mcp.json`, `boost.json` untouched. No application code, routes, migrations, or dependencies changed. | `CLAUDE.md`, `PROGRESS.md`, `.claude/skills/exposing-api-for-nextjs/SKILL.md` |

## 9. Testing Status

| Check | Date | Result |
|---|---|---|
| `php artisan test --compact` | 2026-12-09 | 🟡 1 passed, 1 failed (`Feature\ExampleTest`, missing Vite manifest — see Known Issues) |
| `vendor/bin/pint --test` | 2026-12-09 | ✅ passed |
| `vendor/bin/phpstan analyse` (level 7) | 2026-12-09 | ✅ 0 errors |
| `npm run types:check` (`tsc --noEmit`) | 2026-12-09 | ✅ passed |
| `npm run build` / `npm run check` | — | not run |

## 10. Next Steps

1. Run `npm run build` so `ExampleTest` passes and the baseline is green.
2. Settle the open decisions in §7 (auth mode, response envelope, MySQL switch, Inertia UI).
3. On approval, build foundations in this order: API routing + Sanctum auth → Spatie roles/permissions (spec §1, §20) → Academic Year/Class/Section/Subject (spec §2, prerequisites for almost everything) → Student and Teacher management; each module as models → migrations → factories → Form Requests → Resources → policies → Pest tests.
4. Publish the REST contract to the frontend `PROGRESS.md` as endpoints land.
5. Decide whether to un-ignore `CLAUDE.md`/`.claude` so the setup is shared.
