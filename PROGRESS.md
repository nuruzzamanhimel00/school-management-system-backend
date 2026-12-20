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

None. All eight batches are built and committed locally. See `docs/final-report.md`.

### Page & Nav CMS (built, not committed) ✅

| Item | Status | Notes |
|---|---|---|
| Tables | ✅ | `cms_pages`, `cms_page_contents`, `cms_menu_items` (`2026_12_16_100000_create_cms_tables`); models `CmsPage`, `CmsPageContent` (pictures via `HasImage`), `CmsMenuItem`; enums `CmsContentType`, `CmsMenuLocation`; `config/cms.php` (fixed page slugs, `defaults_path`) |
| Default data | ✅ | `database/seeders/data/cms/pages/<slug>.json` + `menus.json`, read and validated by `CmsDefaultsLoader` (a malformed file stops with a message naming it); `CmsSeedService` (idempotent, first-run import of the old website sections), `CmsDefaultsSeeder` (in `DatabaseSeeder`), `CmsResetService` |
| API | ✅ | `routes/api/cms.php` (admin pages, menus, reset), `public/cms`; services `CmsPageService`, `CmsMenuService`, `CmsPublicService`; docs `api-spec.md` §3F.11 |
| Permissions | ✅ | `cms.pages.{read,update,reset}`, `cms.nav.{read,update}`, no role default. Existing databases: `migrate`, `db:seed --class=PermissionSeeder`, `db:seed --class=CmsDefaultsSeeder` |
| Tests | ✅ | `tests/Feature/Cms/CmsTest.php` (fixtures in `tests/Fixtures/cms`, plus one test that seeds the real default files) |

### B8 (built, committed locally) ✅

| Item | Status | Notes |
|---|---|---|
| Hardening | ✅ | Trusted proxy and visitor address, rate limits, API security headers, forced password change in the API, admin privilege guard, SMTP password protection |
| Late MVP gaps | ✅ | SMTP settings now used for all mail, exam schedule e-mail, dashboard cards (§1), teacher's assigned students (§3) |

### B7 (built, committed locally) ✅

| Item | Status | Notes |
|---|---|---|
| Online exam (§16) | ✅ | Question bank, exams, timed attempts with autosave, auto-submit command, grading, live class links |
| Reports (§19) | ✅ | 14 reports (screen, PDF, Excel) and 17 document PDFs, English and Bangla (mPDF) |
| Public API + website management (§15) | ✅ | 17 public routes, sections, news, gallery, contact messages, admission circulars |

### B6 (built, committed locally) ✅

| Item | Status | Notes |
|---|---|---|
| Fee types, class/group/student amounts, discounts and waivers, fine rules, monthly and one-off invoice generation | ✅ | daily `fees:apply-fines`; advance money applied to new invoices |
| Manual payments (cash, bank, bKash, Nagad, Rocket), verify, approve, receipt, refunds, dues, reminders, student history, student/parent views, dashboard figures | ✅ | no online payment (spec §12) |
| Expenses, salary structures, bonus/deduction, monthly sheets, approval, payment, payslip, history | ✅ | no teacher salary screen (spec §13); salary payments create expenses |
| School events with image, publish, "event notice" (+ e-mail), panel lists | ✅ | separate from the academic calendar |
| Tests | ✅ | 336 Pest tests |

### B5 (built, committed locally) ✅

| Item | Status | Notes |
|---|---|---|
| Exam types, exams, papers with component maximums, status, seat plan, invigilators, exam routine for students/parents/teachers | ✅ | time and room clash checks |
| Marks: entry (teacher/office), submit, verify, approve, reopen, absent | ✅ | teachers only for their own class + section + subject; locks logged |
| Grade scales, `GradeCalculator`, result processing, approval, publication, merit list, marksheet, history, result e-mail | ✅ | BD GPA 5.00 scale seeded; to be confirmed by the institution |
| Certificate templates, testimonial / TC / character certificates with sequential numbers, revoke, ID card data, student documents | ✅ | PDF files come in B7 (screens print cleanly) |
| Tests | ✅ | 307 Pest tests |

### B4 (built, committed locally) ✅

| Item | Status | Notes |
|---|---|---|
| Chapters, topics, lessons, materials (upload / YouTube / Drive / note), scheduling, section access, download and completion tracking | ✅ | teachers limited to their assigned class + subject + section |
| Homework: create, attachments, student submit/resubmit with files, late flag, grading | ✅ | |
| Student panel API (`/student/*`) + parent routine, teachers, events | ✅ | |
| Student leave (student/guardian apply; class teacher or office reviews), complaints, parent–teacher messages, meetings, teacher class notices | ✅ | teacher-leave endpoints now return teacher applications only |
| Tests | ✅ | 248 Pest tests |

### B3 (built, committed locally) ✅

| Item | Status | Notes |
|---|---|---|
| Admission applications (office entry, review, approve → student + guardian + enrollment, reject, documents) | ✅ | approval is atomic; siblings share one guardian record; confirmation e-mail once |
| Students (profile, photo, private documents, status, placement, optional/4th subjects, internal/out transfer, login, delete guard) | ✅ | student UID / admission no auto-generated; section capacity and roll uniqueness enforced |
| Promotion (preview + transactional bulk promote/repeat/graduate) | ✅ | safe to re-run (`already_in_target` skipped) |
| Guardians (CRUD, link/unlink with primary + e-mail consent, login, password reset) + Parent panel API (`/parent/*`) | ✅ | a guardian only reaches their own children |
| Attendance: student daily + subject-wise, corrections with history, weekend/holiday/future/session checks, monthly register + %, absent e-mail (once), monthly summary e-mail; teacher manual + check-in/out with late/early minutes | ✅ | percentage rule in `AttendanceCalculator` |
| Notices (audience targeting, schedule, expiry, attachments, publish/unpublish) + `notices:publish-due` scheduler | ✅ | e-mail queued once per notice |
| E-mail infrastructure (`email_logs`, `SendLoggedEmail` job with retries, compose, retry, failed-jobs admin) | ✅ | tested with `Mail::fake()` / array mailer; real SMTP UNVERIFIED |
| Tests | ✅ | 217 Pest tests (B1 79 + B2 76 + B3 62) |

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

No batch is left. Open items are the known issues below and the owner's checks in `docs/final-report.md`.

Deliberately deferred: tables are added by the batch that first needs them (`number_sequences` and the later batches' tables are still to come); avatars are stored on the public disk, documents on the private disk.

## 6. Known Issues

- 2026-12-10: the time zone setting reinterprets stored times if changed after data exists; leave days still count off days and holidays.
- 2026-12-10: pictures and documents are in Media Library; the files from before the move are left in place.
- B8: student and applicant photos are on the public disk (unguessable names only).
- B8: the per-login-name sign-in limit lets someone block another person's sign-in for up to 15 minutes.
- B8: gallery upload allows 20 images of 5 MB, more than the 30 MB request limit of the web app.
- B8: set `TRUSTED_PROXIES` where the API is called by the web app, or every visitor shares the web server's address for rate limits.

- B7: PDFs print the institution name from Settings; until it is set they show "Laravel".
- B7: a database that already exists needs the new `online_exams.*`, `reports.*` and `website.*` permissions ticked. Certificate templates already in the database keep the old wording (the seeder no longer repeats "শ্রেণি").
- B7: expired exam attempts are closed by the scheduler (`online-exams:close-expired`).
- B7: render time and memory for very large PDF (2000-row limit) or Excel reports are unmeasured; no XLSX was opened in Excel; printing was not tried.
- B6: fine, discount and advance rules (api-spec §3E) are defaults — confirm with the institution. "Fees collected" counts approved payments gross of refunds.
- B6: a database that already exists needs the new `fees.*`, `salary.*` and `events.*` permissions ticked (the accountant role also needs the four academic read permissions), and `php artisan db:seed --class=FeeSeeder` for the fee types.
- B6: fines and scheduled notices need the scheduler; payment and due e-mails need the queue worker.

- B5: marks and GPA rules treat only the total pass mark (no separate written/MCQ pass marks) — confirm with the institution.
- B5: a database that already exists needs the new `exams.*`, `results.*` and `certificates.*` permissions ticked, and `php artisan db:seed --class=ExamSeeder` for exam types, the grade scale and templates.

- `.gitignore` excludes `CLAUDE.md`, `AGENTS.md`, `.claude/`, `.mcp.json`, `boost.json`, so the Claude configuration here is local-only unless the ignore rules change.
- `.github/workflows/tests.yml` targets GitHub but the remote is GitLab.
- PHPStan only reports 0 errors when run from an **uppercase drive path** (`D:\laragon\www\…`); from a lowercase `d:\` path it emits ~197 false `env()` positives. Environment quirk, not code.
- Legacy starter code (Inertia pages, Wayfinder) remains; the starter `ExampleTest`s were deleted (they needed a Vite build) but `tests/Pest.php` still has the starter stubs (`toBeOne`, `something()`) next to our helpers.
- Mail delivery (reset-password notification, SMTP) has been tested with the log/array mailer only. **UNVERIFIED** against a real SMTP server.
- 2026-12-10: the app time zone is now `Asia/Dhaka` (was UTC). Times typed on the screens and teacher check-ins were being read/recorded 6 hours off. Add `APP_TIMEZONE=Asia/Dhaka` to existing `.env` files (it is also the config default).
- B3: the scheduler (`php artisan schedule:work` or a cron entry) and a queue worker (`php artisan queue:work`) must run for scheduled notices and queued e-mail in a real deployment. UNVERIFIED outside tests.
- 2026-12-10: the admin notice list now includes `documents`, so users with read-only notice access can download attachments.
- A `date` column compared with a plain `'Y-m-d'` string can miss on SQLite (tests) because Eloquent stores a time part; use `whereDate` for lookups (fixed in `TeacherAttendanceService::upsert`).
- Roles are assigned through the admin create/update endpoints (`roles: [id]`, integers), not a separate endpoint.

- Existing databases: role defaults are applied only when a role is first created, so `db:seed` does **not** add new permissions to existing roles. Tick them in the Roles & permissions matrix (or `migrate:fresh --seed` on a development database).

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
| 2026-12-20 | `DashboardDemoSeeder` (local only, additive, safe to rerun, sends no e-mail): six months of admissions, tuition invoices and cash payments, and student and teacher attendance up to today, so the dashboard graphs have data. Added to `DatabaseSeeder`; run alone with `php artisan db:seed --class=DashboardDemoSeeder`. |
| 2026-12-20 | **Certificate PDF redesign** (owner request): the website’s logo (uploaded, else the built-in one) and a faint watermark, new frame; a long or revoked certificate uses smaller type to stay one page. `PdfRenderer` draws a watermark when a view declares one. No API change. | `resources/views/pdf/certificate.blade.php`, `app/Services/Pdf/{DocumentPdfs,PdfRenderer}.php`, `resources/branding/logo-{lockup,mark}.svg` |
| 2026-12-17 | **Student-leave review lists are ordered by leave date, latest first** (owner request): `GET admin/student-leaves` and `GET teacher/student-leaves` now sort by `from_date` desc, then `id` desc. Students' and parents' own lists are unchanged. | `app/Http/Controllers/Api/V1/{Admin/Engagement,Teacher}/StudentLeaveController.php`, `tests/Feature/Engagement/StudentLeaveTest.php`, `docs/api-spec.md` |
| 2026-12-17 | **Teachers may check out more than once a day** (owner request): `POST teacher/attendance/check-out` no longer answers `422 attendance_already_checked_out`; each call records the current time as the check-out and recalculates `early_leave_minutes`, and each is written to the activity log. Check-in is still once a day. | `app/Services/Attendance/TeacherAttendanceService.php`, `lang/{en,bn}/messages.php`, `tests/Feature/Attendance/TeacherAttendanceTest.php`, `docs/api-spec.md` |
| 2026-12-16 | **Institution logo & favicon:** `POST` / `DELETE admin/settings/institution/{logo|favicon}` (multipart `file`; picture kept by Media Library on the `institution/logo_file` and `institution/favicon_file` settings rows, `App\Support\InstitutionBranding`); `logo_url` / `favicon_url` (null = default) come with `GET admin/settings/institution` ("" when none), `/public/site` → `institution.*`, and `/auth/me` → `school.logo_url`. | `app/Support/InstitutionBranding.php`, `app/Models/Setting.php`, `app/Http/Controllers/Api/V1/Admin/InstitutionBrandingController.php`, `routes/api.php`, `tests/Feature/Admin/SettingsTest.php` |
| 2026-12-16 | **Page & Nav CMS:** fixed pages, contents and menus editable from the panel, public `GET public/cms`, reset action; permissions `cms.*`; `CmsDefaultsSeeder`. | `app/**/Cms*`, `config/cms.php`, `database/**`, `routes/api/cms.php`, `tests/Feature/Cms` |
| 2026-12-10 | Settings time zone, currency, working/weekend days and period length take effect (`school` in the session and public site); pictures and documents moved to `spatie/laravel-medialibrary` with data migrations. | `app/**`, `config/**`, `database/migrations/**`, `tests/**`, `docs/**` |
| 2026-12-10 | **B8:** security hardening (`TRUSTED_PROXIES`, limits, security headers, password-change guard), SMTP settings applied to outgoing mail, exam schedule e-mail, dashboard cards, `teacher/students`, deployment guide, README, final report. 31 more tests (406 total). | `app/**`, `config/**`, `routes/**`, `database/seeders/**`, `lang/**`, `tests/**`, `docs/**` |
| 2026-12-10 | **B7 built:** online exams and live classes, 14 reports and 17 PDFs (`mpdf/mpdf`, `maatwebsite/excel`), website management and public API; permissions `online_exams.*`, `reports.*`, `website.*`; demo seeders; certificate wording fixed; 39 more tests (375 total); `docs/api-spec.md` §3F. | `app/**`, `database/**`, `routes/**`, `resources/{fonts,views/pdf}/**`, `config/**`, `lang/**`, `composer.*`, `tests/**`, `docs/**` |
| 2026-12-09 | **B1 built:** Sanctum + Spatie installed; migrations (user fields, role/permission metadata, settings, activity logs); services, controllers, requests, resources, middleware; seeders; en/bn lang files; 79 tests; `docs/api-spec.md` §3. | `app/**`, `routes/api.php`, `config/**`, `database/**`, `lang/**`, `tests/**`, `docs/api-spec.md` |
| 2026-12-09 | **B2 built:** academic setup, teachers (+documents, leave), class routine (+substitutions/cancellations), teacher panel API; new permissions in `config/permissions.php`; seeders (demo teachers, classes, routine); 76 more tests (155 total); `docs/api-spec.md` §3A. Smoke testing against the live API found and fixed a bug: auto-generated teacher employee IDs collided with seeded/hand-entered ones (`TeacherService::nextEmployeeId()` now skips used numbers; regression test added). | `app/**`, `database/**`, `routes/api.php`, `config/permissions.php`, `lang/**`, `tests/**`, `docs/api-spec.md` |
| 2026-12-09 | **B3 built:** students, admission applications, promotion, guardians + parent panel API, student/teacher attendance, notices with scheduling, e-mail infrastructure (logs, retry, failed jobs, compose); new permissions (students, guardians, attendance, communication); 62 more tests (217 total); `docs/api-spec.md` §3B. Tests found one bug (teacher attendance re-save hit the unique key on SQLite), fixed with `TeacherAttendanceService::upsert`. | `app/**`, `database/**`, `routes/api.php`, `config/**`, `lang/**`, `resources/views/mail/**`, `tests/**`, `docs/api-spec.md` |
| 2026-12-10 | **B4 built:** lessons, homework, student panel API, student leave, complaints, messages, meetings, class notices; permissions `lessons.*`, `students.leaves.*`, `communication.{complaints,meetings}.*`; demo seeders (student login `student1@school.test`); app time zone fixed to `Asia/Dhaka`; catalog delete guards cover the new tables; 31 more tests (248 total); `docs/api-spec.md` §3C. | `app/**`, `database/**`, `routes/**`, `config/**`, `lang/**`, `tests/**`, `docs/**` |
| 2026-12-10 | **B6 built:** fees, payments, refunds, dues, expenses, teacher salary, school events; dashboard fee figures; API guests get 401 without an Accept header; fixed a flaky academic-session test. | `app/**`, `database/**`, `routes/**`, `bootstrap/app.php`, `config/permissions.php`, `lang/**`, `resources/views/mail/**`, `tests/**`, `docs/**` |
| 2026-12-10 | **B5 built:** exams, marks, results and GPA, certificates, ID cards; permissions `exams.*`, `results.*`, `certificates.*`; `ExamSeeder` (reference data) and `ExamDemoSeeder`; 59 more tests (307 total); `docs/api-spec.md` §3D. | `app/**`, `database/**`, `routes/**`, `config/permissions.php`, `lang/**`, `resources/views/mail/**`, `tests/**`, `docs/**` |
| 2026-12-09 | Plan revision 2 / multi-language restore / design docs (docs only). | `docs/*.md`, `CLAUDE.md` |

## 9. Testing Status

| Check | Date | Result |
|---|---|---|
| 2026-12-20 | `DashboardDemoSeederTest` and Pint pass. Run twice on the local database (second run added nothing, no jobs queued); admin dashboard graphs checked in headless Chrome. A full `db:seed` on the SQLite test database stops earlier, in `ComprehensiveAcademicDemoSeeder` (duplicate attendance), so the whole chain is not verified. |
| Certificate PDF redesign: `pint --dirty`, `DocumentPdfTest` + `CertificateTest` (11 tests); rendered en/bn and a 1,000-character wording, one page each. Full suite and PHPStan not run. | 2026-12-20 | ✅ |
| B8: `pint --dirty`, `php artisan test --compact`, `phpstan analyse`, `migrate:fresh --seed` | 2026-12-10 | ✅ 406 tests · 0 PHPStan errors |
| B8 live smoke (MySQL + built Next app) | 2026-12-10 | ✅ public pages and forms, every panel menu page for seven roles, forced password change, rate limits, SMTP delivery to a local test server. **No real browser** |
| B7: `pint --dirty`, `php artisan test --compact`, `phpstan analyse`, `migrate:fresh --seed` | 2026-12-10 | ✅ 375 tests · 0 PHPStan errors |
| B7 live smoke (MySQL + built Next app) | 2026-12-10 | ✅ every new page per role in `en`/`bn`, 14 reports and the PDFs downloaded; question → exam → publish → student attempt → grading, live class, section, news, gallery, circular and SEO settings through the UI forms. Countdown/autosave in a real browser **not tested** |
| `php artisan test --compact` | 2026-12-09 | ✅ 217 passed (B1 79 + B2 76 + B3 62) |
| B4: `pint --dirty`, `php artisan test --compact`, `phpstan analyse`, `migrate:fresh --seed` | 2026-12-10 | ✅ 248 tests · 0 PHPStan errors |
| B5: `pint --dirty`, `php artisan test --compact`, `phpstan analyse`, `migrate:fresh --seed` | 2026-12-10 | ✅ 307 tests · 0 PHPStan errors |
| B6: `pint --dirty`, `php artisan test --compact`, `phpstan analyse`, `migrate:fresh --seed` | 2026-12-10 | ✅ 336 tests · 0 PHPStan errors |
| B6 live smoke (MySQL + built Next app) | 2026-12-10 | ✅ every new page per role in `en`/`bn`; fee setup → generate → collect → verify → approve → refund, salary generate → approve → pay, expense, event create/publish/announce through the UI forms |
| B5 live smoke (MySQL + built Next app) | 2026-12-10 | ✅ every new page per role in `en`/`bn`; marks submit/verify/approve, exam setup, seat plan, results reopen→publish, certificate issue/revoke, grade scale through the UI forms |
| B4 live smoke (MySQL + built Next app) | 2026-12-10 | ✅ every new page per role in `en`/`bn`; uploads, submit, grading, message reply, leave approval through the UI forms |
| B3 re-run: `pint --dirty`, `php artisan test --compact`, `phpstan analyse` | 2026-12-10 | ✅ pass · 217 tests · 0 PHPStan errors |
| B3 live API smoke (MySQL) + built Next app, per role | 2026-12-10 | ✅ reads and 403/404 rules; student and teacher attendance saved twice; notice attachment upload/download. `.env` mail is a Mailtrap sandbox; delivery was not checked there |
| `vendor/bin/pint --test` | 2026-12-09 | ✅ pass |
| `vendor/bin/phpstan analyse` (level 7, from `D:\` path) | 2026-12-09 | ✅ 0 errors |
| `php artisan migrate:fresh --seed` (own MySQL DB only) | 2026-12-09 | ✅ pass |
| Live API smoke via curl and via the Next.js app | 2026-12-09 | ✅ login, `me`, admin create/delete, role-restricted access, forced password change |
| Real SMTP delivery | — | ❌ not tested (UNVERIFIED) |

## 10. Next Steps

1. Owner reads `docs/final-report.md` and does the browser and print checks listed there.
2. Go-live preparation (`docs/deployment.md`); push to the remote when the owner asks.
