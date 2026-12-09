# Project Progress

> Backend: `d:\laragon\www\school-management-system-backend`. Companion: `d:\laragon\www\school-management-system-frontend` (has its own `PROGRESS.md`).
> Status legend: ✅ completed and verified · 🟡 partial · ⏳ pending · ❌ broken

## 1. Project Overview

**API-only** Laravel backend for a school management system. The Next.js frontend renders the public website **and** all four panels (owner decision, revision 2, 2026-12-09). As of 2026-12-09 this repo is a fresh Laravel React/Inertia starter-kit scaffold (unused legacy UI); no school-management features exist.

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

Cross-cutting prerequisites (all ⏳): Sanctum token auth API (`install:api`) · Spatie Laravel Permission · run migrations on MySQL · PDF + Excel libraries (B7) · `/api/v1` routing + CORS for the Next.js origin · audit-log mechanism · Form Requests, services, API Resources, policies, factories/seeders per model · Pest feature tests · (frontend repo: API client, auth/session layer, i18n, UI kit, panel layouts — see its `PROGRESS.md`).

Build order and batch contents: `docs/plan.md` (B1 → B8; each batch = backend API + Next.js screens). **Waiting for the owner's "start" before B1.**

## 6. Known Issues

- `tests/Feature/ExampleTest` fails with HTTP 500 (`ViteManifestNotFoundException`) because `public/build/manifest.json` doesn't exist; resolved by `npm run build`. Environment prerequisite, not a code bug.
- `tests/Pest.php` has starter-kit stubs (`toBeOne`, `something()`).
- `composer.json` name `laravel/blank-react-starter-kit`; `APP_NAME=Laravel` default.
- `docs/` (spec + design docs) is untracked in git.
- Spec vs reality: `.env` now points to MySQL (DB exists; migrations not yet run by us); Sanctum, Spatie Permission (B1), PDF and Excel libraries (B7) are not installed yet.
- `.gitignore` excludes `CLAUDE.md`, `AGENTS.md`, `.claude/`, `.mcp.json`, `boost.json`, so Claude configuration here is local-only unless the ignore rules change.
- `.github/workflows/tests.yml` targets GitHub but the remote is GitLab.

## 7. Architecture & Integration

- Current code is the starter kit: Inertia pages in `resources/js/pages`, Blade root `resources/views/app.blade.php` — **unused legacy, left untouched** (A20). No service layer yet.
- **Integration with frontend: not started.** No API routes yet; CORS defaults only. JSON error rendering already forced for `api/*`. Contract to be built: `docs/api-spec.md`.
- **Decided (owner, revision 2, 2026-12-09):** Laravel = API only; Next.js = public website **and** the Admin/Teacher/Student/Parent panels; auth = Sanctum Bearer tokens (httpOnly cookie in Next.js) + Spatie Laravel Permission; MySQL; service-based architecture; English docs; batches of 3–4 modules (API + screens), error-check + local commit per batch in each repo (no push), permission requested before each next batch. This **supersedes** the earlier "panels in Inertia / session auth / Sanctum deferred / public-site-only" decision.
- **Decided by the spec:** single institution / no tenancy, Laravel Queue (database driver) for email, DB transactions for financial operations, audit logs, Bangla/English.
- Still open (owner answers welcome, defaults in `docs/00-mvp-analysis.md` §4 apply): default grading scale, expense-entry scope, number formats, working days/periods, SMTP details.
- Wayfinder output is local to this repo's Vite bundle and cannot serve the Next.js app; the REST contract replaces it.
- Rules and conventions: `CLAUDE.md` §9–10 and the `exposing-api-for-nextjs` skill.

## 8. Recent Changes

| Date | Change | Files |
|---|---|---|
| 2026-12-09 | Multi-language briefly removed then **restored at the owner's request**: Bangla + English stays (net effect: revision 2 content, no change to the multi-language design). No code. | `docs/*.md`, `CLAUDE.md`, `PROGRESS.md` |
| 2026-12-09 | **Plan revision 2 (docs only):** owner changed the architecture to Laravel API-only + Next.js for site and all panels. Rewrote `docs/00-mvp-analysis.md`, `trd.md`, `plan.md`, `ui-spec.md`; updated `prd.md`, `app-flow.md`, `schema.md`, `deployment.md`; added `docs/api-spec.md`; updated `CLAUDE.md`, this file and the skill. No code. Not committed. | `docs/*.md`, `CLAUDE.md`, `PROGRESS.md`, `.claude/skills/exposing-api-for-nextjs/SKILL.md` |
| 2026-12-09 | Batch B0: wrote the design documentation set (no code): `docs/00-mvp-analysis.md`, `prd.md`, `trd.md`, `app-flow.md`, `schema.md`, `ui-spec.md`, `deployment.md`, `plan.md`. Recorded owner decisions in `CLAUDE.md`/`PROGRESS.md`. Not committed. | `docs/*.md`, `CLAUDE.md`, `PROGRESS.md` |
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

1. (Optional, backend baseline) `npm run build` makes the legacy `ExampleTest` pass; irrelevant to the API-only direction.
2. Owner reviews `docs/*` (PRD §6 questions) and says **"start"**.
3. Execute `docs/plan.md` batch by batch (B1 foundation + admin + RBAC → B2 academic/teacher/routine → B3 students/guardians/attendance/notices → …), gate + local commit + permission request after each.
4. Publish the REST contract to the frontend `PROGRESS.md` as endpoints land.
5. Decide whether to un-ignore `CLAUDE.md`/`.claude` so the setup is shared.
