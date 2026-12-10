# TRD — Technical Requirements Document

Companion to `prd.md` and `api-spec.md`. Describes *how* the system is built so that every module looks the same and any developer can navigate it. **Two repos, one contract:** the Laravel API (backend) and the Next.js app (frontend: public site + panels).

## 1. Stack (verified against the repos, 2026-12-09)

| Layer | Technology |
|---|---|
| Backend | PHP 8.3, **Laravel 13**, Pest 4, Larastan (PHPStan level 7), Pint (`laravel` preset), Laravel Boost (dev). **API only** |
| Database | **MySQL 8** (local: Laragon 8.0.30). Tests: in-memory SQLite |
| Auth | **Laravel Sanctum** personal access tokens (Bearer) — added in B1 via `php artisan install:api` |
| RBAC | `spatie/laravel-permission` (added in B1) |
| Queue / cache | `database` drivers (initial, per spec). `sessions` table unused by the API (stateless) |
| Mail | SMTP (log driver locally) |
| Files | local disk (`storage/app/private` for protected files) |
| PDF / Excel | `mpdf/mpdf` (Bengali shaping; bundled Hind Siliguri font), `maatwebsite/excel` (added in B7) |
| Frontend | **Next.js 16.5** App Router (`cacheComponents`, `partialPrefetching`), React 19, TypeScript 5.9 strict, Tailwind CSS 4, pnpm 10, Node 22 — **public site + all four panels** |

The backend repo still contains the unused Inertia/React starter (assumption A20). It is not part of the product and is not extended.

No dependency beyond the table is added without the owner's approval. **Frontend:** no UI kit, form library, state library or data-fetching library. Panels use plain `fetch` in server code, Server Actions + `useActionState` for forms, and in-repo components. Proposed single addition (A21): Vitest for pure-logic tests.

## 2. Architecture

```
Browser ──► Next.js (Server Components / Server Actions / Route Handlers)      [frontend repo]
                │   token read from httpOnly cookie, sent as  Authorization: Bearer
                ▼
        lib/api client (single module: base URL, headers, locale, error normalisation)
                │
                ▼  HTTPS JSON  /api/v1/...
Laravel  routes/api.php ─► Middleware (throttle, auth:sanctum, active, locale, permission)   [backend repo]
                │
                ▼
          Controller (thin) ──► FormRequest (validate + authorize)
                │                       │
                ▼                       ▼
            Service (business rules, DB::transaction, events, audit)
                │
                ▼
        Eloquent Models / scopes ──► MySQL
                │
                ▼
        API Resource / Resource Collection  ──►  JSON  { data, meta?, links? }
```

### 2.1 Backend rules

- **Controllers** never contain business logic or queries beyond calling a Service/Query scope. Max ~10 lines per action; return a Resource or `response()->noContent()`.
- **FormRequests** own validation and `authorize()`; no inline `$request->validate()`.
- **Services** (`app/Services/<Domain>/<Name>Service.php`) own rules and transactions. They take validated arrays/DTOs and models, return models/collections, throw domain exceptions (`App\Exceptions\DomainException` subclasses) that the exception handler maps to JSON `409`/`422`.
- **Models** hold relationships, casts, scopes, accessors; no business workflows.
- **Enums** (`app/Enums`) back every status/type column (string-backed, with `label()`; labels are also in the frontend dictionaries).
- **Policies** only where row-level rules exist (e.g. teacher owns the lesson). Module-level access is by permission name.
- **API Resources** (`app/Http/Resources`) shape *every* response; never return a model or raw array directly.
- **Events/Listeners** only for side effects that should not live in the Service (audit, email queueing), named by fact (`StudentAbsenceRecorded`).

### 2.2 Frontend rules (Next.js)

- **Server-first.** Pages are Server Components that call the API through the `lib/api` module. `"use client"` only for interactive widgets (grids, dialogs, menus).
- **Mutations** are Server Actions (`"use server"`) that call the API, map `422` errors to field errors, then `revalidateTag`/`redirect`. Forms use `useActionState`; no form library.
- **One API module** `lib/api/` — `apiFetch(path, {method, body, query, auth})` attaches the token and `Accept-Language`, parses the envelope, normalises errors into a typed `ApiError`; per-domain files (`lib/api/students.ts`) export typed functions and types that mirror `api-spec.md`. No `fetch` calls elsewhere.
- **Session** (Data Access Layer, see `node_modules/next/dist/docs/app/guides/authentication*.md`): `lib/auth/session.ts` reads the cookie, calls `GET /auth/me` (cached per request with React `cache`), returns `{user, roles, permissions}` or redirects. `proxy.ts` only does optimistic redirects (no cookie → login, wrong panel prefix); **real authorization is the API's** (403).
- **Cache Components:** public content uses `"use cache"` + `cacheLife` + tags. Panel data is request-time (cookie) and sits inside `<Suspense>` with skeleton fallbacks; panel data is never cached across users.
- **Permissions in the UI:** `can(permission)` helper + `<Can permission="…">` for menus/buttons, driven by `/auth/me`. Convenience only.
- **i18n:** `app/[lang]/…` segment (`en` | `bn`), dictionaries in `dictionaries/{en,bn}.json` (per Next i18n guide), `getDictionary(lang)` on the server and a typed `t()` helper; `proxy.ts` negotiates locale.
- **Files:** uploads are `FormData` forwarded by Server Actions; downloads go through a Route Handler that streams the API response with the token (the browser never gets the token or a raw private URL).

### Folder layout (additions are marked +)

Backend (`school-management-system-backend`):

```
app/
  Enums/                        +  one enum per status/type
  Exceptions/                   +  DomainException + subclasses
  Http/
    Controllers/Api/V1/{Auth,Admin,Teacher,Student,Parent,Public}/<Domain>/   +
    Middleware/                 EnsureUserIsActive, SetLocale   +
    Requests/<Domain>/          +
    Resources/<Domain>/         +
  Models/                       existing + domain models
  Policies/                     +
  Services/<Domain>/            +  Academic, Teachers, Students, Attendance, Exams, Results, Fees, Salary, Notices, Mail, Reports, …
  Support/                      +  NumberGenerator, ActivityLogger, SettingsRepository, FileStorage
config/permissions.php          +  single permission catalog
database/{migrations,factories,seeders}
lang/{en,bn}/                   +  validation + API messages only
routes/api.php                  +  (+ routes/api/*.php per panel, required from api.php)
tests/{Feature,Unit}/<Domain>/
docs/
```

Frontend (`school-management-system-frontend`, `@/*` = repo root):

```
app/
  [lang]/
    (public)/…                  home, about, teachers, notices, news, events, gallery, admission, contact
    (auth)/login, forgot-password, reset-password, change-password
    admin/…  teacher/…  student/…  parent/…         panel route groups, each with layout.tsx + loading.tsx + error.tsx
  api/                          Route Handlers (file download proxy, revalidate webhook, health)
components/ui/                  design-system primitives
components/<domain>/            feature components
lib/api/                        API client + typed domain modules
lib/auth/                       session, cookie, permission helpers
lib/i18n/                       dictionaries loader, t(), locale utils
dictionaries/{en,bn}.json
proxy.ts                        optimistic redirects + locale
```

## 3. Naming and code conventions

| Thing | Convention | Example |
|---|---|---|
| Tables | snake_case plural; pivot = singular_singular alphabetical | `student_enrollments`, `class_subjects`, `guardian_student` |
| Columns | snake_case; FKs `<singular>_id`; booleans `is_/has_`; dates `*_at` / `*_date` | `academic_session_id`, `is_current` |
| Models | Singular StudlyCase; `school_classes` ↔ `SchoolClass`, `academic_groups` ↔ `AcademicGroup` | `SchoolClass` |
| Services | `<Entity><Action>Service` or `<Entity>Service` | `StudentAdmissionService` |
| FormRequests | `<Verb><Entity>Request` | `StoreStudentRequest` |
| API Resources | `<Entity>Resource`, `<Entity>Collection` | `StudentResource` |
| Controllers | `<Entity>Controller`, resource-style actions + explicit verbs (`approve`, `publish`) | `Api\V1\Admin\Students\StudentController` |
| API routes | named `api.v1.admin.students.index`; URL `/api/v1/admin/students` (kebab-case, plural) | |
| Permissions | `module.submodule.action` lowercase dot-separated; actions `read create update delete` plus named extras (`approve`, `publish`, `verify`) | `students.profile.create` |
| Next.js | route folders kebab-case; components PascalCase; one component per file; API types in `lib/api/<domain>.ts` | `app/[lang]/admin/students/page.tsx` |
| Dictionary keys | `module.screen.element` | `students.list.title` |
| Tests | Pest `it('…')`, one file per controller/service; (frontend) Vitest `*.test.ts` next to the module | `tests/Feature/Students/StudentCrudTest.php` |

PHP style = backend `AGENTS.md` (curly braces, promoted constructors, explicit types, PHPDoc). TS style = frontend ESLint config (`eslint-config-next`), double quotes, semicolons, 2 spaces.

## 4. Authentication

- `POST /api/v1/auth/login` (email or phone + password) → verifies, checks `status = active`, creates a **Sanctum token** (name = device/UA, abilities `['*']`, expiry from `config('sanctum.expiration')`, default 480 min) and returns `{token, user, roles, permissions, panel}`.
- Next.js login Server Action stores `token` in cookie `sms_token` (httpOnly, Secure in production, SameSite=Lax, path `/`, maxAge = token lifetime) and redirects by `panel`.
- `POST /auth/logout` revokes the current token; `POST /auth/logout-all` revokes all; password change/reset revokes all other tokens.
- `GET /auth/me` returns user, roles, permissions, locale, `must_change_password`, linked children (parent).
- Throttle: login 5/min per email+IP; password reset 3/min. `EnsureUserIsActive` rejects tokens of inactive users with 403 `account_inactive` (and deletes their tokens).
- Redirect by highest-priority role: Super Admin/Admin/Principal/VP/Accountant → `admin`, Teacher → `teacher`, Student → `student`, Parent → `parent`. API prefix groups enforce the panel role (a student token cannot call `/admin/*`).
- Password reset: `POST /auth/forgot-password` → queued mail whose link points to `FRONTEND_URL/{lang}/reset-password?token=…&email=…` (customised via `ResetPassword::createUrlUsing`); `POST /auth/reset-password`.
- CSRF: not applicable to Bearer APIs. Next.js Server Actions have Next's built-in origin check.

## 5. Authorization (RBAC)

- Spatie roles/permissions, guard `sanctum`/`web` (same user provider; permissions are guard-`web` rows evaluated via `$user->can()`; configured once in B1). System roles (8) are seeded with `is_system = true` (cannot be deleted/renamed).
- **Catalog**: `config/permissions.php` is the single source of truth: `module → submodule → actions[]`, with bilingual labels. `PermissionSeeder` (idempotent) syncs it; `GET /admin/permissions/catalog` feeds the role matrix screen.
- **Enforcement**: `Route::middleware(['auth:sanctum','active','panel:admin','permission:students.profile.read'])`. `Gate::before` returns true for Super Admin.
- **Frontend mirror**: `/auth/me` permissions → `can()`; the UI hides what the user cannot do; the backend is authoritative (always re-checks, returns 403).
- **Scoping beyond permissions** (own data): teacher → own assignments; student → own record; parent → linked children. Implemented as query scopes in Services (`forTeacher`, `forGuardian`), never trusted from request input.
- **Guard test**: an automated test iterates all `api/v1` routes except the public/auth whitelist and fails if any lacks `auth:sanctum` + panel/permission middleware.

### Default role → module access (seed; editable)

| Module | Super Admin | Admin | Principal | Vice Principal | Accountant |
|---|---|---|---|---|---|
| Admins/Roles/Settings | all | settings read/update, admins read | — | — | — |
| Academic, Routine | all | all | read, approve | all | read |
| Teachers | all | all | read, approve | read, update | read |
| Students/Guardians | all | all | read, approve | read, update | read |
| Attendance | all | all | read | all | read |
| Exams/Results | all | all | approve, publish, read | read, update | — |
| Fees/Payments/Expenses | all | read | read, approve | — | all |
| Salary | all | read | approve | — | all |
| Notices/Events/Website | all | all | all | create, read | — |
| Reports | all | all | all | academic | financial |

Teacher/Student/Parent roles get panel-scoped permissions (e.g. `teacher.attendance.mark`, `student.results.read`) rather than admin-module permissions.

## 6. Database

- MySQL 8, InnoDB, `utf8mb4`. Strict mode on.
- Migrations: one per table/change, anonymous classes, named by intent, **never edited after merge**; always with `down()`. Portable (no MySQL-only syntax) so SQLite tests run them.
- Keys: `id` big unsigned; FKs with `constrained()`; `cascadeOnDelete` only for pure children, `restrictOnDelete` for master data referenced by history; `nullOnDelete` for optional audit references.
- Soft deletes on people and master tables; never on financial rows (use status `cancelled`/`reversed` + audit).
- Money: `decimal(12,2)`. Marks: `decimal(6,2)`. Percentages `decimal(5,2)`. API sends money/marks as **strings** (`"1250.00"`) to avoid float loss; compute with `bcmath`/integer-cents in calculation services.
- Number generation (admission no., student ID, employee ID, invoice no., receipt no., certificate no.): `number_sequences` + `NumberGenerator::next($key)` with `lockForUpdate()` inside the caller's transaction.
- Indexes on every FK and frequent filters; composite uniques encode business rules (see `schema.md`).

## 7. Cross-cutting services (backend)

| Concern | Design |
|---|---|
| Audit | `ActivityLogger::log(action, subject, properties)` writes `activity_logs` (user, module, action, subject morph, old/new, IP, UA). Never log secrets or passwords |
| Settings | `SettingsRepository::get('institution.name', default)` cached; `set()` busts the cache |
| Email | Mailables implement `ShouldQueue`; `EmailDispatcher` creates `email_logs` (`queued`), listeners update to `sent`/`failed`; retries `tries=3`, backoff 60/300/900 s; admin screen retries failed rows |
| Files | `FileStorage` validates mime+size per context, stores under `private/<context>/<yyyy>/<mm>/<uuid>.<ext>`, records in `documents`; download via authorized endpoint `GET /…/documents/{id}/download` (streamed). Website images use the public disk (whitelisted types) |
| PDF | `PdfRenderer` wraps mPDF with Blade templates under `resources/views/pdf/*` (PDF only — the one place Blade is used); heavy/bulk PDFs queued |
| Excel | `maatwebsite/excel` export classes under `app/Exports`, streamed/chunked |
| i18n | Locale from `Accept-Language` (`en`\|`bn`) → user preference → `settings.general.default_locale`; `SetLocale` middleware; backend translates validation errors and domain messages only |
| Exceptions | `DomainException` → JSON `{message, code}` 409/422; unhandled → generic 500 (no trace in production). The handler renders JSON for every `api/*` request |
| Calculation services | `GradeCalculator`, `ResultProcessor`, `FeeCalculator`, `SalaryCalculator`, `RoutineConflictDetector`: pure where possible, unit-tested with fixed fixtures |

## 8. API conventions (summary — full contract in `api-spec.md`)

- Base `/api/v1`. Groups: `public/*` (no auth, throttled), `auth/*`, `admin/*`, `teacher/*`, `student/*`, `parent/*`.
- JSON in/out; multipart for uploads. `Accept: application/json` always sent by the Next.js client.
- Success: `{ "data": … , "meta": {…}, "links": {…} }` (Laravel resources). Lists paginated: `?page=1&per_page=20&sort=-created_at&search=…&filter[status]=active`.
- Errors: `422 {message, errors:{field:[…]}}`, `401 {message}`, `403 {message, code}`, `404`, `409 {message, code}`, `429`, `5xx {message}`.
- CORS: `config/cors.php` published; `allowed_origins` = Next.js origin(s) from env `FRONTEND_URL`, `supports_credentials=false`, `allowed_headers` include `Authorization`, `Accept-Language`. Because Next.js calls the API **server-side**, CORS mainly matters for the few direct browser calls (none planned); still configured for safety.
- Only `is_public && is_published` data is exposed by `public/*`; no PII beyond what the site shows.

## 9. Testing and quality gates

| Layer | Tooling | Rule |
|---|---|---|
| Backend feature tests | Pest + `RefreshDatabase`, factories for every model, `Sanctum::actingAs` | Per module: CRUD happy path, validation (422), authorization (401/403), ownership scoping, response shape |
| Backend unit tests | Pest | Services and calculators with fixed fixtures; money/GPA/routine-conflict edge cases |
| Static | PHPStan level 7, Pint | Zero errors |
| Frontend | `pnpm lint`, `pnpm exec tsc --noEmit`, `pnpm build`; Vitest for `lib/` logic if approved (A21) | Zero errors |
| Integration | `migrate:fresh --seed` on MySQL; backend running + Next.js dev server: log in per role and exercise the batch's screens | Succeeds; anything not exercised is reported as unverified |
| Meta tests | route-guard test; backend translation parity; frontend dictionary parity; permission-catalog ↔ seeded roles | Always green |

Batch gate commands are in `plan.md`. Tests use SQLite memory; keep SQL portable.

## 10. Security checklist (applied per module)

- Validate every input in a FormRequest; whitelist fields (`validated()`), use `#[Fillable]`.
- Authorize on the server (middleware + ownership scope); never rely on hidden UI.
- Token: httpOnly cookie, never in `localStorage`, never in `NEXT_PUBLIC_*`, never logged; revoke on logout/password change.
- Output encoding by React; no `dangerouslySetInnerHTML` except sanitized rich text (plain text with line breaks by default — decided in B1).
- File uploads: allow-list mime + extension + size, random names, private storage, authorized download, no execution paths.
- Rate limit login, password reset, public POSTs.
- Production: `APP_DEBUG=false`, HTTPS, strong password policy (already in `AppServiceProvider`), `DB::prohibitDestructiveCommands` (already on in production), security headers on Next.js.
- Secrets only in `.env`; meeting passwords/SMTP credentials stored encrypted (`encrypted` cast). The Next.js app holds **no** secret except the server-only `API_BASE_URL`.
- Audit log for logins (success/fail), role/permission changes, approvals, money, certificates.

## 11. Performance guidelines

Backend: eager load every relation shown in a list; `withCount`/aggregates instead of collections; paginate (default 20, max 100); select only needed columns for dropdown (`/options`) endpoints; cache settings and permission catalog; queue emails/PDF/Excel for bulk; `chunkById` for bulk jobs; composite indexes from `schema.md`; assert query counts in tests for hot lists.
Frontend: Server Components by default, stream slow sections with `<Suspense>`, `"use cache"` for public content, avoid waterfalls (`Promise.all` for independent API calls), keep client bundles small (grids/dialogs only), `next/image`, `next/font`.

## 12. Definition of done (per module)

1. **Backend:** migrations/factories/seeders, model(s), enum(s), FormRequests, Service(s), API Resources, Controller(s), routes with auth/permission middleware, permission catalog entries, Pest tests (feature + unit) covering the PRD acceptance criteria, endpoints documented in `api-spec.md`.
2. **Frontend:** typed API module, pages for every screen in `ui-spec.md` (list/create/edit/show as applicable) using shared components, `can()` gating, loading/empty/error states, responsive, `en` + `bn` dictionary entries (parity check green).
3. Pint, PHPStan, backend tests, `pnpm lint`, `tsc`, `pnpm build` green.
4. `PROGRESS.md` (both repos) and, if architecture changed, `CLAUDE.md`/docs updated.
