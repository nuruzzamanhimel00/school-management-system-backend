# Project Progress

> Backend: `d:\laragon\www\school-management-system-backend`. Companion: `d:\laragon\www\school-management-system-frontend` (has its own `PROGRESS.md`).
> Status legend: ✅ completed and verified · 🟡 partial / partly unverified · ⏳ pending · ❌ broken

## 1. Project Overview

**API-only** Laravel backend for a school management system. The Next.js frontend renders the public website **and** all four panels (owner decision, revision 2, 2026-12-09). **Batches B1 (Foundation + §1 Admin management + §20 Roles & permissions) and B2 (§2 Academic management + §3 Teacher management incl. leave + §4 Class routine) are built.** The Inertia/React starter-kit UI that shipped with the scaffold is unused legacy and untouched (A20).

## 2. Technology Stack

PHP 8.3 (local 8.3.10) · Laravel 13.46.0 · Laravel Sanctum 4 (Bearer tokens) · spatie/laravel-permission 8.6 · Pest 4.7.8 · Larastan 3.16.0 (level 7) · Pint 1.32.3 · MySQL (dev, DB `school-management-system-backend`) / in-memory SQLite (tests) · queue/cache/session on the `database` driver. Legacy: Inertia, Wayfinder, Vite (unused).

## 3. Completed Modules (B1)

| Item | Status | Notes |
|---|---|---|
| Auth API (`/api/v1/auth`: login, logout, me, forgot/reset password, profile, change password, avatar) | ✅ | token expiry `SANCTUM_TOKEN_EXPIRATION` (default 480 min); throttled; Bangla/English messages |
| RBAC | ✅ | Spatie roles/permissions (guard `web` rows), catalog in `config/permissions.php`, 8 initial roles, `can:<permission>` route middleware, `Gate::before` for Super Admin |
| Admin management API (`/api/v1/admin/admins`) | ✅ | CRUD, activate/deactivate, role assignment; last-active-Super-Admin protection; no self-deactivate/delete; cannot grant Super Admin or permissions you lack |
| Roles & permissions API | ✅ | list/create/update/delete roles, sync permissions, catalog |
| System settings API | ✅ | institution/academic/general/mail groups; mail password stored encrypted |
| Activity logs API | ✅ | filterable, paginated; audit entries written by `ActivityLogger` |
| Dashboard API | 🟡 | B1 only returns admin/role counts; module stats arrive with their batches |
| Locale handling | ✅ | `Accept-Language` → user preference → settings default |
| Seeders | ✅ | permissions, roles, Super Admin (`SUPER_ADMIN_*` env, dev default `admin@school.test` / `Password@123`), demo users (local env only) |
| Tests | ✅ | 79 Pest tests |
| Docs | ✅ | `docs/api-spec.md` §3 rewritten to the implemented contract |

## 4. In-Progress Modules

None. Waiting for the owner's "start" for B3.

### B2 (built, committed locally) ✅

| Item | Status | Notes |
|---|---|---|
| Academic setup API (sessions, shifts, departments, groups, classes, sections, classrooms, subjects, class-subjects, periods, holidays, academic events, class teachers, subject teachers, syllabi + documents) | ✅ | one config-driven CRUD per resource; in-use delete refusal; make-session-current; `GET /admin/options/{source}` for dropdowns |
| Teacher management API (profile, qualifications, experience, documents, photo, password reset, activate/deactivate) | ✅ | teacher login account created with the profile; forced first-login password change; auto-generated employee ID skips numbers already taken (soft-deleted ones included) |
| Teacher leave (apply, overlap check, approve/reject/cancel) | ✅ | teacher self-service + admin review |
| Class routine (entries, clash check, substitutions, cancellations, week views) | ✅ | clash detection: teacher/room/section; `409 routine_conflict` with `conflicts[]`; weekday 0 = Saturday … 6 = Friday |
| Teacher panel API (`/teacher/*`: profile, assignments, routine, leave) | ✅ | |
| Tests | ✅ | 155 Pest tests |

## 5. Pending Tasks

Batch order (`docs/plan.md`): B2 Academic + Teacher + Routine · B3 Students + Guardians + Attendance + Notices/email · B4 Lessons/homework + panels · B5 Exams + Results + Certificates · B6 Fees + Salary + Events · B7 Online exam + Reports (dompdf, Excel) + public API · B8 public website + hardening + final report.

Deliberately deferred from B1 (tables/features not needed yet): `documents`, `number_sequences`, `email_logs` tables (added by the batch that first needs them); avatars stored on the public disk, not private storage.

## 6. Known Issues

- `.gitignore` excludes `CLAUDE.md`, `AGENTS.md`, `.claude/`, `.mcp.json`, `boost.json`, so the Claude configuration here is local-only unless the ignore rules change.
- `.github/workflows/tests.yml` targets GitHub but the remote is GitLab.
- PHPStan only reports 0 errors when run from an **uppercase drive path** (`D:\laragon\www\…`); from a lowercase `d:\` path it emits ~197 false `env()` positives. Environment quirk, not code.
- Legacy starter code (Inertia pages, Wayfinder) remains; the starter `ExampleTest`s were deleted (they needed a Vite build) but `tests/Pest.php` still has the starter stubs (`toBeOne`, `something()`) next to our helpers.
- Mail delivery (reset-password notification, SMTP) has been tested with the log/array mailer only. **UNVERIFIED** against a real SMTP server.
- Roles are assigned through the admin create/update endpoints (`roles: [id]`, integers), not a separate endpoint.

## 7. Architecture & Integration

- Flow: Route → thin Controller → FormRequest → Service (`DB::transaction`) → Eloquent → API Resource (`{data, meta, links}`). Domain failures use `App\Exceptions\DomainException` → `{message, code}`.
- Route groups: `auth:sanctum`, `active`, `panel:admin`, `throttle:api`. Spatie's `permission:` middleware doesn't work with the stateless sanctum guard, so routes use `can:`.
- `App\Models\Role::users()` is overridden (MorphToMany) because Sanctum switches the default guard to a provider-less one.
- CORS configured for the Next.js origin (`config/cors.php`); frontend reaches the API server-side only.
- Contract: `docs/api-spec.md`. Frontend consumes it in `lib/api` (frontend repo).
- Decided by the spec: single institution / no tenancy, Laravel Queue (database) for email, transactions for financial operations, audit logs, Bangla/English.
- Still open (defaults in `docs/00-mvp-analysis.md` §4): grading scale, expense-entry scope, number formats, working days/periods, SMTP details.

## 8. Recent Changes

| Date | Change | Files |
|---|---|---|
| 2026-12-09 | **B1 built:** Sanctum + Spatie installed; migrations (user fields, role/permission metadata, settings, activity logs); services, controllers, requests, resources, middleware; seeders; en/bn lang files; 79 tests; `docs/api-spec.md` §3. | `app/**`, `routes/api.php`, `config/**`, `database/**`, `lang/**`, `tests/**`, `docs/api-spec.md` |
| 2026-12-09 | **B2 built:** academic setup, teachers (+documents, leave), class routine (+substitutions/cancellations), teacher panel API; new permissions in `config/permissions.php`; seeders (demo teachers, classes, routine); 76 more tests (155 total); `docs/api-spec.md` §3A. Smoke testing against the live API found and fixed a bug: auto-generated teacher employee IDs collided with seeded/hand-entered ones (`TeacherService::nextEmployeeId()` now skips used numbers; regression test added). | `app/**`, `database/**`, `routes/api.php`, `config/permissions.php`, `lang/**`, `tests/**`, `docs/api-spec.md` |
| 2026-12-09 | Plan revision 2 / multi-language restore / design docs (docs only). | `docs/*.md`, `CLAUDE.md` |

## 9. Testing Status

| Check | Date | Result |
|---|---|---|
| `php artisan test --compact` | 2026-12-09 | ✅ 155 passed (B1 79 + B2 76) |
| `vendor/bin/pint --test` | 2026-12-09 | ✅ pass |
| `vendor/bin/phpstan analyse` (level 7, from `D:\` path) | 2026-12-09 | ✅ 0 errors |
| `php artisan migrate:fresh --seed` (own MySQL DB only) | 2026-12-09 | ✅ pass |
| Live API smoke via curl and via the Next.js app | 2026-12-09 | ✅ login, `me`, admin create/delete, role-restricted access, forced password change |
| Real SMTP delivery | — | ❌ not tested (UNVERIFIED) |

## 10. Next Steps

1. Owner reviews B2 (both repos committed locally on `himel`, not pushed) and says **"start"** for B3.
2. B3: Students (§5), Guardians (§11), Attendance (§8), Notices/email (§14) — API + Next.js screens.
3. Existing role grants: roles created before B2 don't automatically get the new B2 permissions — re-run `php artisan db:seed` (or tick them in the Roles & permissions matrix) on an existing database.
4. Decide whether to un-ignore `CLAUDE.md`/`.claude` so the setup is shared.
