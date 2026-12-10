# Implementation Plan (module by module)

> **Revision 2 (2026-12-09):** Laravel = API only. Next.js = public site **and** all four panels. Every module below delivers **backend API + Next.js screens**, in both repos, in the same batch.

Workflow agreed with the product owner:
1. Docs first (this set) → **owner says "start"**. Until then: no code, no installs, no migrations, no commits.
2. Build **3–4 modules per batch** → run the **batch gate** → fix → **commit locally** on `himel` in each repo that changed (no push).
3. **Stop and report; ask permission before the next batch.** Never auto-continue. The owner says "start" again to release the next batch.
4. After the last batch, report clearly that everything is complete.

References: `00-mvp-analysis.md` (assumptions), `prd.md` (acceptance criteria), `trd.md` (architecture), `api-spec.md` (contract), `schema.md` (tables), `app-flow.md`, `ui-spec.md`, `deployment.md`.

## Dependencies the owner approves by saying "start"

| Repo | Package | Batch | Why |
|---|---|---|---|
| backend | `laravel/sanctum` (via `php artisan install:api`) | B1 | spec §22 token auth |
| backend | `spatie/laravel-permission` | B1 | dynamic roles/permissions (spec §20) |
| backend | `mpdf/mpdf` (replaced dompdf, owner's choice), `maatwebsite/excel` | B7 | PDF/Excel export (spec §19) |
| frontend | `vitest` (dev only) | B1 | unit tests for `lib/` logic (assumption A21) — optional; say "no tests lib" to skip |

Nothing else is added without asking. (No UI kit, form, state or data-fetching library in the frontend.)

## Batch gate (must be green before every commit)

Backend (`school-management-system-backend`):
```bash
vendor/bin/pint --dirty --format agent
php artisan test --compact                 # full suite
vendor/bin/phpstan analyse                 # level 7
php artisan migrate:fresh --seed           # only on OUR MySQL DB, after confirming it is safe to reset
```
Frontend (`school-management-system-frontend`):
```bash
pnpm lint && pnpm exec tsc --noEmit && pnpm build
pnpm test                                  # once Vitest is added (B1)
```
Integration smoke: run the API (`php artisan serve`, queue worker) and Next.js (`pnpm dev`), log in as each seeded role the batch touches and exercise the batch's screens; verify 403 for a role without permission. Anything not exercised is reported as **unverified**.
Then: update `PROGRESS.md` (both repos) → `git add` specific files → commit in each changed repo (message ends with the attribution line) → **report → ask permission**.

## Per-module checklist (every module)

Backend: migration(s) · model(s) + factory + seeder · enum(s) · FormRequest(s) · Service(s) · API Resource(s) · permission catalog entries · policy (if row-level) · controller(s) · routes + guards · Pest feature + unit tests mapped to PRD acceptance criteria · `api-spec.md` section.
Frontend: typed API module · pages (list/create/edit/show per `ui-spec.md`) · Server Actions · `can()` gating · loading/empty/error states · responsive + accessible · `en` + `bn` dictionary keys · `PROGRESS.md`.

---

## B0 — Documentation (done; awaiting review)
Deliverables: this docs set (`00-mvp-analysis`, `prd`, `trd`, `api-spec`, `app-flow`, `schema`, `ui-spec`, `deployment`, `plan`). Update both repos' `PROGRESS.md`/`CLAUDE.md`/skills. **No code.** Exit: owner reviews and says "start" (and answers PRD §6 questions when convenient).

## B1 — Foundation, Admin management, Roles & permissions (spec §1, §20)
Prereq: confirm MySQL DB reachable; confirm it is safe to run migrations on `school-management-system-backend`.

**Backend foundation**
- `php artisan install:api` (Sanctum; routes/api.php, `personal_access_tokens`); `composer require spatie/laravel-permission` (publish migration/config); register `api/v1` routing in `bootstrap/app.php`; JSON exception rendering for `api/*`; `config/cors.php` + `FRONTEND_URL`; throttles.
- Extend `users` (phone, status, locale, avatar, must_change_password, last_login_at, soft deletes); `settings`, `activity_logs`, `number_sequences`, `documents`, `email_logs` (stub).
- Support classes: `ActivityLogger`, `SettingsRepository`, `NumberGenerator`, `FileStorage`, `DomainException`, base API Resource/pagination helpers.
- Middleware: `SetLocale` (from `Accept-Language`), `EnsureUserIsActive`, `panel:<name>` role-panel guard.
- Auth API: login/logout/me/profile/password/forgot/reset (queued mail → frontend URL).
**Frontend foundation (Next.js)**
- `lib/api` client + `ApiError`, env `API_BASE_URL` (server-only) documented in `CLAUDE.md`; `lib/auth` (cookie, session DAL via `/auth/me`, `can()`); `proxy.ts` (locale + optimistic panel redirects); `app/[lang]` structure, dictionaries `en`/`bn` + parity check; global theme tokens.
- UI kit `components/ui` (Button, Input, Select, Textarea, Checkbox, FormField, Modal, ConfirmDialog, Table, Pagination, FilterBar, Badge, Card, Alert/Flash, Tabs, EmptyState, Skeleton, Dropdown, PermissionMatrix, StatCard, LanguageSwitcher) — see `ui-spec.md`.
- Layouts: `GuestLayout`, `PanelShell` (sidebar + top bar, permission-filtered menu), `AdminLayout`; 403/404/error pages; login, forgot/reset password, change password.
**Modules**
- **Admin management (§1):** list/create/edit/show/profile/status/soft-delete, role assignment; protect last Super Admin; dashboard shell with permission-gated cards (filled as data modules arrive); **system settings** (institution, academic, general, language, email with encrypted password, timezone); **activity logs** screen.
- **Roles & permissions (§20):** catalog (`config/permissions.php`), `PermissionSeeder`, `RoleSeeder` (8 roles + defaults), role CRUD, permission matrix screen, enforcement, route-guard test.
Tests: auth flows, throttling, inactive user, token revocation, RBAC enforcement per role, last-super-admin protection, settings audit, locale handling, parity + route-guard meta tests; frontend `lib` unit tests (api client error mapping, `can()`, dictionary parity).
Report also includes: how to run both apps, seeded Super Admin credentials (from env), what was and was not verified in the browser.

## B2 — Academic, Teacher, Routine (spec §2, §3, §4)
- **Academic (§2):** sessions (single current), shifts, departments, groups, classes (+ class_groups), sections, classrooms, subjects, class_subjects (compulsory/optional), class-teacher & teacher-subject assignments, periods, holidays, academic calendar, syllabus (+NCTB reference), demo seeders; list/form screens, assignment matrix.
- **Teacher (§3):** teachers + qualifications + experiences + documents, creation transaction (user + role + employee ID + account email), teacher screens (tabs), **Teacher panel shell** (`TeacherLayout`, dashboard, profile, password change, assigned classes/subjects/sections), leave applications (teacher side + admin review).
- **Routine (§4):** `class_routines` builder (weekly grid), `RoutineConflictDetector` (teacher/room/section + cross-shift overlap), teacher-wise/class-wise views, substitutions, cancellations; teacher "my routine".
Tests: single-current-session rule, assignment uniqueness, in-use deletion blocks, conflict detection matrix, teacher scoping.

## B3 — Students, Guardians, Attendance, Notices & email (spec §5, §11, §8, §14)
- **Students (§5):** `NumberGenerator` formats; admission applications (admin entry now; public submit endpoint arrives B7), review/approve/reject, `StudentAdmissionService` (transaction creating student, enrollment, users, guardians, subjects, emails), student CRUD/profile/documents, enrollment per session, optional subjects, promotion wizard (bulk, chunked), transfer + TC data, status changes, ID/roll rules.
- **Guardians (§11):** guardians, `guardian_student` links, primary/email flags; **Parent panel shell** (`ParentLayout`, dashboard, child switcher, child profile). Messaging, meetings, complaints, leave are completed in B4.
- **Attendance (§8):** student attendance grid (daily/class/section/subject), correction with history, teacher attendance (manual + check-in/out, late/early), holiday blocking, monthly reports/percentages (exports in B7), guardian absent email (queued).
- **Notices & email (§14):** notices (audience, schedule, attachments, public flag), scheduled publisher command, Mailables (account creation, admission confirmation, absent, parent, teacher, notice), email logs screen + retry, failed-job view.
Tests: admission transaction atomicity (fail midway ⇒ nothing saved), concurrent ID generation, roll uniqueness, promotion history, attendance upsert/correction, absent email once/day, notice scheduling, email retry, parent scoping.

## B4 — Lessons, Homework, Student/Parent/Teacher panels (spec §7, §6, §3 activities, §11 panel)
- **Lessons (§7):** chapters, topics, lessons, materials (upload/YouTube/Drive), section access, scheduling, download + completion tracking.
- **Homework/assignments:** teacher create, student submit, grading/feedback, late flag.
- **Student panel (§6):** `StudentLayout`, dashboard, profile, my class/subjects/teachers, routine, attendance, lessons, homework, notices, events (list), leave, complaint/feedback; results/fees/certificates tabs appear when B5/B6 land.
- **Parent panel completion:** child pages (attendance, routine, homework, materials), parent↔teacher messaging, meetings, leave, complaints, notices.
- **Teacher panel completion:** assigned students, class notices, performance view, messaging.
Tests: ownership scoping (student sees only own, parent only linked children, teacher only assigned), material access by class/section, submission rules.

## B5 — Exams, Results & grading, Certificates (spec §9, §10, §17)
- **Exams (§9):** types, exams, classes, subjects with component maximums, routine, seat plan, invigilators, marks entry grid, verify/approve with locks.
- **Results (§10):** configurable grade scale/ranges, `ResultProcessor` (totals, GPA, optional-subject rule, pass/fail, failed subjects, class/section/group positions with ties), approval, publish, marksheet/report card/progress screens (print-friendly HTML; PDF in B7), result-published emails.
- **Certificates (§17):** templates, certificates with sequential numbers (testimonial, TC, character), ID card data/print views, student document management.
Tests: calculator fixtures (boundaries of every grade band, optional subject, absent, ties), marks max validation, lock/unlock audit, publish visibility, certificate numbering.

## B6 — Fees & payments, Salary, Events (spec §12, §13, §18)
- **Fees (§12):** types, structures (class/group/student), discounts/scholarships/waivers, fine rules, monthly invoice generation (chunked, idempotent), manual payments with allocation, partial/advance/due, verification/approval, receipts, refunds, student fee history, due-reminder command, **expenses** (A2). Transactional + audited.
- **Salary (§13):** structures, adjustments, monthly sheets, approval, payment entry (creates expense), history, payslip view (admin only).
- **Events (§18):** CRUD, categories, public flag, upcoming list, event notice.
Tests: `FeeCalculator`, invoice totals/paid/due invariants, concurrent receipt numbers, over-payment/advance handling, refund approval, salary sheet immutability, transaction rollback tests.

## B7 — Online exam & e-learning, Reports & export, Public API (spec §16, §19, §15 backend)
- **Online exam (§16):** question bank/categories, online exams, attempts with server-enforced timer, randomization, auto/manual marking, history, live classes (URL-based, encrypted password); student exam-runner screen.
- **Reports (§19):** student, attendance, exam, financial (incl. expenses), teacher reports; PDF (mPDF), Excel (maatwebsite/excel), print views; PDFs for marksheet/report card/ID card/receipt/payslip/certificate; download via Route Handler proxy. (Approved dependencies: mpdf/mpdf, maatwebsite/excel.)
- **Public API + website admin (§15):** `public/*` endpoints with throttling and only-public-data guarantee; admin screens for website sections, news, gallery, circulars, contact messages; admission submit/track endpoints reusing the admission pre-step.
Tests: attempt window/timer/immutability, answer-leak checks, export parity, public API contract tests (shape, 422, throttling, only public data).

## B8 — Public website pages + final hardening (spec §15 front, whole system)
- **Public site (Next.js):** pages (home, about, principal, teachers, academics, admission info/circulars, application form, track, notices, news, events, gallery, contact), bn/en, metadata/sitemap/robots, `use cache` + `cacheLife` + tag revalidation (the admin screens are in the same Next.js app, so their Server Actions call `updateTag`; no webhook), accessible responsive UI.
- **Hardening:** full suites in both repos; route-guard/dictionary/translation meta tests; security review (authz per route, uploads, rate limits, mass assignment, token handling); performance pass (N+1, indexes, query counts, bundle sizes); (optional, if approved) Playwright smoke tests; finalize `deployment.md`, `CLAUDE.md`, `PROGRESS.md`; seed demo data; (optionally) `.gitlab-ci.yml`.
Exit: **final completion report** to the owner.

---

## Dependency / risk notes
- B1 is the largest batch: the UI kit, API client and conventions set here are reused everywhere; invest in quality.
- Each batch's migrations are additive; schema changes to earlier tables require new migrations, never edits.
- If a batch uncovers a spec conflict, the relevant doc is updated in the same commit and the owner is told in the batch report.
- Anything that cannot be verified (e.g., SMTP delivery without credentials, browser behaviour not exercised) is reported as unverified, not assumed.
