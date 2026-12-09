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

## 3A. B2 — implemented endpoints (academic, teachers, routine)

Status: **implemented in B2**. Same envelope, auth and locale rules as §3. IDs are integers in the path (`{id}`); non-numeric ids are 404. Times are `HH:MM` (24 h); dates `YYYY-MM-DD`. Route names `api.v1.admin.*` / `api.v1.teacher.*`.

### 3A.1 Setup lists (generic CRUD)

Every list below supports `GET /admin/{list}` (paginated, `?search=&sort=&filter[..]=&page=&per_page=`), `POST` (201), `GET /{id}`, `PUT|PATCH /{id}` (**full payload** both ways — fields marked `sometimes` may be omitted), `DELETE /{id}` (204; `409 in_use` when other records still reference it). Lists marked **options** also expose `GET /admin/options/{list}` → `{data: [{value, label, label_bn}]}` (filters apply, max 500). Permission = `{permission}.read|create|update|delete`.

| Path | Permission | Fields (request) | Notes / filters |
|---|---|---|---|
| `academic-sessions` (options) | `academic.sessions` | `name` (unique), `start_date`, `end_date` (> start), `is_current?`, `status?` (`upcoming\|active\|closed`) | `POST /{id}/make-current` (`academic.sessions.update`) — exactly one current session is kept; marking current sets status `active`. `filter[status]`, `filter[is_current]` |
| `shifts` (options) | `academic.shifts` | `name` (unique), `name_bn?`, `start_time`, `end_time` (> start), `is_active?` | `periods_count`, `sections_count` in the resource |
| `departments` (options) | `academic.departments` | `name` (unique), `name_bn?`, `code?` (unique), `description?`, `is_active?` | `teachers_count` |
| `academic-groups` (options) | `academic.groups` | `name` (unique), `name_bn?`, `is_active?` | Science / Commerce / Humanities |
| `classes` (options) | `academic.classes` | `name` (unique), `name_bn?`, `level` (1–12, unique), `stage?` (`school\|college`, default from level: ≥ 11 = college), `sort_order?`, `is_active?`, `group_ids?: int[]` | `groups[]`, `sections_count`. `filter[stage]` |
| `sections` (options) | `academic.sections` | `school_class_id`, `shift_id?`, `name` (unique per class + shift), `capacity?`, `classroom_id?`, `is_active?` | `class`, `shift`, `classroom` objects. `filter[school_class_id\|shift_id\|is_active]`. Option label = "Class 6 – A (Morning)" |
| `classrooms` (options) | `academic.classrooms` | `name` (unique), `room_no?`, `building?`, `capacity?`, `is_active?` | |
| `subjects` (options) | `academic.subjects` | `name`, `name_bn?`, `code` (unique), `type` (`theory\|practical\|theory_practical`), `is_active?` | `filter[type]` |
| `class-subjects` (options) | `academic.class_subjects` | `school_class_id`, `subject_id`, `academic_group_id?` (must be offered by the class), `is_optional?`, `full_marks?`, `pass_marks?` (≤ full), `sort_order?`, `is_active?` | (class, subject, group) unique — compulsory vs optional is `is_optional`. `filter[school_class_id\|subject_id\|academic_group_id\|is_optional]` |
| `class-teachers` | `academic.assignments` | `academic_session_id`, `section_id` (one class teacher per section + session), `teacher_id` (active) | `session`, `section`, `teacher` objects |
| `teacher-subject-assignments` | `academic.assignments` | `academic_session_id`, `section_id`, `subject_id` (must be a subject of the section's class; unique per section + session), `teacher_id` (active) | `filter[academic_session_id\|section_id\|teacher_id\|subject_id]` |
| `periods` (options) | `academic.periods` | `shift_id`, `name`, `start_time`, `end_time`, `sort_order` (unique per shift), `is_break?` | periods of one shift must not overlap (422 on `start_time`); `filter[shift_id]` |
| `holidays` | `academic.calendar` | `academic_session_id?`, `title`, `title_bn?`, `start_date`, `end_date`, `type` (`public\|institution\|exam\|other`), `description?` | `filter[from]`, `filter[to]` (overlap window) |
| `calendar-events` | `academic.calendar` | `academic_session_id`, `title`, `title_bn?`, `type` (`event\|exam\|holiday\|other`), `start_date`, `end_date?`, `description?` | |
| `syllabi` | `academic.syllabi` | `academic_session_id`, `school_class_id`, `subject_id`, `title` (unique per session+class+subject), `description?`, `nctb_reference?` | resource includes `session`, `class`, `subject`, `documents[]`. `filter[academic_session_id\|school_class_id\|subject_id]` |

`GET /admin/calendar?from=&to=` (`academic.calendar.read`) → merged `{source: holiday\|event, id, title, title_bn, type, start_date, end_date}` list for the window.

### 3A.2 Files (documents)

`POST /admin/{owner}/{id}/documents` (multipart: `file` pdf/jpg/png/doc/docx ≤ 5 MB, `title?`, `type?`) → `201 {data: Document}`; `DELETE …/documents/{document}` → 204; `GET …/documents/{document}/download` → file stream (`Content-Disposition: attachment`). `owner` = `teachers` (permissions `teachers.profiles.update` for upload/delete, `.read` for download) or `syllabi` (`academic.syllabi.update` / `.read`). `Document` = `{id, type, title, name, mime, size, created_at, download_url}`; files live on a private disk and are never reachable except through these endpoints (the document must belong to the owner in the URL, else 404).

### 3A.3 Teachers (`/admin/teachers`)

| Method & path | Permission | Notes |
|---|---|---|
| `GET /admin/teachers` | `teachers.profiles.read` | `?search=` (name, email, employee id, phone), `filter[department_id\|employment_status\|teacher_type\|gender]`, `sort=name\|employee_id\|joining_date\|designation\|created_at` |
| `GET /admin/options/teachers` | `teachers.profiles.read` | active teachers: `{value, label, label_bn}` |
| `POST /admin/teachers` | `teachers.profiles.create` | creates the login + `teacher` role + profile in one transaction. Required: `name, email (unique), password (≥ 8), phone (BD mobile, unique), gender, joining_date, designation, teacher_type`. Optional: `employee_id` (auto `TCH-{year}-{0001}` when empty; the generator skips numbers already used, soft-deleted profiles included), `name_bn, father_name, mother_name, date_of_birth, blood_group, religion, nid (10/13/17 digits), present_address, permanent_address, department_id, employment_status, qualifications[], experiences[]`. `must_change_password` is forced `true` |
| `GET /admin/teachers/{id}` | read | full `Teacher` incl. `qualifications`, `experiences`, `documents`, `department` |
| `PUT\|PATCH /admin/teachers/{id}` | `…update` | same fields; `password` optional (sets + forces change + revokes tokens); `qualifications`/`experiences` **replace** the stored lists when present. `employment_status` `resigned`/`terminated` deactivates the login and revokes tokens; any other status re-activates it |
| `DELETE /admin/teachers/{id}` | `…delete` | soft-deletes teacher + account; `409 in_use` while class-teacher/subject assignments or routines exist |
| `POST /admin/teachers/{id}/photo` | `…update` | multipart `photo` (image ≤ 2 MB, public disk) → `Teacher` |
| `POST /admin/teachers/{id}/reset-password` | `…update` | `{password}` → 204 |
| `GET /admin/teachers/{id}/routine?date=` | `routines.schedule.read` | the teacher's week, see 3A.6 |

`Teacher` = `{id, user_id, employee_id, name, name_bn, email, account_status, phone, father_name, mother_name, date_of_birth, gender, blood_group, religion, nid, present_address, permanent_address, photo_url, joining_date, designation, department_id, department?, teacher_type (full_time|part_time|contractual), employment_status (active|on_leave|resigned|terminated), qualifications?, experiences?, documents?}`.

### 3A.4 Leave applications

| Method & path | Guard | Notes |
|---|---|---|
| `GET /admin/leave-applications` | `teachers.leaves.read` | `filter[status\|applicant_role\|leave_type\|from\|to]`, `?search=` (applicant name) |
| `GET /admin/leave-applications/{id}` | read | |
| `POST /admin/leave-applications/{id}/approve` · `/reject` | `teachers.leaves.update` | `{note?}`; only `pending` → `409 leave_not_pending` otherwise |
| `GET\|POST /teacher/leave-applications` | `panel:teacher` | own applications; create `{leave_type (casual\|sick\|earned\|maternity\|other), from_date (≥ today), to_date, reason}`; `days` computed; `409 leave_overlap` against own pending/approved leave |
| `GET /teacher/leave-applications/{id}` · `POST …/{id}/cancel` | `panel:teacher` | own only (404 otherwise); cancel only while `pending` |

`LeaveApplication` = `{id, applicant: {id, name, role}, leave_type, from_date, to_date, days, reason, status (pending|approved|rejected|cancelled), reviewed_by?, reviewed_at, review_note, created_at}`.

### 3A.5 Routine (`/admin/routines`, `/admin/routine-substitutions`, `/admin/routine-cancellations`)

`day_of_week`: `0 = Saturday … 6 = Friday` (`days[]` in responses lists `{key, value}`).

| Method & path | Permission | Notes |
|---|---|---|
| `GET /admin/routines?section_id=&teacher_id=&classroom_id=&academic_session_id=` | `routines.schedule.read` | `{data: {session, days[], periods[], entries[]}}`; the session defaults to the current one (`409 no_current_session`); with `section_id`, `periods` are those of the section's shift |
| `POST /admin/routines` | `routines.schedule.create` | `{academic_session_id?, section_id, period_id, day_of_week, subject_id, teacher_id, classroom_id?, is_active?}` → `201 RoutineEntry`, or `409 routine_conflict` with `conflicts: [{code, message, routine_id}]` |
| `PUT\|PATCH /admin/routines/{id}` | `…update` | full payload; conflicts ignore the entry itself |
| `DELETE /admin/routines/{id}` | `…delete` | substitutions/cancellations of the entry are removed with it |
| `POST /admin/routines/check-conflicts` | `routines.schedule.create` | dry run (optional `id` of the entry being edited) → `{data: {conflicts: […]}}` |
| `routine-substitutions` `{r}` | `routines.substitutions` | `{class_routine_id, date, substitute_teacher_id, reason?}`; `filter[from\|to\|teacher_id\|section_id]` |
| `routine-cancellations` (no update) | `routines.cancellations` | `{class_routine_id, date, reason}`; same filters |

Conflict codes: `section_busy`, `teacher_busy` (also for overlapping periods of different shifts), `classroom_busy`, `period_is_break`, `period_shift_mismatch`, `subject_not_in_class`, `teacher_not_active`. Substitution/cancellation errors: `date_weekday_mismatch`, `date_outside_session`, `date_on_holiday` (422), `substitute_same_teacher` (422), `teacher_not_active` (422), `substitute_busy` (409), `routine_changed_already` (409 — a class can be cancelled **or** substituted once per date).

`RoutineEntry` = `{id, academic_session_id, section_id, period_id, day_of_week, day, subject_id, teacher_id, classroom_id, is_active, section: {id, name, class, shift, label, label_bn}, period: {id, name, start_time, end_time, sort_order}, subject, teacher: {id, name, name_bn, employee_id}, classroom}`.

### 3A.6 Teacher panel (`/teacher/*`, guard `auth:sanctum` + `active` + `panel:teacher`)

Every endpoint works on the signed-in teacher's own profile; a teacher account without a profile gets `403 teacher_profile_missing`.

| Method & path | Notes |
|---|---|
| `GET /teacher/dashboard` | `{teacher, session, counts: {sections, subjects, pending_leaves}, today: Item[]}` |
| `GET /teacher/profile` | `Teacher` |
| `PUT\|POST /teacher/profile` | partial update of `name_bn, father_name, mother_name, blood_group, religion, phone, present_address, permanent_address` and multipart `photo`; employment fields and employee id cannot be changed here |
| `GET /teacher/assignments?academic_session_id=` | `{session, sections: [{section, is_class_teacher, subjects[]}]}` (current session by default) |
| `GET /teacher/routine?date=` | week (Saturday–Friday) containing `date` (default today): `{session, week_start, week_end, days[], items[]}`; `Item` = `{routine_id, date, day_of_week, weekday, status, period, section, subject, classroom, regular_teacher, note, substitute}` with `status` ∈ `regular · cancelled · holiday · substituted_out` (class handed to `substitute`) `· substituting` (the teacher covers someone else's class). Dates outside the session are omitted. The same shape is returned by `GET /admin/teachers/{id}/routine` |
| `GET\|POST /teacher/leave-applications`, `GET …/{id}`, `POST …/{id}/cancel` | see 3A.4 |

### 3A.7 B2 domain error codes

`in_use` (409) · `no_current_session` (409) · `routine_conflict` (409, with `conflicts`) · `substitute_busy` (409) · `routine_changed_already` (409) · `leave_overlap` (409) · `leave_not_pending` (409) · `date_weekday_mismatch` / `date_outside_session` / `date_on_holiday` / `substitute_same_teacher` / `teacher_not_active` (422) · `teacher_profile_missing` (403) · `upload_failed` (500).

### 3A.8 Deviations from the original plan

- Qualifications and experiences are nested arrays on the teacher payload (replaced as a whole), not separate sub-resource endpoints.
- The routine builder uses single-entry create/update/delete plus a conflict dry run instead of a bulk-PUT grid.
- Lookup tables (shifts, groups, classes, …) are hard-deleted when unused (guarded by `in_use` + foreign keys), not soft-deleted; teachers and their login are soft-deleted.
- `leave_applications` already carries `applicant_role`/`student_id` for later student/parent leave; admin review there arrives with those modules.
- New role defaults: Admin gets every B2 permission; Principal and Vice Principal read everything and may approve leave. Existing databases keep their role grants — run the permission seeder and tick the new permissions on the role matrix (or re-seed in development).

## 4. Endpoint catalogue by module

`{r}` = resource CRUD (`index, store, show, update, destroy`). All under `/api/v1`. Permission names follow `trd.md` §5.

| Batch | Module | Endpoints |
|---|---|---|
| B1 | §1 Admin mgmt | `admin/admins {r}` · `admin/admins/{id}/status` · `admin/dashboard/summary` · `admin/settings/{group}` GET/PUT · `admin/activity-logs` (read-only) · `admin/email-logs` (stub) |
| B1 | §20 Roles & permissions | `admin/roles {r}` · `admin/permissions/catalog` · `PUT admin/roles/{id}/permissions` · `admin/users/{id}/roles` |
| B2 ✅ | §2 Academic | `admin/academic-sessions {r}` + `POST …/{id}/make-current` · `admin/shifts` · `admin/departments` · `admin/academic-groups` · `admin/classes` · `admin/sections` · `admin/classrooms` · `admin/subjects` · `admin/class-subjects` · `admin/class-teachers` · `admin/teacher-subject-assignments` · `admin/periods` · `admin/holidays` · `admin/calendar-events` · `admin/syllabi` (each `{r}`) |
| B2 ✅ | §3 Teachers | `admin/teachers {r}` (+ `qualifications`, `experiences`, `documents` sub-resources, `POST …/{id}/reset-password`) · `admin/leave-applications` + `approve/reject` · `teacher/profile`, `teacher/assignments`, `teacher/leave-applications {r}` |
| B2 ✅ | §4 Routine | `admin/routines` (grid GET/bulk PUT) · `POST admin/routines/check-conflicts` · `admin/routine-substitutions {r}` · `admin/routine-cancellations {r}` · `teacher/routine` · `admin/teachers/{id}/routine` |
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
