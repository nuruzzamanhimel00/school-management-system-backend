# 00 — MVP Analysis

Source: `docs/School & College Management System – Final MVP Module List.txt` (the "spec"). This document analyses the spec and records the decisions, assumptions and gaps that the PRD, TRD, API Spec, App Flow, Schema, UI Spec, Deployment and Plan documents rely on.

Document set: `00-mvp-analysis.md` (this) · `prd.md` · `trd.md` · `api-spec.md` · `app-flow.md` · `schema.md` · `ui-spec.md` · `deployment.md` · `plan.md`.

> **Revision 2 (2026-12-09):** the owner changed the architecture. **Laravel is now an API-only backend. Everything the user sees — the public website *and* the Admin / Teacher / Student / Parent panels — is built with Next.js.** The earlier "panels in Inertia + React" decision is withdrawn. Documents were updated to match.

## 1. What is being built

A single-institution School (Class 1–10) and College (Class 11–12) management system for Bangladesh.

- **Single institution, single database, no multi-tenancy.** No tenant ids anywhere.
- **Backend (`school-management-system-backend`)** — Laravel 13, **JSON REST API only** (`/api/v1`), MySQL, Laravel Sanctum for authentication, Spatie Laravel Permission for roles/permissions, queues for email. No server-rendered UI.
- **Frontend (`school-management-system-frontend`)** — Next.js 16 (App Router): the **public website + online admission** *and* the **four role-based panels** (Admin-side roles, Teacher, Student, Parent/Guardian) in one app, talking only to the backend API.
- **Bangla + English** UI. **Email** notifications through the Laravel queue. **Manual** fee/salary payment entry only.

## 2. Confirmed decisions (from the product owner)

| # | Decision | Effect |
|---|---|---|
| D1 | **Laravel = API only. Next.js = public site + all panels** (revision 2) | Backend never renders pages for users. Every screen in this document set is a Next.js screen |
| D2 | Public site and panels live in the **same Next.js app**, separated by route groups (`/[lang]/(public)`, `/[lang]/admin`, `/teacher`, `/student`, `/parent`) | One design system, one API client, one deployment |
| D3 | **Auth = Laravel Sanctum (Bearer personal access tokens) + Spatie Laravel Permission** (revision 2; replaces "session auth"; matches spec §22) | Next.js stores the token in an httpOnly cookie and calls the API from the server (BFF style). The backend remains the only authority for permissions |
| D4 | MySQL (local: Laragon MySQL 8.0.30, DB `school-management-system-backend`) | Migrations must also run on SQLite (tests use in-memory SQLite) |
| D5 | Service-based backend, developer-friendly | Route → Controller → FormRequest → Service → Eloquent → API Resource (see `trd.md`) |
| D6 | Docs in English, in backend `docs/` | — |
| D7 | Work in batches of 3–4 modules; error-check + local commit after each; ask permission before the next | See `plan.md` |
| D8 | Commit locally on `himel` in each repo, never push unless asked | — |
## 3. Module inventory and dependencies

Spec has 22 numbered sections; sections 21 (excluded features), 22 (stack) and 23 (architecture guidelines) are constraints, not modules. 20 buildable sections. Each module now means **API (backend) + screens (Next.js)**.

| Spec § | Module | Complexity | Depends on | Batch |
|---|---|---|---|---|
| 1 | Super Admin & Admin management, dashboard, system settings, activity logs | M | Auth, RBAC | B1 |
| 20 | User roles & permissions | M | Auth | B1 |
| 2 | Academic management | L | Settings, RBAC | B2 |
| 3 | Teacher management | M | Academic (dept), Users | B2 |
| 4 | Teacher class & routine | L | Academic, Teacher | B2 |
| 5 | Student management (admission, profile, enrollment, promotion, transfer) | XL | Academic, Users, Guardians | B3 |
| 11 | Guardian management (+ parent panel data, messaging, meetings, complaints) | M | Students | B3/B4 |
| 8 | Attendance (student, teacher, guardian emails) | L | Students, Teacher, Routine, Notices/Email | B3 |
| 14 | Notices & email notifications + queue | L | Users, queue | B3 |
| 7 | Lessons & study material | M | Academic, Teacher, Students | B4 |
| 3/6 | Teacher activities (homework, assignments), Student panel, Parent panel, Teacher panel pages | L | Lessons, Students, Guardians | B4 |
| 9 | Examination management | L | Academic, Students | B5 |
| 10 | Result & grading | XL | Exams | B5 |
| 17 | Certificates, ID cards, documents | M | Students, Teachers, PDF | B5 (HTML print view; PDF lands in B7) |
| 12 | Fees & manual payments | XL | Students, Academic | B6 |
| 13 | Teacher salary (admin side) | M | Teachers | B6 |
| 18 | Basic event management | S | Notices | B6 |
| 16 | Online exam & e-learning (+ URL-based live class) | L | Academic, Students, Lessons | B7 |
| 19 | Basic reports & analytics, PDF/Excel export | L | everything | B7 |
| 15 | Website & online admission | L | Admission (B3), Notices, Events | B7 (public API + website admin) + B8 (public pages) |

Complexity: S ≈ 1–2 days, M ≈ 3–5, L ≈ 1–2 weeks, XL ≈ 2+ weeks of focused work.

Critical path: **Auth/RBAC → Academic structure → Teachers + Students (with Guardians) → everything else.** Almost every later module needs the academic session, class, section and subject master data, so §2 is built first after the foundation.

## 4. Spec gaps, ambiguities and the assumptions taken

Each is an explicit assumption; any can be reversed by the product owner before the module is built.

| # | Gap / ambiguity | Assumption |
|---|---|---|
| A1 | §22 lists Laravel Sanctum | Used (revision 2). Sanctum **personal access tokens** (Bearer), not the cookie-based SPA mode, because the Next.js app and the API are separate origins/deployments |
| A2 | §19 requires "Monthly Expense Report" but no expense entry module exists | Add a **minimal expense entry** (title, category, amount, date, method, note) inside the Fees/accounting area; teacher salary payments also count as expenses |
| A3 | Student, Teacher, Parent accounts | A `users` row is created on approval/registration; credentials emailed (account-creation email, §14) with a forced password change at first login |
| A4 | "Multiple Role Assignment (if required)" | Supported by the data model (Spatie); UI defaults to one role per user, multi-select available in the Admin form |
| A5 | Default permissions for Principal, Vice Principal, Accountant | Seeded sensible defaults (see `trd.md` §5); fully editable through the role/permission screens. Super Admin always has everything |
| A6 | Default grading scale | Seed the standard Bangladesh GPA scale (A+ 5.00 for 80–100; A 4.00; A- 3.50; B 3.00; C 2.00; D 1.00; F 0.00) and standard rules (optional-subject GPA above 2.00 counts); everything is configurable (§10). **To be confirmed by the institution** |
| A7 | Online assignment (§16) vs homework (§3) | One `homeworks` table with `type = homework \| assignment`; shared submission/evaluation flow |
| A8 | Recorded video classes (§16) vs lesson video (§7) | Same entity: lesson materials of type `video` / `youtube` / `drive` |
| A9 | Learning progress (§16) | Derived from lesson completions + online exam attempts; no extra table |
| A10 | Student fee arrears when a student is promoted | Unpaid invoices stay attached to the original session; they remain visible in the student's due list |
| A11 | Section capacity and roll numbers | Roll numbers are unique per (session, section); capacity is a soft limit with a warning |
| A12 | Names in Bangla | Core people/institution records carry an optional `*_bn` name column; UI strings use dictionaries in the Next.js app |
| A13 | Timezone | Default `Asia/Dhaka`, editable in settings. API sends ISO-8601 with offset; Next.js formats per locale |
| A14 | SEO management | Per-page meta title/description fields on website sections and news plus global SEO settings; sitemap + metadata generated by Next.js |
| A15 | Student ID / admission number format | Configurable prefix + year + zero-padded sequence (e.g. `ADM-2026-00001`), generated under a DB lock to avoid duplicates |
| A16 | "Backup & Restore" is excluded from the product | Operational DB backups are still documented in `deployment.md` as an ops duty, not an app feature |
| A17 | "Student Absent Email" sent to guardians | Triggered when attendance is saved with status `absent`; only guardians flagged `can_receive_email` with a valid email |
| A18 | Notices on the public website | A notice has an `is_public` flag; only public + published ones are returned by the public API |
| A19 | Where the API token lives | Next.js login Server Action receives the token and stores it in an **httpOnly, Secure, SameSite=Lax cookie**; the browser JavaScript never sees it. All API calls are made server-side (Server Components, Server Actions, Route Handlers). Token expiry 12 h idle-refresh is *not* built; tokens expire after a configurable lifetime (default 8 h) and the user logs in again |
| A20 | Existing Inertia/React starter UI inside the backend repo | **Left untouched** (not used, not deleted). Removing it is an optional clean-up the owner can request later; until then it is dead code and the backend gate does not run the JS toolchain unless backend JS files change |
| A21 | Panel testing in Next.js (no test runner installed) | Gate = `pnpm lint` + `tsc` + `pnpm build` + manual smoke in the browser. **Proposed (needs owner OK when saying "start"):** add Vitest for pure logic (API client, permission helpers, formatters). End-to-end browser tests (Playwright) are optional in B8 |

## 5. Risks

| Risk | Mitigation |
|---|---|
| Very large scope (API + UI for 20 modules) | Strict batching, per-module definition of done, `PROGRESS.md` updated after each batch |
| API/UI contract drift between two repos | Single contract document (`api-spec.md`), typed API client in Next.js, API Resources + Pest contract tests on the backend, both repos committed in the same batch |
| Results/GPA correctness (§10) | Pure calculation service with exhaustive unit tests against fixed examples; configurable scale tested |
| Financial correctness (§12, §13) | All writes in DB transactions, immutable payment rows, allocation tests, audit logs |
| Authorization gaps across four panels | Central permission catalog, `permission:` middleware on every API route, a test that fails when any `/api/v1` route lacks `auth:sanctum` + permission/role middleware; Next.js hides UI by permission but never trusts it |
| Token theft | httpOnly cookie, server-side API calls only, short lifetime, revoke on logout/password change, throttling |
| Time-table conflicts (§4) | Conflict detection in the Service plus DB unique indexes where expressible |
| i18n drift | Dictionary key parity check (every key exists in `en` and `bn`) in Next.js; validation messages translated in backend `lang/` |
| SQLite-vs-MySQL differences | Portable migrations; smoke `migrate:fresh --seed` on MySQL each batch |
| UI cannot be fully verified without a browser | Manual smoke steps are listed per batch; anything not exercised is reported as unverified |
| Shared MySQL server holds other projects' databases | Only the project's own database is ever touched |

## 6. Out of scope (spec §21 — never built in the MVP)

Backup & restore, advanced monitoring, payment gateway / online fee payment / automated verification, teacher salary panel (teacher-facing salary info/history/payslip), HR & staff management, QR/RFID/biometric attendance, SMS, in-app and push notifications, library, transport, hostel, inventory & assets, education-board integration, advanced events/reports/certificates, Zoom/Google Meet API integration, mobile application.
