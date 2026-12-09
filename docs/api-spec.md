# API Specification (contract between backend and Next.js)

The Laravel backend exposes JSON only. The Next.js app is the only client. This file is the **contract**: when an endpoint changes, update it in the same commit as both sides. Detailed request/response field lists are added per module as it is built (each batch appends its section); this version fixes the conventions and the endpoint catalogue.

Base URL: `{API_BASE_URL}/api/v1` · Format: JSON (`multipart/form-data` for uploads) · Auth: `Authorization: Bearer <token>` · Locale: `Accept-Language: en|bn`.

## 1. Conventions

### Envelope
```json
{ "data": { }, "meta": { }, "links": { } }          // success (single → data object; list → data array + meta + links)
{ "message": "…", "errors": { "field": ["…"] } }     // 422 validation
{ "message": "…", "code": "routine_conflict" }       // 403 / 409 domain errors (stable machine code)
```
- Status codes: `200` ok, `201` created (with `Location`), `204` no content (delete/logout), `401` unauthenticated, `403` forbidden / inactive, `404`, `409` domain conflict, `422` validation, `429` throttled, `5xx` (generic message, no trace).
- Dates: `YYYY-MM-DD`; timestamps ISO-8601 with offset (`2026-03-01T09:30:00+06:00`). Money and marks: **strings** with 2 decimals. Booleans real booleans. Enums: lowercase snake strings. Translatable fields: `name` and `name_bn` pairs; client chooses by locale.
- IDs are integers (route-model binding). No internal paths or storage disks are exposed; files are `{id, name, mime, size, download_url}`.

### Lists
`GET /resource?page=1&per_page=20&search=…&sort=-created_at&filter[status]=active&filter[school_class_id]=3`
Response `meta`: `{current_page, per_page, total, last_page, from, to}`; `links`: `{first, prev, next, last}`. `per_page` max 100. Unknown filters are ignored; allowed sorts/filters are whitelisted per endpoint.

### Option lists
`GET /admin/options/{name}?…` returns `[{value, label, label_bn}]` for dropdowns (classes, sections, subjects, teachers, sessions, shifts, groups, roles…) — lightweight, unpaginated (max 500).

### Verbs
`GET index/show` · `POST create` · `PUT/PATCH update` · `DELETE destroy` · workflow verbs as `POST /resource/{id}/approve`, `/publish`, `/reject`, `/verify`, `/reopen` (each requires its own permission).

### Idempotency and safety
Writes touching money, numbers or multi-row state run in one DB transaction. Double submission is guarded by uniqueness constraints; `POST /payments` etc. accept an optional `Idempotency-Key` header (stored for 24 h) — added in B6.

### Rate limits
`public/*` read 60/min per IP, public write 5/min per IP; `auth/login` 5/min per email+IP; authenticated 120/min per user (bulk endpoints have their own limits).

## 2. Route groups and required guards

| Prefix | Guard | Who |
|---|---|---|
| `/public/*` | none (throttled) | anyone — only published public data |
| `/auth/*` | none for login/forgot/reset; `auth:sanctum` for the rest | all |
| `/admin/*` | `auth:sanctum` + `active` + `panel:admin` + `permission:…` per route | Super Admin, Admin, Principal, VP, Accountant (and custom admin-side roles) |
| `/teacher/*` | `auth:sanctum` + `active` + `panel:teacher` (+ permission) | Teacher |
| `/student/*` | `auth:sanctum` + `active` + `panel:student` | Student (own data only) |
| `/parent/*` | `auth:sanctum` + `active` + `panel:parent` | Guardian (linked children only; `child_id` is validated against `guardian_student`) |

## 3. B1 — implemented endpoints (auth, admins, roles, settings, logs)

Status: **implemented in B1**. Success bodies are `{data: …}` (lists add `meta` + `links`). `User` = `{id, name, email, phone, status, locale, avatar_url, must_change_password, last_login_at, created_at, roles?: [{id, name, label_en, label_bn, description, is_system}]}`. Timestamps are ISO-8601 in UTC (`+00:00`); the frontend formats them in `Asia/Dhaka`.

### 3.1 Auth (`/auth/*`)

| Method & path | Guard | Request | Response / notes |
|---|---|---|---|
| `POST /auth/login` | `throttle:login` (5/min per login+IP) | `{login, password, device_name?}` — `login` is email **or** phone | `{data: Session + token + expires_at}`. `422 errors.login` for wrong credentials; `403 account_inactive` / `no_role` |
| `POST /auth/logout` | `auth:sanctum`, `active` | – | `204`; revokes the token used |
| `POST /auth/logout-all` | same | – | `204`; revokes every token of the user |
| `GET /auth/me` | same | – | `{data: Session}` |
| `POST /auth/profile` | same | multipart: `name?`, `phone?`, `locale?` (`en`\|`bn`), `avatar?` (png/jpg/webp ≤ 2 MB) | `{data: Session}`. `POST` (not `PUT`) because PHP does not parse multipart bodies on `PUT`; email is not editable here |
| `PUT /auth/password` | same | `{current_password, password, password_confirmation}` | `200 {message}`; revokes all other tokens, clears `must_change_password`; `422` on wrong current password |
| `POST /auth/forgot-password` | `throttle:password-reset` (3/min) | `{email}` | always `200 {message}` (no user enumeration); queued mail with link `FRONTEND_URL/{locale}/reset-password?token=…&email=…` |
| `POST /auth/reset-password` | same | `{token, email, password, password_confirmation}` | `200`; revokes all tokens; `422 errors.email` for an invalid/expired token |

`Session` = `{token?, expires_at?, user: User, roles: string[], permissions: string[], panel: "admin"|"teacher"|"student"|"parent"|null, locale, must_change_password}`. `token`/`expires_at` appear only on login. A Super Admin's `permissions` lists **every** permission in the catalog.

### 3.2 Admin panel (`/admin/*`, guard `auth:sanctum` + `active` + `panel:admin` + the permission shown)

| Method & path | Permission | Request | Response / errors |
|---|---|---|---|
| `GET /admin/dashboard/summary` | `dashboard.overview.read` | – | `{data: {admins?: {total, active}, roles?: {total}, recent_activity?: ActivityLog[]}}` — each card only if the caller holds its own permission |
| `GET /admin/admins` | `admins.accounts.read` | `?search=&filter[status]=&filter[role]=&sort=(name\|email\|created_at\|last_login_at\|status, `-` = desc)&page=&per_page=` | paginated `User[]` (admin-side accounts only) |
| `POST /admin/admins` | `admins.accounts.create` | `{name, email, phone?, password, status?, locale?, roles: int[]}` (roles must be admin-side roles) | `201 {data: User}` + `Location`; `must_change_password` is forced `true` |
| `GET /admin/admins/{id}` | `admins.accounts.read` | – | `{data: User}`; `404` for non-admin-side users |
| `PUT\|PATCH /admin/admins/{id}` | `admins.accounts.update` | any of `name, email, phone, password, status, locale, must_change_password, roles` | `{data: User}` |
| `PUT /admin/admins/{id}/status` | `admins.accounts.update` | `{status: active\|inactive}` | `{data: User}`; deactivation revokes the user's tokens |
| `DELETE /admin/admins/{id}` | `admins.accounts.delete` | – | `204` (soft delete; tokens revoked) |
| `GET /admin/options/roles` | `admins.accounts.read` | – | `{data: [{value, name, label, label_bn}]}` admin-side roles for dropdowns |
| `GET /admin/permissions/catalog` | `admins.roles.read` | – | `{data: [{key, label_en, label_bn, submodules: [{key, label_en, label_bn, actions: [{action, name, label_en, label_bn}]}]}]}` |
| `GET /admin/roles` | `admins.roles.read` | – | `{data: Role[]}` with `users_count`, `permissions_count` |
| `POST /admin/roles` | `admins.roles.create` | `{label_en, label_bn?, description?, permissions?: string[]}` | `201 {data: Role}`; machine `name` is generated from `label_en` |
| `GET /admin/roles/{id}` | `admins.roles.read` | – | `{data: Role + permissions: string[]}` |
| `PUT\|PATCH /admin/roles/{id}` | `admins.roles.update` | `{label_en?, label_bn?, description?}` | `{data: Role}`; the machine `name` never changes |
| `PUT /admin/roles/{id}/permissions` | `admins.roles.update` | `{permissions: string[]}` (full replacement) | `{data: Role}`; takes effect immediately |
| `DELETE /admin/roles/{id}` | `admins.roles.delete` | – | `204`; `409 system_role_locked` / `role_in_use` |
| `GET /admin/settings/{group}` | `settings.general.read` | group ∈ `institution, academic, general, mail` | `{data: {key: value}}`; the mail password is never returned — `password_set: bool` instead |
| `PUT /admin/settings/{group}` | `settings.general.update` | any subset of the group's keys (unknown keys ignored); empty `password` keeps the stored secret | `{data: {…}}`; `422` per key |
| `GET /admin/activity-logs` | `logs.activity.read` | `?filter[module]=&filter[action]=&filter[user_id]=&filter[from]=&filter[to]=&search=&page=&per_page=` | paginated `{id, module, action, description, subject_type, subject_id, properties, ip_address, user: {id, name}\|null, created_at}` |

### 3.3 Domain error codes (B1)

`account_inactive` (403) · `no_role` (403) · `wrong_panel` (403) · `super_admin_only` (403) · `cannot_grant_permission` (403) · `last_super_admin` (409) · `cannot_modify_self` (409) · `system_role_locked` (409) · `super_admin_permissions_locked` (409) · `role_in_use` (409) · `upload_failed` (500).

### 3.4 Rules enforced by the API

- The last **active** Super Admin cannot be deactivated, deleted or demoted; nobody can deactivate or delete themselves.
- Only a Super Admin may create/modify Super Admin accounts or assign the Super Admin role; a non-Super-Admin can only assign roles / grant permissions that they hold themselves.
- Deactivating a user or changing/resetting their password revokes tokens immediately; `EnsureUserIsActive` also blocks a token whose owner was deactivated.
- Locale precedence: `Accept-Language` (`en`\|`bn`) → user preference → `settings.general.default_locale`; responses carry `Content-Language`.
- Deviations from the earlier draft: `admin/users/{id}/roles` is replaced by the `roles` field of `PUT /admin/admins/{id}`; `documents`, `number_sequences` and `email_logs` tables are created in the batch that first uses them (B2/B3), not B1.

## 4. Endpoint catalogue by module

`{r}` = resource CRUD (`index, store, show, update, destroy`). All under `/api/v1`. Permission names follow `trd.md` §5.

| Batch | Module | Endpoints |
|---|---|---|
| B1 | §1 Admin mgmt | `admin/admins {r}` · `admin/admins/{id}/status` · `admin/dashboard/summary` · `admin/settings/{group}` GET/PUT · `admin/activity-logs` (read-only) · `admin/email-logs` (stub) |
| B1 | §20 Roles & permissions | `admin/roles {r}` · `admin/permissions/catalog` · `PUT admin/roles/{id}/permissions` · `admin/users/{id}/roles` |
| B2 | §2 Academic | `admin/academic-sessions {r}` + `POST …/{id}/make-current` · `admin/shifts` · `admin/departments` · `admin/academic-groups` · `admin/classes` · `admin/sections` · `admin/classrooms` · `admin/subjects` · `admin/class-subjects` · `admin/class-teachers` · `admin/teacher-subject-assignments` · `admin/periods` · `admin/holidays` · `admin/calendar-events` · `admin/syllabi` (each `{r}`) |
| B2 | §3 Teachers | `admin/teachers {r}` (+ `qualifications`, `experiences`, `documents` sub-resources, `POST …/{id}/reset-password`) · `admin/leave-applications` + `approve/reject` · `teacher/profile`, `teacher/assignments`, `teacher/leave-applications {r}` |
| B2 | §4 Routine | `admin/routines` (grid GET/bulk PUT) · `POST admin/routines/check-conflicts` · `admin/routine-substitutions {r}` · `admin/routine-cancellations {r}` · `teacher/routine` · `admin/teachers/{id}/routine` |
| B3 | §5 Students | `admin/admission-applications {r}` + `approve/reject` · `admin/students {r}` · `…/{id}/enrollments` · `…/{id}/documents` · `POST admin/promotions/preview|execute` · `POST admin/students/{id}/transfer` · `admin/students/{id}/id-card` |
| B3 | §11 Guardians | `admin/guardians {r}` · `…/{id}/students` (link/unlink) · `parent/children` · `parent/children/{child}/profile` |
| B3 | §8 Attendance | `admin\|teacher/student-attendance` (GET grid, PUT bulk) · `…/corrections` · `admin\|teacher/teacher-attendance` · `admin/attendance/reports/*` |
| B3 | §14 Notices & email | `admin/notices {r}` + `publish` · `admin/email-logs` + `POST …/{id}/retry` · `admin/failed-jobs` · `student\|teacher\|parent/notices` |
| B4 | §7 Lessons | `admin\|teacher/lessons {r}` (+ chapters/topics/materials) · `student/lessons` · `POST student/lessons/{id}/complete` · `GET …/materials/{id}/download` |
| B4 | Homework | `teacher/homeworks {r}` · `teacher/homeworks/{id}/submissions` + grade · `student/homeworks`, `POST student/homeworks/{id}/submit` |
| B4 | §6 Student / §11 Parent panels | `student/{dashboard,profile,routine,attendance,leave-applications,complaints}` · `parent/children/{child}/{attendance,routine,homeworks,materials}` · `parent/messages` · `parent/meetings` · `parent/complaints` · `teacher/messages` |
| B5 | §9 Exams | `admin/exam-types` · `admin/exams {r}` · `…/{id}/subjects` · `…/{id}/seat-plan` · `…/{id}/invigilators` · `teacher/marks` GET grid / PUT bulk · `POST admin/marks/{exam}/verify|approve|reopen` |
| B5 | §10 Results | `admin/grade-scales {r}` · `POST admin/results/{exam}/process|approve|publish|reopen` · `admin/results/{exam}/merit-list` · `student|parent/results` |
| B5 | §17 Certificates | `admin/certificate-templates {r}` · `admin/certificates {r}` · `admin/id-cards` · `admin/documents` |
| B6 | §12 Fees | `admin/fee-types`, `fee-structures`, `discounts`, `fine-rules` · `POST admin/invoices/generate` · `admin/invoices` · `admin/payments {r}` + `verify/approve` · `admin/refunds` · `admin/expenses {r}` · `student|parent/fees` |
| B6 | §13 Salary | `admin/salary-structures` · `admin/salary-sheets` + `generate/approve` · `admin/salary-payments` |
| B6 | §18 Events | `admin/events {r}` · `student|teacher|parent/events` |
| B7 | §16 Online exam | `admin|teacher/question-bank {r}` · `…/online-exams {r}` · `student/online-exams` + `start`, `answer`, `submit` · `…/live-classes {r}` |
| B7 | §19 Reports | `admin/reports/{students,attendance,exams,financial,teachers}` (JSON) + `?format=pdf|xlsx` (binary download) |
| B7 | §15 Public API | `public/site/{home,about,principal-message,contact-info,seo}` · `public/{teachers,classes,academic-info}` · `public/{notices,news,events,gallery}` (+ detail) · `public/admission/{circulars,options}` · `POST public/admission/applications` · `GET public/admission/applications/{application_no}?token=` · `POST public/contact` · admin side: `admin/website/*`, `admin/news`, `admin/gallery`, `admin/contact-messages`, `admin/admission-circulars` |

Each batch replaces its catalogue row with a full per-endpoint section here (method, path, permission, request fields, response resource shape, errors) before the batch is committed.
