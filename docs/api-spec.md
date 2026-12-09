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

## 3. Auth endpoints (B1)

| Method & path | Purpose | Notes |
|---|---|---|
| `POST /auth/login` | `{login, password}` → `{token, expires_at, user, roles, permissions, panel}` | throttled; rejects inactive |
| `POST /auth/logout` · `POST /auth/logout-all` | revoke token(s) | 204 |
| `GET /auth/me` | `{user, roles, permissions, locale, must_change_password, children?}` | used by Next.js session layer |
| `PUT /auth/profile` | update own name/phone/locale/avatar | |
| `PUT /auth/password` | `{current_password, password, password_confirmation}` | revokes other tokens, clears `must_change_password` |
| `POST /auth/forgot-password` · `POST /auth/reset-password` | queued reset mail → frontend link | generic response (no user enumeration) |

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
