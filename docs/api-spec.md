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
`public/*` read 300/min per IP, public write 5/min and 200/day per IP; `auth/login` 5/min per email+IP; authenticated 120/min per user (bulk endpoints have their own limits).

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
| `POST /admin/settings/institution/{asset}` | `settings.general.update` | `asset` ∈ `logo, favicon`; multipart `file` (logo: jpg/png/webp ≤ 2 MB; favicon: png/ico/jpg/webp ≤ 512 KB; replaces the old one) | `{data: {logo_url, favicon_url}}`; `422` |
| `DELETE /admin/settings/institution/{asset}` | `settings.general.update` | — (back to the built-in default picture) | `{data: {logo_url, favicon_url}}` |

The institution group also returns `logo_url` and `favicon_url` (`""` while nothing is uploaded); `/auth/me` carries `school.logo_url` and `/public/site` carries `institution.logo_url` / `institution.favicon_url` (`null` = clients show their built-in default).
| `GET /admin/activity-logs` | `logs.activity.read` | `?filter[module]=&filter[action]=&filter[user_id]=&filter[from]=&filter[to]=&search=&page=&per_page=` | paginated `{id, module, action, description, subject_type, subject_id, properties, ip_address, user: {id, name}\|null, created_at}` |

### 3.3 Domain error codes (B1)

`account_inactive` (403) · `no_role` (403) · `wrong_panel` (403) · `super_admin_only` (403) · `cannot_grant_permission` (403) · `last_super_admin` (409) · `cannot_modify_self` (409) · `system_role_locked` (409) · `super_admin_permissions_locked` (409) · `role_in_use` (409) · `upload_failed` (500).

### 3.4 Rules enforced by the API

- The last **active** Super Admin cannot be deactivated, deleted or demoted; nobody can deactivate or delete themselves.
- Only a Super Admin may create/modify Super Admin accounts or assign the Super Admin role; a non-Super-Admin can only assign roles / grant permissions that they hold themselves.
- Deactivating a user or changing/resetting their password revokes tokens immediately; `EnsureUserIsActive` also blocks a token whose owner was deactivated.
- Locale precedence: `Accept-Language` (`en`\|`bn`) → user preference → `settings.general.default_locale`; responses carry `Content-Language`.
- Deviations from the earlier draft: `admin/users/{id}/roles` is replaced by the `roles` field of `PUT /admin/admins/{id}`; `documents`, `number_sequences` and `email_logs` tables are created in the batch that first uses them (B2/B3), not B1.

### 3.5 School preferences

`school` is part of `Session` (`POST /auth/login`, `GET /auth/me`) and of `GET public/site`:

```json
{ "timezone": "Asia/Dhaka", "currency": "BDT", "currency_symbol": "৳", "working_days": [1, 2, 3, 4, 5], "period_minutes": 45 }
```

`working_days` uses the routine's weekday numbers (0 = Saturday … 6 = Friday) with weekly off days removed. A day is off when it is in `weekend_days`, or `working_days` is set and does not contain it. Settings rules: `currency` is three capital letters; `working_days` and `weekend_days` are comma-separated `sun`…`sat`, and one day cannot be in both. Attendance follows the off-day rule; a routine entry on an off day is `422` on `day_of_week`; routine grids list working days and any day that already has entries; a period's `end_time` is optional and defaults to `start_time` + `period_minutes`. Timestamps carry the school time zone's offset.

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
| `periods` (options) | `academic.periods` | `shift_id`, `name`, `start_time`, `end_time?` (§3.5), `sort_order` (unique per shift), `is_break?` | periods of one shift must not overlap (422 on `start_time`); `filter[shift_id]` |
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
| `GET /teacher/students?section_id=&search=` | (B8) active students of the teacher's own sections in the current session, paginated: name, student ID, roll, class, section, photo. Another section is 403 `not_your_section` |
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

## 3B. B3 — implemented endpoints (students, guardians, attendance, notices, e-mail)

All lists use the envelope of §1 (`search`, `filter[...]`, `sort`, `per_page`). Permissions follow `config/permissions.php` modules `students`, `guardians`, `attendance`, `communication`.

### 3B.1 Admission applications (`/admin/admission-applications`, `students.admissions.*`)

| Method & path | Notes |
|---|---|
| `GET /admission-applications` | filters `status`, `source`, `school_class_id`, `academic_session_id` |
| `POST /admission-applications` | offline entry by the office (`source = offline`); the public online form is built in B7/B8 |
| `GET\|PUT\|DELETE …/{id}` | edit/delete only while the application is open (`422 application_closed` after it is approved or rejected) |
| `POST …/{id}/review` | `pending → under_review` |
| `POST …/{id}/approve` | placement `{section_id, roll_no?, admission_date?, registration_no?, optional_subject_ids?, fourth_subject_id?}` — creates the student, the guardian (an existing guardian with the same phone/e-mail is re-used, so siblings share one) and the enrollment; sends the admission confirmation to `applicant_email` once. Atomic: any failure rolls everything back. |
| `POST …/{id}/reject` | `{note}` |
| `POST …/{id}/documents`, `GET\|DELETE …/{id}/documents/{document}` | private files, types `birth_certificate`, `previous_result`, `transfer_certificate` |

`AdmissionApplication` = `{id, application_no, source, status, applicant_name, name_bn, date_of_birth, gender, class, session, group, shift, father_name, father_phone, mother_name, mother_phone, guardian_*, applicant_email, emergency_contact_*, present_address, permanent_address, previous_*, student_id, review_note, documents[]}`.

### 3B.2 Students (`/admin/students`, `students.profiles.*`)

| Method & path | Notes |
|---|---|
| `GET /options/students?section_id=&academic_session_id=` | dropdown rows `{value, label, label_bn, roll_no}` |
| `GET /students` | filters `status`, `school_class_id`, `section_id`, `academic_session_id`, `gender`; `search` over name, UID, admission no, phone |
| `POST /students` | direct admission: the admission form fields plus the placement fields of approve, in one step |
| `GET\|PUT\|DELETE /students/{id}` | delete refused with `409 in_use` when the student has history |
| `POST /students/{id}/photo`, `…/documents` | multipart; documents are private (`GET\|DELETE …/documents/{document}`) |
| `PUT …/{id}/status` | `{status: active\|inactive\|graduated}` (`transferred` is set by the transfer endpoint) |
| `PUT …/{id}/placement` | `{section_id?, academic_group_id?, shift_id?, roll_no?}` within the current session (`section_full`, `roll_taken`, `section_class_mismatch`) |
| `PUT …/{id}/subjects` | `{optional_subject_ids[], fourth_subject_id?}` |
| `POST …/{id}/transfer` | `{type: internal\|out, transfer_date, to_section_id (internal), destination_school?, reason?}` — `internal` moves the student to another section of the same class and keeps a history row; `out` marks the student `transferred` |
| `POST …/{id}/account` `{email}`, `POST …/{id}/reset-password` `{password}` | create / reset the student login |
| `GET /students/promotion/preview` | `?academic_session_id=&school_class_id=&section_id=` (section optional) → active enrollments of that session and class |
| `POST /students/promotion` | `{from_session_id, to_session_id, school_class_id, to_school_class_id?, to_section_id?, repeat_section_id?, academic_group_id?, items:[{student_id, outcome: promoted\|repeated\|graduated}]}` → `{promoted, repeated, graduated, skipped[]}`; transactional, safe to re-run (`already_in_target` is skipped) |

`Student` = profile fields + `enrollment` (current: `{id, session, class, section, roll_no, group, shift, status, optional_subjects[], fourth_subject}`) + `guardians[{id, name, phone, email, relation, is_primary, can_receive_email}]` + `documents[]`; `brief()` is used inside other resources.

### 3B.3 Guardians (`/admin/guardians`, `guardians.profiles.*`)

`GET|POST /guardians` (filters `student_id`; `student_links:[{student_id, relation, is_primary?, can_receive_email?}]` and `create_account` on create), `GET|PUT|DELETE …/{id}` (`409 in_use` while linked to a student), `POST …/{id}/students` (link, a new primary replaces the old one), `DELETE …/{id}/students/{student}`, `POST …/{id}/account` (`guardian_account_exists`, `email_required`), `POST …/{id}/reset-password`.

### 3B.4 Attendance (`/admin/attendance/*`, `attendance.students.*` / `attendance.teachers.*`)

| Method & path | Notes |
|---|---|
| `GET /attendance/students/sheet?section_id=&date=&subject_id?` | roll-ordered `{date, off_day: weekend\|holiday\|null, marked, rows[{student_enrollment_id, student_id, roll_no, name, name_bn, status, remarks}]}` |
| `POST /attendance/students` | `{section_id, date, subject_id?, entries[{student_enrollment_id, status, remarks?}]}` → `{created, updated, absent}`; re-submitting updates in place and writes a correction row per changed status; the first `absent` of a record e-mails each guardian once |
| `GET\|PUT /attendance/students/records/{id}` | single record with `corrections[]`; `PUT {status, reason}` (reason required) |
| `GET /attendance/students/monthly?section_id=&month=YYYY-MM&subject_id?` | `{days[], students[{…, counts, percentage, by_date}]}` — percentage = (present + late + ½·half_day) ÷ (all marked days − leave) |
| `POST /attendance/students/monthly/email` | `{section_id, month}` → `{queued}` (monthly summary mail to guardians) |
| `GET /attendance/teachers/sheet?date=` | `{date, off_day, working_hours{start,end,grace_minutes}, rows[{teacher_id, name, status, check_in_at, check_out_at, late_minutes, early_leave_minutes}]}` |
| `POST /attendance/teachers` | `{date, entries[{teacher_id, status, check_in_at?, check_out_at?, …}]}`; late/early minutes are computed from the settings `academic.teacher_start_time`, `teacher_end_time`, `late_grace_minutes` |
| `GET /attendance/teachers/monthly?month=` | per-teacher counts, percentage, late/early minutes |

Marking is refused on weekends and holidays (`attendance_holiday`), future dates (`attendance_future_date`), dates outside the session (`attendance_outside_session`), and for students not in the section (`attendance_entry_invalid`, nothing saved).

### 3B.5 Notices and e-mail (`communication.*`)

| Method & path | Notes |
|---|---|
| `GET\|POST /admin/notices`, `GET\|PUT\|DELETE …/{id}` | filters `type`, `audience`, `state` (`draft\|scheduled\|published\|expired`); body `{title, title_bn?, body, body_bn?, type, audience: all\|students\|teachers\|guardians\|class\|section, school_class_id?, section_id?, is_public?, send_email?, publish?, publish_at?, expires_at?}` |
| `POST …/{id}/publish`, `POST …/{id}/unpublish` | e-mail is queued once per notice (`email_queued_at`) |
| `POST …/{id}/documents`, `GET\|DELETE …/{id}/documents/{document}` | attachments (`notice_attachment`) |
| `POST /admin/emails` | `{audience: guardians\|teachers, school_class_id?, section_id?, student_ids?, teacher_ids?, subject, body}` → `202 {queued}` (`no_recipients`) |
| `GET /admin/email-logs`, `POST …/{id}/retry` | filters `status`, `type`, `from`, `to`; retry of a sent mail → `409 email_already_sent` |
| `GET /admin/failed-jobs`, `POST …/{uuid}/retry`, `DELETE …/{uuid}` | `{data[{uuid, job, error, failed_at}], total}` |

A scheduled notice is published by `php artisan notices:publish-due` (run every minute by the scheduler). Mail is queued through `email_logs` + the `SendLoggedEmail` job (3 tries, back-off 1/5/15 min).

### 3B.6 Teacher panel additions (`panel:teacher`)

`GET /teacher/attendance/students/sheet`, `POST /teacher/attendance/students` (class teacher of the section for daily attendance; a subject assignment for subject-wise; otherwise `403 attendance_not_your_section`), `GET /teacher/attendance/me?month=`, `POST /teacher/attendance/check-in`, `POST /teacher/attendance/check-out` (needs a check-in; may be repeated, the last time counts), `GET /teacher/notices`, `GET /teacher/notices/{id}/documents/{document}/download`.

### 3B.7 Parent panel (`/parent/*`, guard `auth:sanctum` + `active` + `panel:parent`)

A guardian account without a profile gets `403 guardian_profile_missing`. A guardian only ever reaches their own children (`404 child_not_found` otherwise).

`GET /parent/dashboard` (`{guardian, children[{…, attendance_today}], notices[]}`), `GET /parent/children`, `GET /parent/children/{id}`, `GET /parent/children/{id}/attendance?month=` (`{counts, percentage, days[]}`), `GET /parent/notices`, `GET /parent/notices/{id}/documents/{document}/download`.

### 3B.8 B3 domain error codes

`email_already_sent` (409) · `in_use` (409) · `section_full` / `roll_taken` (409) · `application_closed` / `account_email_taken` / `guardian_account_exists` / `email_required` / `no_recipients` / `notice_target_missing` / `promotion_sessions` (422) · `attendance_holiday` / `attendance_future_date` / `attendance_outside_session` / `attendance_entry_invalid` / `subject_not_in_class` / `attendance_already_checked_in` / `attendance_not_checked_in` / `attendance_already_checked_out` (422) · `attendance_not_your_section` / `guardian_profile_missing` / `wrong_panel` (403) · `child_not_found` / `failed_job_missing` (404).

### 3B.9 Deviations from the original plan

- Table columns added beyond `schema.md`: applications carry `applicant_email`, `emergency_contact_*`, father/mother names and phones; students carry father/mother name and phone; `student_transfers.destination_school`, `student_promotions.outcome`; notices carry `title_bn`, `body_bn`, `published_at`, `email_queued_at`; `email_logs` carries `locale` and a JSON `payload` (the mail is rebuilt from the ids when sent or retried).
- The public online admission form and tracking token endpoint are part of B7/B8 (public API); B3 only handles applications entered by the office and their review.
- New role defaults: Admin gets every B3 permission; Principal and Vice Principal read students, guardians, attendance, notices and the e-mail log; Accountant reads student and guardian profiles. Existing databases keep their role grants — re-run the permission seeder (or tick the boxes in the matrix).

## 3C. B4 contract — lessons, homework, Student panel, communication

Conventions: paginated lists are `{data, meta}` (`?page&per_page`), everything else `{data}`; create → 201, delete → 204; business errors are `DomainException` with a `code`. `Class`/`Subject`/`Person` = `{id, name, name_bn}`; `Section` = the existing SectionBrief; attachments = the existing `DocumentResource`. `{staff}` = `admin` or `teacher`. Someone else's record is reported as 404.

Teacher scope: lessons and homework only for a class + subject + section the teacher has a subject assignment for in the current session (`not_your_subject`, 403); teachers see and change only their own records.

Dates: `due_at`, `publish_at` and `scheduled_at` without an offset are school time (`Asia/Dhaka`, `APP_TIMEZONE`).

### 3C.1 Chapters and topics (`{staff}`)
| Endpoint | Notes |
|---|---|
| `GET {staff}/chapters?school_class_id=&subject_id=` | not paginated; `Chapter` = `{id, school_class_id, subject_id, title, sort_order, topics: [{id, title, sort_order}]}`; teachers must send both filters |
| `POST {staff}/chapters` `{school_class_id, subject_id, title, sort_order?}` · `PUT {staff}/chapters/{id}` `{title, sort_order?}` · `DELETE {staff}/chapters/{id}` | delete → 409 `in_use` while lessons use it |
| `POST {staff}/chapters/{id}/topics` `{title, sort_order?}` · `PUT {staff}/topics/{id}` · `DELETE {staff}/topics/{id}` | |

Admin permission: `lessons.lessons.{read,create,update,delete}`.

Deleting a topic keeps its lessons (they stay in the chapter).

### 3C.2 Lessons
`Lesson` = `{id, title, description, status: draft|published|archived, state: draft|scheduled|published|archived, publish_at, created_at, school_class_id, subject_id, teacher_id, chapter_id, topic_id, class, subject, teacher, sections: Section[], chapter: {id,title}|null, topic: {id,title}|null, materials_count, completed_at (student/parent only), materials (detail only)}`. A future `publish_at` on a published lesson makes `state` = `scheduled`. Empty `sections` = whole class.

`Material` = `{id, type: pdf|document|image|video|youtube|drive|note|lecture_sheet, title, url, body, file: {name, mime, size}|null, sort_order, downloads_count (staff only)}`.

| Endpoint | Notes |
|---|---|
| `GET {staff}/lessons` | `?search&filter[school_class_id]&filter[subject_id]&filter[section_id]&filter[state]` |
| `POST {staff}/lessons` · `PUT {staff}/lessons/{id}` | `{school_class_id, subject_id, teacher_id (admin only, required), section_ids[], chapter_id?, topic_id?, title, description?, status, publish_at?}`; for a teacher an empty `section_ids` means all of their assigned sections |
| `GET` · `DELETE {staff}/lessons/{id}` | |
| `POST {staff}/lessons/{id}/materials` (multipart) | `{type, title, file?, url?, body?}`. File required for pdf/document/image/video/lecture_sheet (max 20480 KB; pdf: pdf; document: pdf,doc,docx,ppt,pptx,xls,xlsx,txt; image: jpg,jpeg,png,webp; video: mp4,webm; lecture_sheet: pdf,doc,docx); `url` required for youtube (youtube.com, youtu.be) and drive (drive.google.com, docs.google.com), https only; note needs `body` or a file |
| `DELETE {staff}/lessons/{id}/materials/{material}` · `GET …/{material}/download` | |
| `GET {staff}/lessons/{id}/progress` | `[{student_id, name, name_bn, roll_no, section, completed_at, downloads}]` |
| `GET student/lessons` `?search&filter[subject_id]` · `GET student/lessons/{id}` | published lessons for the student's class and section only |
| `POST` · `DELETE student/lessons/{id}/complete` | idempotent; returns the lesson |
| `GET student/lessons/{id}/materials/{material}/download` | recorded in `lesson_downloads` |
| `GET parent/children/{child}/lessons` · `…/lessons/{id}` · `…/lessons/{id}/materials/{material}/download` | same visibility as the child |

### 3C.3 Homework
`Homework` = `{id, title, description, type: homework|assignment, total_marks, due_at, allow_late, status: draft|published|closed, state: draft|scheduled|published|closed, is_overdue, publish_at, created_at, school_class_id, section_id, subject_id, teacher_id, class, section|null, subject, teacher, documents[], submissions_count (staff only), submission (student/parent only: Submission|null)}`.
`Submission` = `{id, submitted_at, body, is_late, status: submitted|checked|returned, marks, feedback, checked_at, documents[]}`.

| Endpoint | Notes |
|---|---|
| `GET {staff}/homeworks` | `?search&filter[school_class_id]&filter[subject_id]&filter[section_id]&filter[status]&filter[type]` |
| `POST {staff}/homeworks` · `PUT {staff}/homeworks/{id}` | `{school_class_id, section_id? (required for teachers), subject_id, teacher_id (admin only, required), type, title, description?, total_marks? (1–1000), due_at, allow_late, status, publish_at?}` |
| `GET` · `DELETE {staff}/homeworks/{id}` | delete → 409 `in_use` once there are submissions |
| `POST {staff}/homeworks/{id}/documents` (multipart `file`, `title?`) · `DELETE …/documents/{document}` · `GET …/documents/{document}/download` | 5 MB; pdf, jpg, jpeg, png, doc, docx |
| `GET {staff}/homeworks/{id}/submissions` | every targeted student: `[{student_id, name, name_bn, roll_no, section, submission: Submission|null}]` |
| `PUT {staff}/homeworks/{id}/submissions/{submission}` | `{status: checked|returned, marks? (≤ total_marks), feedback?}` |
| `GET {staff}/homeworks/{id}/submissions/{submission}/documents/{document}/download` | |
| `GET student/homeworks` `?filter[subject_id]&filter[pending]=1` · `GET student/homeworks/{id}` | published homework for the student's class and section |
| `POST student/homeworks/{id}/submit` (multipart `body?`, `files[]?` max 5) | body or a file required; resubmitting is allowed until it is checked; 409 `homework_closed` (closed, or past due without `allow_late`), 409 `submission_locked` (already checked) |
| `GET student/homeworks/{id}/documents/{document}/download` · `GET student/homeworks/{id}/submission/documents/{document}/download` | own submission only |
| `GET parent/children/{child}/homeworks` · `…/homeworks/{id}` · `…/homeworks/{id}/documents/{document}/download` | read only |

Admin permission: `lessons.homeworks.{read,create,update,delete}`.

Homework and submission documents have no `download_url`; clients build the paths above. A resubmission replaces the text, and new files replace the old ones; marks are cleared and earlier feedback is kept. Extra 422 codes: `chapter_mismatch`, `topic_mismatch`, `section_class_mismatch`, `marks_too_high`.

### 3C.4 Student panel and parent additions
| Endpoint | Response |
|---|---|
| `GET student/dashboard` | `{student: {id,name,name_bn,student_uid,photo_url}, enrollment, today_routine: [], attendance: {month, percentage, counts}, pending_homework, notices: [], events: []}` |
| `GET student/profile` | the student resource with `enrollment` and `guardians` (read only) |
| `GET student/subjects` | `[{subject, is_optional, is_fourth, teachers: Person[]}]` |
| `GET student/routine?date=` · `GET parent/children/{child}/routine?date=` | the same week shape as `GET teacher/routine`, for the section |
| `GET student/attendance?month=YYYY-MM` | the same shape as `GET parent/children/{child}/attendance` |
| `GET student/notices` · `…/notices/{id}/documents/{document}/download` | as the parent notice endpoints |
| `GET student/events` · `GET parent/events` | `[{id, title, title_bn, description, type, start_date, end_date}]` (published, current and upcoming) |
| `GET parent/children/{child}/teachers` | `[{teacher: Person, user_id, subjects: Subject[], is_class_teacher}]` |

### 3C.5 Student leave
`StudentLeave` = the existing leave resource plus `student: {id, name, name_bn, roll_no, section}`. Body `{leave_type, from_date, to_date, reason}`; overlaps → `leave_overlap`.

| Endpoint | Notes |
|---|---|
| `GET` · `POST student/leave-applications` · `POST student/leave-applications/{id}/cancel` | own |
| `GET` · `POST parent/leave-applications` (plus `student_id`) · `POST parent/leave-applications/{id}/cancel` | linked children only |
| `GET teacher/student-leaves` `?filter[status]` · `PUT teacher/student-leaves/{id}` `{status: approved|rejected, review_note?}` | class teacher's own sections |
| `GET admin/student-leaves` · `PUT admin/student-leaves/{id}` | `students.leaves.{read,update}` |

The existing teacher-leave endpoints return teacher applications only.

Leave types and date rules are those of teacher leave (`from_date` today or later). Students and parents list and cancel only what they filed; the overlap check is per student, whoever filed. `GET admin/student-leaves` accepts `?search&filter[status]&filter[leave_type]&filter[student_id]` and has no `GET {id}`. Both review lists are ordered by `from_date`, latest first (then newest application); the applicant's own lists stay newest application first.

### 3C.6 Complaints and feedback
`Complaint` = `{id, category: complaint|feedback, subject, body, status: open|in_review|resolved|closed, response, responded_at, created_at, user: {id, name, role}, student|null, responder|null}`.

| Endpoint | Notes |
|---|---|
| `GET` · `POST` · `GET {id}` on `student/complaints` and `parent/complaints` | `{category, subject, body, student_id? (parent)}`; own only |
| `GET admin/complaints` `?search&filter[status]&filter[category]` · `GET` · `PUT admin/complaints/{id}` `{status, response?}` | `communication.complaints.{read,update}` |

### 3C.7 Messages (parent ↔ teacher)
Only between a guardian and a teacher of that child (`not_a_contact`, 403). `{p}` = `teacher` or `parent`.

| Endpoint | Notes |
|---|---|
| `GET {p}/messages/contacts` | `[{user_id, name, student: {id,name,name_bn}, subjects: Subject[], is_class_teacher, relation}]` (`subjects`/`is_class_teacher` for parents, `relation` for teachers) |
| `GET {p}/messages` | threads: `[{id, subject, with: {user_id, name}, student, last_body, last_at, unread}]` |
| `POST {p}/messages` `{recipient_user_id, student_id, subject, body}` | → thread detail |
| `GET {p}/messages/{id}` | `{id, subject, with, student, messages: [{id, body, sent_at, mine, read_at}]}`; marks incoming messages read |
| `POST {p}/messages/{id}/reply` `{body}` | → thread detail |

Thread `unread` is a count, contacts also carry `name_bn`, and creating or replying returns 201 with the thread. Complaint `user.role` is `student` or `guardian`. Lists of leave, complaints, threads, meetings, class notices and notices are paginated; contacts, events, subjects and a child's teachers are not. In a section routine a substituted class has status `substituted_out` with `substitute` and `regular_teacher`.

### 3C.8 Parent-teacher meetings and teacher class notices
`Meeting` = `{id, title, description, scheduled_at, ends_at, location, mode: in_person|online, meeting_url, status: scheduled|completed|cancelled, teacher: Person|null, student: Person|null}`. A meeting without a student is for every parent; without a teacher, for every teacher.

| Endpoint | Notes |
|---|---|
| `GET` · `POST` · `GET {id}` · `PUT {id}` · `DELETE admin/meetings` | `{title, scheduled_at, ends_at?, location?, mode, meeting_url? (required online), description?, teacher_id?, student_id?, status}`; `communication.meetings.*` |
| `GET parent/meetings` · `GET teacher/meetings` | the ones that concern the signed-in user |
| `GET teacher/class-notices` · `POST teacher/class-notices` `{section_id, title, title_bn?, body, body_bn?}` · `DELETE teacher/class-notices/{id}` | teacher's own sections; published at once, no e-mail; `Notice` shape |


## 3D. B5 contract — exams, marks, results, certificates

Conventions as in 3C: paginated lists are `{data, meta}`, everything else `{data}`; create → 201, delete → 204; business errors are `DomainException` with a `code`; someone else's record is 404. `Ref` = `{id, name, name_bn}`; `Section` = the existing SectionBrief. **Marks, points and GPA are strings** (`"72.00"`, `"4.50"`); dates `YYYY-MM-DD`; `start_time` `HH:MM`.

Statuses: exam `draft → scheduled → published`; marks `draft → submitted → verified → approved`; result `draft → approved → published`.

Out of scope here: PDF files (the screens are print-friendly; PDF files arrive in B7, see §3F.5).

### 3D.1 Exam types and exams (`/admin`, `exams.setup.*`)

| Method & path | Request → response |
|---|---|
| `GET\|POST /exam-types`, `PUT\|DELETE /exam-types/{id}`, `GET /options/exam-types` | `{name, name_bn?, code, sort_order?, is_active?}`; delete blocked while exams use it (`in_use`) |
| `GET /exams` (`search`, `filter[academic_session_id\|exam_type_id\|status]`), `GET /options/exams` | Exam |
| `POST /exams`, `PUT /exams/{id}` | `{academic_session_id, exam_type_id, name, name_bn?, start_date, end_date, class_ids[]}`; name unique per session among live exams. Session cannot change after subjects exist; a class with subjects cannot be removed (`exam_class_in_use`) |
| `GET /exams/{id}` · `DELETE /exams/{id}` (`exams.setup.delete`; `exam_has_marks` once marks exist) | Exam |
| `POST /exams/{id}/status` | `{status: draft\|scheduled}`; `scheduled` needs at least one subject (`exam_no_subjects`); back to `draft` only while no marks exist |
| `GET /exams/{id}/subjects` (`filter[school_class_id]`) | list of ExamSubject |
| `GET /exams/{id}/subjects/defaults?school_class_id=` | suggested rows from class-subjects: `[{subject: Ref, total_marks, pass_marks}]` (100/33 when unset) |
| `PUT /exams/{id}/subjects` | `{school_class_id, subjects: [{subject_id, exam_date?, start_time?, duration_minutes?, classroom_id?, total_marks, pass_marks, written_max?, mcq_max?, practical_max?, viva_max?, assignment_max?, attendance_max?}]}` replaces that class's rows. Component maxima must add up to `total_marks` (all zero ⇒ `written_max = total_marks`); `pass_marks ≤ total_marks`; date inside the exam dates; two subjects of one class cannot overlap (`exam_time_clash`); a room cannot hold two overlapping papers of different time slots (`exam_room_clash` when the same classroom overlaps for the same class or another exam). Removing a subject that has marks → `exam_subject_has_marks`; component maxima cannot drop below entered marks |
| `GET /exams/{id}/seat-plan` (`classroom_id?`) | `[{id, classroom: {id, name, room_no}, seat_no, student: {id, name, name_bn, student_uid}, class: Ref, section: Section, roll_no}]` |
| `POST /exams/{id}/seat-plan/generate` · `DELETE /exams/{id}/seat-plan` (`exams.setup.update`) | `{school_class_ids[], classroom_ids[]}` fills rooms in order up to `capacity` (a room without capacity → `classroom_no_capacity`); replaces the plan of those classes; `not_enough_seats` |
| `GET\|POST /exams/{id}/invigilators`, `DELETE /exams/{id}/invigilators/{invigilator}` | `{classroom_id, teacher_id, date, exam_subject_id?}`; a teacher cannot be in two rooms at an overlapping time (`invigilator_clash`; without times, the same date clashes) |

**Exam** = `{id, name, name_bn, exam_type: Ref, academic_session: {id, name}, start_date, end_date, status, classes: Ref[], subjects_count?, created_at}`.
**ExamSubject** = `{id, exam_id, class: Ref, subject: {id, name, name_bn, code}, exam_date, start_time, duration_minutes, classroom: {id, name, room_no}|null, total_marks, pass_marks, written_max, mcq_max, practical_max, viva_max, assignment_max, attendance_max}`.

**Exam schedule e-mail** (B8): `POST /admin/exams/{id}/email-schedule` (`exams.setup.update`) → `202 {data: {queued, skipped}}`. Queues `exam_schedule` to each student with a login and each guardian who accepts e-mail, with that student's dated papers. Only while the exam is `scheduled` (409 `exam_not_scheduled`); 422 `exam_no_dates`. Pressing it again skips recipients whose papers are unchanged; changed schedules and failed messages are queued again. Every outgoing e-mail uses the SMTP server saved in the `mail` settings; without a saved host the `.env` mailer is used.

### 3D.2 Marks (`{staff}` = `admin` with `exams.marks.*`, or `teacher`)

| Method & path | Notes |
|---|---|
| `GET {staff}/marks/exams` | exams that are `scheduled` or `published`, newest first (a teacher only gets exams with papers of their subjects): `[{id, name, name_bn, status}]` |
| `GET {staff}/marks/papers?exam_id=` | `[{exam_subject: ExamSubject, section: Section, candidates, entered, status: none\|draft\|submitted\|verified\|approved\|mixed}]`, one row per paper and section; a teacher only gets sections and subjects they are assigned to in the current session |
| `GET {staff}/marks/grid?exam_subject_id=&section_id=` | `{exam: {id, name, name_bn, status}, exam_subject, section, status, can_edit, students: [{student_enrollment_id, student_id, name, name_bn, student_uid, roll_no, written, mcq, practical, viva, assignment, attendance, total, is_absent, status}]}`; a student without a mark has `status: null` |
| `PUT {staff}/marks` | `{exam_subject_id, section_id, submit?: bool, marks: [{student_enrollment_id, is_absent?, written?, mcq?, practical?, viva?, assignment?, attendance?}]}` → grid. A component above its maximum, or sent for a component whose maximum is 0, is a `422`; absent ⇒ no components, total 0. `submit: true` requires every candidate to be entered or absent (`marks_incomplete`) |
| `POST admin/marks/verify\|approve\|reopen` | `{exam_subject_id, section_id}` → grid. verify (`exams.marks.verify`): submitted → verified; approve (`exams.marks.approve`): verified → approved; reopen (`exams.marks.approve`): any → draft. `marks_wrong_status` when there is nothing in the required status |

Teachers (`teacher/marks`) may edit only `draft` rows of their own papers (`marks_locked`, `not_your_subject`). Admins with `exams.marks.update` may edit `draft` and `submitted`. A `published` exam is locked for everyone (`exam_published`) until its results are reopened; a `draft` exam takes no marks (`exam_not_scheduled`). Candidates = `App\Services\Exams\ExamCandidates`. Every status change is logged.

### 3D.3 Exam routine in the panels (only `scheduled` and `published` exams)

| Method & path | Response |
|---|---|
| `GET student/exams` · `GET parent/children/{child}/exams` | `[{id, name, name_bn, status, start_date, end_date, papers: [{subject: {id,name,name_bn,code}, exam_date, start_time, duration_minutes, classroom: {name, room_no}|null, total_marks, pass_marks}], seat: {classroom: {name, room_no}, seat_no}|null}]` — only the child's own class and subjects |
| `GET teacher/exams` | invigilation duties: `[{id, exam: Ref, date, start_time, duration_minutes, classroom: {name, room_no}, subject: Ref|null}]` |

### 3D.4 Grade scales (`/admin/grade-scales`, `results.grading.*`)

`GET` (list), `GET/{id}`, `POST`, `PUT/{id}`, `DELETE/{id}`: `{name, is_default?, optional_subject_threshold_point, is_active?, ranges: [{grade, min_percent, max_percent, grade_point, remark?}]}`. Ranges must not overlap, must start at 0 and reach 100, gaps larger than 0.01 are rejected, and at least one range has point 0 and one has a point above 0. Exactly one scale is the default. A scale used by results cannot be changed or deleted (`grade_scale_in_use`; renaming and the default flag stay editable).

### 3D.5 Calculation rules (pure `GradeCalculator`)

* percent = total / full marks × 100, truncated to 2 decimals; the band is the highest `min_percent ≤ percent`.
* A paper passes when the student is present and total ≥ `pass_marks`; a failed paper is `F` / 0.00. A passed paper whose band has point 0 gets the lowest passing band.
* GPA = (Σ compulsory points + max(0, fourth-subject point − threshold)) / number of compulsory subjects, rounded to 2 decimals and capped at the scale's top point. Only the enrollment's **fourth** subject is optional; failing it does not fail the student.
* Any failed or absent compulsory paper ⇒ GPA 0.00, grade `F`, `fail` (`absent` when every paper was missed).
* Overall grade = the highest band whose point ≤ GPA.
* Positions: passed students only, by GPA then total marks, ties share a position (1, 1, 3): within class, section, and class + group (null without a group).

### 3D.6 Results (`/admin/results`, `results.processing.*`)

| Method & path | Notes |
|---|---|
| `GET /results/exams` | `scheduled`/`published` exams: `[{id, name, name_bn, status, academic_session: {id,name}, classes: Ref[]}]` |
| `GET /results/{exam}/summary` | `[{class: Ref, candidates, processed, passed, failed, absent, status: none\|draft\|approved\|published, pending: [{subject: Ref, section: Section, status}]}]` |
| `POST /results/{exam}/process` (`create`) | `{school_class_id?}`; every paper of every candidate must be `approved` (`marks_not_approved`), replaces draft/approved rows, needs a default scale (`no_grade_scale`); `exam_published` if already published |
| `POST /results/{exam}/approve` (`approve`) | draft → approved (`results_not_processed`) |
| `POST /results/{exam}/publish` (`publish`) | every exam class must be approved (`results_not_approved`); results → published, exam → published, e-mails queued to students and guardians who accept e-mail |
| `POST /results/{exam}/reopen` (`publish`) | `{reason}`; results → draft, exam → scheduled; logged with the reason |
| `GET /results/{exam}` (`filter[school_class_id\|section_id\|result_status]`, `search`) | paginated ResultBrief |
| `GET /results/{exam}/merit-list?school_class_id=&section_id=&academic_group_id=` | ResultBrief ordered by position (passed students) |
| `GET /results/records/{id}` | Marksheet |
| `GET /results/students/{student}` | ResultBrief history of one student (all statuses) |

**ResultBrief** = `{id, exam: {id, name, name_bn}, student: {id, name, name_bn, student_uid}, roll_no, class: Ref, section: Section, group: Ref|null, total_marks, gpa, grade, result_status, failed_subject_count, class_position, section_position, group_position, status, published_at}`.
**Marksheet** = ResultBrief + `{academic_session: {id,name}, subjects: [{subject: {id,name,name_bn,code}, is_optional, is_absent, full_marks, total_marks, components: {written, mcq, practical, viva, assignment, attendance}, grade, grade_point, is_pass}], institution: {name, name_bn, address, phone, email}}`.

Panels (published results only, anything else 404): `GET student/results`, `GET student/results/{id}`, `GET parent/children/{child}/results`, `GET parent/children/{child}/results/{id}`; `GET teacher/results/exams` and `GET teacher/results?exam_id=&section_id=` (published, sections the teacher is assigned to in the exam's session).

### 3D.7 Certificates and ID cards

| Method & path | Notes |
|---|---|
| `GET\|POST /admin/certificate-templates`, `GET\|PUT\|DELETE /admin/certificate-templates/{id}` (`certificates.templates.*`) | `{type, name, title, title_bn?, body, body_bn?, signatory_title?, is_active?}`; plain text with `{{placeholders}}` (unknown placeholder → 422); delete blocked once used (`in_use`). `GET /admin/certificate-templates/placeholders` → `{type: [names]}` |
| `GET /admin/certificates` (`filter[type\|status]`, `search` = number or holder name) · `GET /admin/certificates/{id}` (`certificates.issued.read`) | Certificate |
| `POST /admin/certificates` (`certificates.issued.create`) | `{certificate_template_id, subject_type: student\|teacher, subject_id, issued_date, transfer_reason?, destination_school?, remarks?}`; number `TC-2026-0001` / `TST-…` / `CHR-…` from `NumberGenerator`; the rendered text is stored. Testimonial, TC and character certificates are for students. TC needs an outward transfer (`student_not_transferred`), one live TC per student (`certificate_exists`) and sets `student_transfers.certificate_id` |
| `POST /admin/certificates/{id}/revoke` (`certificates.issued.update`) | `{reason}`; no delete |
| `GET /admin/id-cards/students?section_id=\|student_id=` · `GET /admin/id-cards/teachers?teacher_id=` (`certificates.id_cards.read`) | `{institution, cards: [{id, name, name_bn, id_no, class?, section?, roll_no?, session?, designation?, blood_group, phone, photo_url}]}` |
| `GET student/certificates`, `GET student/certificates/{id}`, `GET student/id-card`, `GET teacher/id-card`, `GET parent/children/{child}/certificates`, `GET parent/children/{child}/certificates/{id}` | own, `issued` only; id-card = `{institution, cards: [one]}` |
| `GET student/documents`, `GET student/documents/{id}/download` | the student's own uploaded documents (existing DocumentResource) |

**Certificate** = `{id, certificate_no, type, status, issued_date, holder: {type, id, name, name_bn, id_no}, title, title_bn, body, body_bn, signatory_title, revoked_reason, institution}`.

### 3D.8 B5 implementation notes (what the code does beyond the contract above)

Status: **implemented in B5**.

* State errors are `409`, input errors `422`, `not_your_subject` `403`. Further codes: `exam_session_locked`, `exam_class_invalid`, `exam_not_scheduled`, `class_not_in_exam`, `no_candidates`, `results_outdated` (marks changed after processing), `grade_scale_default_required`, `section_not_found`, `template_not_issuable`, `template_inactive`, `students_only`, `already_revoked`. `exam_published` also blocks exam edits, delete, status, seat plan and invigilators.
* Exam dates that would leave a paper outside them → `422` on `start_date`. A paper's subject must be one of the class's class-subjects. Two papers of a class may overlap only when their subjects belong to different groups. A room is shared only by papers of the same exam with an identical date, start and duration; a paper without a start time is not checked.
* Invigilator = `{id, exam_id, date, classroom, teacher, exam_subject: {id, subject, class, start_time, duration_minutes}|null}`; the date must be inside the exam and match the paper's date.
* `PUT {staff}/marks`: a locked row anywhere in the payload rejects the whole save (`marks_locked`), so send editable rows only. A row with nothing entered deletes its draft. A submitted row cannot be left incomplete.
* Reopening marks deletes that class's unpublished results. A teacher's marks screens cover current-session exams only; `teacher/exams` returns at most 200 duties, newest first.
* `process`, `approve`, `publish` and `reopen` return the per-class summary. `GET admin/grade-scales` is paginated and each scale has `in_use`. A scale is also rejected when a higher mark range has a lower point.
* A student whose only paper is the fourth subject is graded on it as a normal paper.
* ID cards: `class` is `{id, name, name_bn}`, `section` and `session` are `{id, name}`.
* New e-mail type `result_published`.

## 3E. B6 contract — fees, expenses, teacher salary, school events

Conventions as in 3C/3D: paginated lists are `{data, meta}`, everything else `{data}`; create → 201, delete → 204; business errors are `DomainException` with a `code` (state errors 409, input errors 422); someone else's record is 404. `Ref` = `{id, name, name_bn}`. **Money is a string** (`"1500.00"`), dates `YYYY-MM-DD`, months `YYYY-MM`, date-times ISO 8601 in school time. `Method` = `cash|bank|bkash|nagad|rocket` (manual recording only; no gateway). `StudentBrief` = `{id, name, name_bn, student_uid}`; `UserBrief` = `{id, name}`; `Institution` = the block already used by marksheets and certificates.

Excluded (spec §12/§13): online payment, gateway integration, payment method configuration, any salary screen in the Teacher panel.

### 3E.1 Fee setup (`/admin`, `fees.setup.*`)

| Method & path | Request → response |
|---|---|
| `GET\|POST /fee-types`, `GET\|PUT\|DELETE /fee-types/{id}`, `GET /options/fee-types` | `{name, name_bn?, code, frequency: one_time\|monthly\|yearly\|per_exam\|other, is_active?}`; list `search`, `filter[frequency\|is_active]`; delete blocked once used (`in_use`). Options: `[{id, label, label_bn, frequency}]` |
| `GET\|POST /fee-structures`, `GET\|PUT\|DELETE /fee-structures/{id}` | `{academic_session_id, fee_type_id, school_class_id?, academic_group_id?, amount, due_day? (1–28), is_active?}`; one row per session + type + class + group (422 on `fee_type_id`); `filter[academic_session_id\|fee_type_id\|school_class_id]` |
| `GET\|POST /discounts`, `GET\|PUT\|DELETE /discounts/{id}`, `GET /options/discounts` | `{name, name_bn?, kind: discount\|scholarship\|waiver, calc: fixed\|percent, value, is_active?}`; percent ≤ 100. Options: `[{id, label, label_bn, calc, value, kind}]` |
| `GET\|POST /fine-rules`, `GET\|PUT\|DELETE /fine-rules/{id}` | `{fee_type_id?, calc: per_day\|fixed, amount, grace_days?, max_amount?, is_active?}`; one active rule per fee type and one active general rule (422) |
| `GET\|POST /fee-overrides`, `PUT\|DELETE /fee-overrides/{id}` (student-wise amount) | `{student_id, academic_session_id, fee_type_id, amount, reason?}`; `0` = exempt; `filter[student_id\|academic_session_id]` |
| `GET\|POST /student-discounts`, `PUT\|DELETE /student-discounts/{id}` | `{student_id, discount_id, academic_session_id, fee_type_id?, valid_from?, valid_to?, remarks?}`; `fee_type_id` is required when the discount is `fixed`; `filter[student_id\|academic_session_id\|discount_id]` |

* **FeeType** = `{id, name, name_bn, code, frequency, is_active}`
* **FeeStructure** = `{id, academic_session: {id, name}, fee_type: {id, name, name_bn, frequency}, class: Ref|null, group: Ref|null, amount, due_day, is_active}`
* **Discount** = `{id, name, name_bn, kind, calc, value, is_active}` · **FineRule** = `{id, fee_type: Ref|null, calc, amount, grace_days, max_amount, is_active}`
* **FeeOverride** = `{id, student: StudentBrief, academic_session: {id,name}, fee_type: Ref, amount, reason}`
* **StudentDiscount** = `{id, student: StudentBrief, discount: {id, name, name_bn, kind, calc, value}, academic_session: {id,name}, fee_type: Ref|null, valid_from, valid_to, remarks, approved_by: UserBrief|null}`

Amount for a student and fee type: student override, else the structure for class + group, else class, else group, else the general one. No amount → the student is skipped.

### 3E.2 Invoices (`/admin`, `fees.invoices.*`)

| Method & path | Request → response |
|---|---|
| `POST /invoices/preview` · `POST /invoices/generate` (`create`) | `{academic_session_id, fee_type_ids[], school_class_id?, section_id?, student_id?, billing_month?, issue_date, due_date}`; `billing_month` is required when a monthly type is chosen. preview → `{students, billable, subtotal, discount_total, total, skipped_count, skipped: [{student: StudentBrief, reason: already_billed\|no_amount}] (first 100)}`; generate → 201 with the same plus `{created, advance_applied}` |
| `GET /invoices` | `search` (number, student name, ID), `filter[academic_session_id\|school_class_id\|section_id\|student_id\|status\|billing_month\|overdue]` → InvoiceBrief |
| `GET /invoices/{id}` | Invoice |
| `POST /invoices/{id}/cancel` (`update`) | `{reason}`; blocked once money is recorded against it (`invoice_has_payments`) |
| `POST /invoices/{id}/waive-fine` (`update`) | `{reason}`; removes the unpaid fine and stops new fines on this invoice |

* **InvoiceBrief** = `{id, invoice_no, student: StudentBrief, class: Ref, section: {id, name}, roll_no, academic_session: {id, name}, billing_month, issue_date, due_date, subtotal, discount_total, fine_total, total, paid_total, due_total, pending_total, status: unpaid|partial|paid|cancelled, is_overdue}`
* **Invoice** = InvoiceBrief + `{items: [{id, fee_type: Ref, description, amount, discount, fine, net}], payments: [{id, payment_no, receipt_no, payment_date, method, status, amount}], notes, fine_waived, cancel_reason, institution}` (`payments[].amount` = the part allocated to this invoice)

A student is never billed twice for the same monthly type and month, the same yearly type in a session, or a one-time type; `per_exam`/`other` cannot repeat with the same issue date. Cancelled invoices do not count. Existing advance money is applied to new invoices.

### 3E.3 Payments (`/admin`, `fees.payments.*`)

| Method & path | Request → response |
|---|---|
| `GET /payments` | `search` (payment no, receipt no, transaction ref, student), `filter[status\|method\|student_id\|date_from\|date_to]` → Payment |
| `GET /payments/{id}` | Payment |
| `POST /payments` (`create`) | `{student_id, payment_date, amount, method, transaction_ref?, bank_name?, note?, allocations?: [{fee_invoice_id, amount}], approve_now?}` → 201 Payment. `transaction_ref` is required unless cash and must be unique per method (`duplicate_transaction`). Without `allocations` the oldest dues are paid first; money left over is an advance. `approve_now` needs `fees.payments.approve` |
| `POST /payments/{id}/verify` (`verify`) | pending → verified |
| `POST /payments/{id}/approve` (`approve`) | verified → approved; sets `receipt_no`, updates the invoices, e-mails a confirmation |
| `POST /payments/{id}/reject` (`verify`) | `{reason}`; pending or verified → rejected |
| `GET /payments/{id}/receipt` (`read`) | approved payments only (`payment_not_approved`) → Receipt |

* **Payment** = `{id, payment_no, receipt_no, student: StudentBrief, payment_date, amount, allocated_amount, advance_amount, refunded_amount, method, transaction_ref, bank_name, note, status: pending|verified|approved|rejected, received_by: UserBrief, verified_by: UserBrief|null, verified_at, approved_by: UserBrief|null, approved_at, rejected_reason, created_at, allocations: [{fee_invoice_id, invoice_no, billing_month, amount, invoice_due_total}]}`
* **Receipt** = `{institution, payment: Payment, student: StudentBrief & {class: Ref|null, section: {id,name}|null, roll_no}, lines: [{invoice_no, billing_month, description, amount}], balance_due}`

### 3E.4 Refunds (`/admin`, `fees.refunds.*`)

`GET /refunds` (`filter[status|student_id]`) · `POST /refunds` (`create`) `{payment_id, fee_invoice_id?, amount, reason}` (approved payments; not more than what is left, `refund_too_high`; without an invoice only the advance can be returned) · `POST /refunds/{id}/approve` · `POST /refunds/{id}/reject` `{reason}` · `POST /refunds/{id}/pay` `{refunded_at?}` (all `approve`). Paying a refund gives the invoice its due back.

**Refund** = `{id, payment: {id, payment_no, receipt_no}, student: StudentBrief, invoice: {id, invoice_no}|null, amount, reason, status: requested|approved|rejected|paid, requested_by: UserBrief, approved_by: UserBrief|null, rejected_reason, refunded_at, created_at}`

### 3E.5 History, dues, summary (`/admin`)

| Method & path | Response |
|---|---|
| `GET /fees/students/{student}` (`fees.invoices.read`) | StudentFees |
| `GET /fees/dues` (`fees.invoices.read`) | `filter[academic_session_id\|school_class_id\|section_id\|overdue]`, `search` → `[{student: StudentBrief, class: Ref|null, section: {id,name}|null, roll_no, invoices, due, overdue, oldest_due_date}]`, `meta.totals: {due, overdue}` |
| `POST /fees/dues/remind` (`fees.invoices.update`) | `{student_ids[]}` → `{queued}` (e-mails to guardians and students who accept e-mail) |
| `GET /fees/summary` (`fees.payments.read`) | `{collected_today, collected_month, pending_count, pending_amount, due_total, overdue_total}` |

**StudentFees** = `{student: StudentBrief & {class, section, roll_no}, summary: {billed, discount, fine, paid, due, overdue, advance, pending}, invoices: InvoiceBrief[], payments: Payment[], overrides: FeeOverride[], discounts: StudentDiscount[]}`

Panels (the signed-in student, or a guardian's own child; no `overrides`/`discounts`, no rejected payments or cancelled invoices): `GET student/fees` · `GET student/fees/invoices/{id}` · `GET student/fees/receipts/{payment}` · `GET parent/children/{child}/fees` · `…/fees/invoices/{id}` · `…/fees/receipts/{payment}`.

Fines: days late = max(0, as-of − due date − grace days). `per_day` = amount × days late, `fixed` = amount once; capped at `max_amount`. A rule for a fee type applies to that item; the general rule applies once per invoice, only when no item has its own rule. Fines are refreshed daily (`fees:apply-fines`) and as of the payment date when money is recorded or approved.

### 3E.6 Expenses (`/admin/expenses`, `fees.expenses.*`)

`GET` (`search`, `filter[category|method|date_from|date_to]`, `meta.total_amount`) · `POST` · `GET|PUT|DELETE /{id}`: `{title, category: salary|utilities|maintenance|supplies|events|transport|other, amount, expense_date, method, reference?, note?}`. Salary payments create an expense by themselves; those cannot be edited or deleted (`expense_locked`).

**Expense** = `{id, title, category, amount, expense_date, method, reference, note, source: salary_payment|null, created_by: UserBrief|null}`

### 3E.7 Teacher salary (`/admin` only)

| Method & path | Request → response |
|---|---|
| `GET /options/salary-teachers` (`salary.structures.read`) | `[{id, label, label_bn, employee_id}]` |
| `GET\|POST /salary-structures`, `GET\|PUT\|DELETE /salary-structures/{id}` (`salary.structures.*`) | `{teacher_id, basic_salary, house_rent?, medical_allowance?, other_allowance?, effective_from, is_active?}`; `search`, `filter[teacher_id\|is_active]` |
| `GET\|POST /salary-adjustments`, `PUT\|DELETE /salary-adjustments/{id}` (`salary.structures.*`) | `{teacher_id, month, type: bonus\|festival_bonus\|deduction, amount, reason?}`; `filter[month\|teacher_id\|type]`; locked once that month's sheet is approved or paid (`salary_sheet_locked`) |
| `POST /salary-adjustments/bulk` (`salary.structures.create`) | `{month, type, calc: fixed\|percent_of_basic, value, reason?}` → `{created, skipped}` for every teacher with a structure |
| `GET /salary-sheets` (`salary.sheets.read`) | `filter[month\|status\|teacher_id]`, `search`, `meta.totals: {net, paid, due}` |
| `POST /salary-sheets/generate` (`salary.sheets.create`) | `{month, teacher_ids?}` → `{created, updated, skipped: [{teacher: TeacherBrief, reason: no_structure\|locked}]}`; `generated` and `cancelled` sheets are recalculated, approved and paid ones never change |
| `POST /salary-sheets/approve` (`salary.sheets.approve`) | `{ids[]}` → `{approved}` (`salary_wrong_status` when none is `generated`) |
| `POST /salary-sheets/{id}/cancel` (`salary.sheets.create`; `salary.sheets.approve` for an approved sheet) | only without payments (`salary_has_payments`) |
| `GET /salary-sheets/{id}` (`salary.sheets.read`) | Payslip |
| `POST /salary-sheets/{id}/payments` (`salary.payments.create`) | `{amount, payment_date, method, reference?}` → 201 Payslip; approved sheets only (`salary_not_approved`), not above the due (`salary_overpaid`); the sheet becomes `paid` when settled |
| `GET /salary-payments` (`salary.payments.read`) | `filter[month\|teacher_id\|method]`, `search`, `meta.total_amount` |

* **TeacherBrief** = `{id, name, name_bn, employee_id, designation}`
* **SalaryStructure** = `{id, teacher: TeacherBrief, basic_salary, house_rent, medical_allowance, other_allowance, gross, effective_from, is_active}`
* **SalaryAdjustment** = `{id, teacher: TeacherBrief, month, type, amount, reason}`
* **SalarySheet** = `{id, teacher: TeacherBrief, month, basic, house_rent, medical, other_allowance, bonus, festival_bonus, deduction, gross, net, paid_total, due_total, status: generated|approved|paid|cancelled, approved_by: UserBrief|null, approved_at}`
* **Payslip** = SalarySheet + `{payments: SalaryPayment[], adjustments: SalaryAdjustment[], institution}`
* **SalaryPayment** = `{id, sheet: {id, month}, teacher: TeacherBrief, amount, payment_date, method, reference, paid_by: UserBrief|null}`

`gross` = basic + allowances + bonus + festival bonus; `net` = gross − deduction (never below 0). The structure used is the latest active one with `effective_from` on or before the end of the month.

### 3E.8 School events (spec §18)

Separate from the academic calendar: `GET student/events` and `parent/events` keep returning calendar entries, so the panel paths here are `school-events`.

| Method & path | Request → response |
|---|---|
| `GET /admin/events` (`events.events.read`) | `search`, `filter[category\|is_published\|when=upcoming\|past]` → SchoolEvent |
| `GET /admin/events/{id}` · `POST /admin/events` · `PUT\|POST /admin/events/{id}` · `DELETE` | multipart: `{title, title_bn?, description, description_bn?, category: sports\|cultural\|educational\|other, start_at, end_at?, location?, is_public?, image? (jpg/png/webp, ≤ 5 MB), remove_image?}` |
| `POST /admin/events/{id}/publish` · `/unpublish` (`events.events.update`) | |
| `POST /admin/events/{id}/announce` (`events.events.update` **and** `communication.notices.create`) | "event notice": `{audience: all\|students\|teachers\|guardians, send_email?}` → `{notice_id}`; published events only (`event_not_published`) |
| `GET {student\|teacher\|parent}/school-events?when=upcoming\|past` · `/{id}` | published only; paginated; default `upcoming` |

**SchoolEvent** = `{id, title, title_bn, description, description_bn, category, start_at, end_at, location, image_url, is_public, is_published, created_at}`

### 3E.9 Permissions and roles

`fees.setup.{read,create,update,delete}`, `fees.invoices.{read,create,update}`, `fees.payments.{read,create,verify,approve}`, `fees.refunds.{read,create,approve}`, `fees.expenses.{read,create,update,delete}`, `salary.structures.{read,create,update,delete}`, `salary.sheets.{read,create,approve}`, `salary.payments.{read,create}`, `events.events.{read,create,update,delete}`. Admin gets all of them; the accountant runs fees and salary (not salary approval); the principal reads, approves refunds and salary sheets and manages events.

### 3E.10 B6 implementation notes (what the code does beyond the contract above)

Status: **implemented in B6**.

* Further codes — 409: `invoice_cancelled`, `payment_wrong_status`, `refund_wrong_status`; 422: `invoice_not_payable`, `allocation_too_high`, `allocation_exceeds_amount`; e-mail send only: `nothing_due`. A duplicate fee structure, override or active fine rule is a validation error on `fee_type_id`.
* `payment_date` cannot be in the future. A fine is never calculated as of a date earlier than the invoice's latest approved payment, and money already paid as fine stays. An approved refund can still be rejected before it is paid.
* `due_day` on a fee structure is stored for reference; invoices take the `due_date` of the request. A discounted-to-zero invoice is created as `paid`.
* `GET /fees/summary` counts approved payments gross (refunds are not subtracted). The admin dashboard summary carries the same block as `fees` for `fees.payments.read`.
* `POST /salary-adjustments/bulk` → 201 `{created, skipped}` (both counts); `percent_of_basic` accepts up to 500. Adding, changing or deleting an adjustment recalculates that month's `generated` sheet. Salary payment and `announce` return 201.
* `GET /options/salary-teachers` rows use `id`; `GET /options/fee-types` also repeats it as `value`; in `GET /options/discounts` `value` is the discount amount or percent.
* New e-mail types `payment_confirmation` and `fee_due`.
* An API request without `Accept: application/json` now gets `401` instead of a server error.

## 3F. B7 contract — online exams, live classes, PDF/Excel reports, website management, public API

Conventions as in 3E. `{staff}` = `admin` (with the permission) or `teacher` (own class + subject of the current session). `Ref` = `{id, name, name_bn}`, `UserBrief` = `{id, name}`, `StudentBrief` = `{id, name, name_bn, student_uid}`. Date-times are ISO 8601 in school time. State errors 409, input errors 422, someone else's record 404.

Already built in B4 and counted for spec §16: online assignments/submission/evaluation (homework), recorded video classes (lesson materials) and learning progress (lesson completion). Zoom/Meet API integration is excluded (spec §16): URLs are typed in by hand.

### 3F.1 Question bank (`{staff}`, `online_exams.questions.*`)

| Method & path | Request → response |
|---|---|
| `GET\|POST {staff}/question-categories`, `PUT\|DELETE {staff}/question-categories/{id}` | `{name, subject_id?, school_class_id?}` → `{id, name, subject: Ref\|null, class: Ref\|null, questions_count, can_edit}`; the list is not paginated; delete blocked while questions use it (`in_use`) |
| `GET {staff}/questions` | `search`, `filter[question_category_id\|subject_id\|school_class_id\|type\|difficulty\|is_active]` → Question (paginated) |
| `GET\|PUT\|DELETE {staff}/questions/{id}` · `POST {staff}/questions` | `{question_category_id?, school_class_id, subject_id, type: mcq\|short, body, marks, difficulty: easy\|medium\|hard, explanation?, is_active?, options?: [{text, is_correct}]}`; an MCQ needs 2–6 options with exactly one correct |
| `GET {staff}/question-bank/options` | `{classes: [{id, name, name_bn, subjects: Ref[], sections: [{id, name}]}]}` — what this user may write questions and exams for (current session) |

**Question** = `{id, category: {id,name}|null, class: Ref, subject: Ref, type, body, marks, difficulty, explanation, is_active, options: [{id, text, is_correct}], created_by: UserBrief|null, in_use, can_edit}`. Once a student has attempted an exam with the question, its type, marks and options are locked (`question_in_use`). A teacher sees all questions of their classes and subjects but edits only their own (`not_your_question`, 403).

### 3F.2 Online exams (`{staff}`, `online_exams.exams.*`)

| Method & path | Request → response |
|---|---|
| `GET {staff}/online-exams` | `search`, `filter[status\|school_class_id\|subject_id]` → OnlineExam (paginated) |
| `GET {staff}/online-exams/{id}` | OnlineExam with `questions: [{question_id, body, type, marks, sort_order}]` |
| `POST {staff}/online-exams` · `PUT\|DELETE {staff}/online-exams/{id}` | `{school_class_id, subject_id, section_ids?: [], title, instructions?, starts_at, ends_at, duration_minutes, pass_marks, randomize_questions?, show_result?}`; no sections = the whole class; delete only without attempts (`exam_has_attempts`) |
| `PUT {staff}/online-exams/{id}/questions` | `{questions: [{question_id, marks?}]}` in the wanted order; same class and subject; `total_marks` is their sum; locked once there are attempts |
| `POST {staff}/online-exams/{id}/publish` · `/unpublish` · `/close` | publish needs a question, `pass_marks ≤ total_marks` and `ends_at` in the future; unpublish only without attempts |
| `GET {staff}/online-exams/{id}/attempts` | `[{id, student: StudentBrief, roll_no, section: {id,name}\|null, status: in_progress\|submitted\|graded, started_at, submitted_at, score, needs_grading}]` |
| `GET {staff}/online-exams/{id}/attempts/{attempt}` | `{attempt: <row above>, answers: [{question_id, body, type, marks, options: [{id,text,is_correct}], selected_option_id, answer_text, is_correct, marks_awarded}]}` |
| `PUT {staff}/online-exams/{id}/attempts/{attempt}/grade` | `{answers: [{question_id, marks_awarded}]}` short answers only, 0..marks; the attempt becomes `graded` when none is left |

**OnlineExam** = `{id, title, instructions, class: Ref, subject: Ref, sections: [{id,name}], academic_session: {id,name}, starts_at, ends_at, duration_minutes, total_marks, pass_marks, randomize_questions, show_result, status: draft|published|closed, questions_count, attempts_count, created_by: UserBrief|null, can_edit}`

MCQ answers are marked automatically on submit; an exam with only MCQs is `graded` immediately.

### 3F.3 Student online exams (`/student`)

| Method & path | Request → response |
|---|---|
| `GET /online-exams` | `[{id, title, subject: Ref, starts_at, ends_at, duration_minutes, total_marks, pass_marks, questions_count, state: upcoming\|open\|closed, attempt: {id, status, score}\|null}]` — published or closed exams of the student's class/section (history included; `score` only when `show_result` and graded) |
| `GET /online-exams/{id}` | list row + `instructions` |
| `POST /online-exams/{id}/start` | → Paper; resumes an unfinished attempt (`exam_not_open`, `already_submitted`) |
| `GET /online-exams/{id}/paper` | Paper of the unfinished attempt (404 when there is none) |
| `PUT /online-exams/{id}/answers` | autosave `{answers: [{question_id, question_option_id?, answer_text?}]}` → `{saved, seconds_left}` (`attempt_expired`) |
| `POST /online-exams/{id}/submit` | `{answers?: [...]}` → Result |
| `GET /online-exams/{id}/result` | Result |

**Paper** = `{attempt_id, exam: {id, title, instructions, total_marks, duration_minutes}, expires_at, server_time, seconds_left, questions: [{question_id, body, type, marks, options: [{id, text}], selected_option_id, answer_text}]}` — never contains the correct answer.
**Result** = `{status, submitted_at, total_marks, pass_marks, score, passed, answers: [{question_id, body, type, marks, options: [{id,text,is_correct}], selected_option_id, answer_text, is_correct, marks_awarded, explanation}]|null}` — `score`/`passed` only when `show_result` and graded; `answers` only when `show_result` **and** `ends_at` has passed.

`expires_at` = the earlier of start + duration and `ends_at`; answers are accepted until 30 seconds after it. Expired attempts are submitted on the next access and by `online-exams:close-expired` (every minute). One attempt per student.

### 3F.4 Live classes (`online_exams.live_classes.*`)

| Method & path | Request → response |
|---|---|
| `GET {staff}/live-classes` | `filter[status\|school_class_id\|when=upcoming\|past]` → LiveClass (paginated) |
| `GET\|PUT\|DELETE {staff}/live-classes/{id}` · `POST {staff}/live-classes` | `{school_class_id, section_id?, subject_id, teacher_id (admin only; a teacher is always themselves), title, description?, scheduled_at, duration_minutes?, platform: zoom\|google_meet\|other, meeting_url, meeting_password?, status?: scheduled\|live\|completed\|cancelled}`; `meeting_url` must be https |
| `GET student/live-classes?when=upcoming\|past` | own class/section; `meeting_url`/`meeting_password` are null for completed and cancelled classes |

**LiveClass** = `{id, title, description, class: Ref, section: {id,name}|null, subject: Ref, teacher: {id,name,name_bn}, scheduled_at, duration_minutes, platform, meeting_url, meeting_password, status, can_edit}`

### 3F.5 PDF downloads (mPDF, Bengali-capable; language from `Accept-Language`)

Each has the same permission/ownership rule as the JSON endpoint beside it and returns `application/pdf` as an attachment:

`admin/results/records/{id}/pdf` · `student/results/{id}/pdf` · `parent/children/{child}/results/{id}/pdf` · `admin/certificates/{id}/pdf` · `student/certificates/{id}/pdf` · `parent/children/{child}/certificates/{id}/pdf` · `admin/payments/{id}/receipt/pdf` · `student/fees/receipts/{payment}/pdf` · `parent/children/{child}/fees/receipts/{payment}/pdf` · `admin/invoices/{id}/pdf` · `student/fees/invoices/{id}/pdf` · `parent/children/{child}/fees/invoices/{id}/pdf` · `admin/salary-sheets/{id}/pdf` · `admin/id-cards/students/pdf?section_id=|student_id=` · `admin/id-cards/teachers/pdf?teacher_id=` · `student/id-card/pdf` · `teacher/id-card/pdf`

### 3F.6 Reports (`/admin/reports`, `reports.{students|attendance|exams|financial|teachers}.read`)

`GET /admin/reports` → the reports this user may run: `[{group, report, label, filters: [{name, label, type: session|class|section|exam|date|month|year|select, required, options?: [{value, label}]}]}]` (labels follow `Accept-Language`; `session`/`class`/`section`/`exam` filters come with their `options`, a section option also has `class_id`).

`GET /admin/reports/{group}/{report}?<filters>` → `{title, filters: [{label, value}], columns: [{key, label, align: left|right}], rows: [{<key>: string|number|null}], summary: [{label, value}]}`; `&format=pdf|xlsx` returns the file instead. A PDF above 2000 rows → `report_too_large` (use Excel). "Print" = the browser printing the screen.

| group/report | filters |
|---|---|
| `students/list` | `academic_session_id?`, `school_class_id?`, `section_id?`, `status?` |
| `students/class-wise` | `academic_session_id?` |
| `students/admissions` | `from`, `to` |
| `attendance/daily` | `date`, `school_class_id?` |
| `attendance/monthly` | `month`, `section_id` |
| `attendance/teachers` | `month` |
| `exams/results` | `exam_id`, `school_class_id`, `section_id?` |
| `exams/merit-list` | `exam_id`, `school_class_id`, `section_id?` |
| `financial/collection` | `from`, `to`, `method?` |
| `financial/dues` | `academic_session_id?`, `school_class_id?` |
| `financial/income` (monthly income) | `year` |
| `financial/expense` (monthly expense by category) | `year` |
| `teachers/list` | — |
| `teachers/assignments` | `academic_session_id?` |

The student marksheet "report" is `admin/results/records/{id}/pdf`.

### 3F.7 Website management (`/admin`, `website.*`)

| Method & path | Request → response |
|---|---|
| `GET website/sections` · `GET\|PUT\|POST website/sections/{key}` (`website.content.{read,update}`) | keys `home_hero, about, principal_message, academic_info, admission_info, contact`; multipart `{title, title_bn?, content, content_bn?, meta_title?, meta_description?, is_active?, image?, remove_image?}` → `{key, title, title_bn, content, content_bn, image_url, meta_title, meta_description, is_active, updated_at}` (a section that was never saved comes back empty and inactive) |
| `GET\|POST news`, `GET\|PUT\|POST\|DELETE news/{id}`, `POST news/{id}/publish`, `/unpublish` (`website.news.{read,create,update,delete}`) | `{title, title_bn?, slug?, body, body_bn?, meta_title?, meta_description?, image?, remove_image?}` → `{id, title, title_bn, slug, body, body_bn, image_url, meta_title, meta_description, is_published, published_at, created_at}` |
| `GET\|POST gallery/albums`, `GET\|PUT\|DELETE gallery/albums/{id}`, `POST gallery/albums/{id}/photos`, `DELETE gallery/albums/{id}/photos/{photo}` (`website.gallery.{read,create,update,delete}`) | album `{title, title_bn?, is_published?, sort_order?}`; photos multipart `images[]` (≤ 20, jpg/png/webp ≤ 5 MB), `caption?`. Album = `{id, title, title_bn, cover_url, is_published, sort_order, photos_count, photos?: [{id, url, caption}]}` (`photos` in the single view) |
| `GET contact-messages` (`filter[status]`, `search`), `GET contact-messages/{id}` (marks it read), `PUT contact-messages/{id}/status`, `DELETE` (`website.messages.{read,update,delete}`) | `{id, name, email, phone, subject, message, status: new\|read\|replied, created_at}` |
| `GET\|POST admission-circulars`, `GET\|PUT\|DELETE admission-circulars/{id}` (`website.circulars.{read,create,update,delete}`) | `{academic_session_id, title, title_bn?, description, description_bn?, start_date, end_date, is_active?, classes: [{school_class_id, seats?}]}` → the same with `{id, academic_session: {id,name}, classes: [{school_class_id, name, name_bn, seats}], is_open}` |

SEO defaults are the existing settings screen: a new `seo` settings group `{meta_title, meta_description, meta_keywords}`.

### 3F.8 Public API (`/api/v1/public/*`, no sign-in; read 300/min per visitor, write 5/min and 200/day per visitor)

Only published, public data; no personal details beyond what the site shows.

| Method & path | Response |
|---|---|
| `GET public/site` | `{institution: {name, name_bn, short_name, eiin, address, phone, email}, seo: {meta_title, meta_description, meta_keywords}, sections: {<key>: Section}}` (active sections only) |
| `GET public/teachers` | `[{name, name_bn, designation, department: Ref\|null, photo_url}]` active teachers |
| `GET public/classes` | `[{id, name, name_bn, stage, groups: Ref[], subjects: Ref[]}]` |
| `GET public/notices`, `/{id}`, `/{id}/documents/{document}/download` | notices that are public, published and not expired; paginated; detail has `documents: [{id, title, original_name, size}]` |
| `GET public/news`, `/{slug}` | published news, paginated |
| `GET public/events?when=upcoming\|past`, `/{id}` | events that are public and published |
| `GET public/gallery`, `/{id}` | published albums; the detail has the photos |
| `GET public/admission/circulars` | active circulars that have not ended: `[{id, title, title_bn, description, description_bn, academic_session: {id,name}, start_date, end_date, is_open, classes: [{id, name, name_bn, seats}]}]` |
| `GET public/admission/options?circular_id=` | `{classes: [{id, name, name_bn, groups: Ref[]}], shifts: Ref[]}` |
| `POST public/admission/applications` | multipart: `circular_id` + the applicant fields of the office admission request, `photo?`, `documents[]?` (≤ 5, pdf/jpg/png ≤ 5 MB), `website` (honeypot, must be empty) → 201 `{application_no, token}` and a confirmation e-mail (`circular_closed`, `class_not_in_circular`) |
| `GET public/admission/applications/{application_no}` with the tracking code in `X-Tracking-Token` (preferred: it stays out of access logs) or `?token=` | `{application_no, status, applicant_name, class: Ref, submitted_at, review_note}` (`review_note` only when rejected); a wrong or missing code is 404 |
| `POST public/contact` | `{name, email, phone?, subject, message, website}` → 201 `{received: true}` |

### 3F.9 Permissions and roles

`online_exams.{questions,exams,live_classes}.{read,create,update,delete}`, `reports.{students,attendance,exams,financial,teachers}.read`, `website.content.{read,update}`, `website.{news,gallery,circulars}.{read,create,update,delete}`, `website.messages.{read,update,delete}`. Admin: all. Principal: all reports, online exams read, website read + content update + news/gallery. Vice principal: reports except financial, online exams read, website read. Accountant: financial reports. Teachers use the teacher panel (no permission needed, scoped by assignment).

### 3F.10 Implementation notes (as built, 2026-12-10)

- Marks (`marks`, `total_marks`, `pass_marks`, `score`, `marks_awarded`) and money in report rows are decimal strings (`"5.00"`); counts and percentages are numbers.
- Correct answers appear 30 seconds after `ends_at` (the submit grace period). Closing a running exam sets `ends_at` to now.
- A teacher who sends no `section_ids` and does not teach every section of the class gets the exam saved with their own sections; a live class then needs `section_id`.
- The admin "new question / exam / live class" screens take class and subject from `question-bank/options`, so a custom role also needs `online_exams.questions.read`.
- Extra codes: 403 `not_your_subject`, `not_your_exam`, `not_your_question`, `student_profile_missing`; 409 `exam_published`, `exam_closed`, `exam_wrong_status`, `attempt_in_progress`; 422 `exam_has_no_questions`, `pass_marks_too_high`, `exam_end_in_past`, `no_current_session`, `class_not_in_circular`; 500 `upload_failed`.
- `GET /admin/reports` is guarded by `dashboard.overview.read`; the list is filtered by `reports.*`.
- The application receipt is a new e-mail type, `application_received`. It carries no applicant-typed text.
- The public form does not reject an `applicant_email` that already has an account (it would reveal registered addresses). Photo ≤ 2 MB; up to 5 documents of 5 MB.
- `public/gallery` and `public/news` are paginated; `public/teachers` lists `active` staff only.
- The Next.js server makes every call and passes the visitor's address in `X-Forwarded-For`; the API believes it only from `TRUSTED_PROXIES` (`docs/deployment.md` §6.1). Cached public reads carry none.

### 3F.11 CMS (pages & navigation) (`/admin/cms`, `cms.*`; public `GET public/cms`)

The public website keeps its built-in texts and pictures; the CMS only **overrides** them where a value is filled in ("empty means default"). The pages (14 fixed slugs, listed in `config/cms.php`) and the menu items are seeded from `database/seeders/data/cms/` (`pages/<slug>.json`, `menus.json`); the office can edit and hide them, never add or delete. `home` is locked: it cannot be hidden. Hiding a page makes the website answer 404 for it (and for its detail routes, e.g. `/news/{slug}`).

| Method & path | Request → response |
|---|---|
| `GET admin/cms/pages` (`cms.pages.read`) | `[{slug, path, title, title_bn, is_active, is_locked, contents_count, updated_at}]` ordered by `sort_order` |
| `GET admin/cms/pages/{slug}` (`cms.pages.read`) | `{slug, path, title, title_bn, meta_title, meta_title_bn, meta_description, meta_description_bn, default_banner, banner_url, is_active, is_locked, updated_at, contents: [{key, type: text\|textarea\|image, group, label, value, value_bn, default_image, image_url, sort_order}]}`; 404 for an unknown slug |
| `PUT\|POST admin/cms/pages/{slug}` (`cms.pages.update`; POST + multipart when files are sent) | `{title, title_bn?, meta_title?(160), meta_title_bn?, meta_description?(300), meta_description_bn?, is_active?, banner?, remove_banner?, contents?: [{key, value?, value_bn?, image?, remove_image?}]}` → the same as `GET` one page. Text ≤ 20000 chars, plain text only. Pictures jpg/jpeg/png/webp ≤ 5 MB. **Fields and content keys that are not sent stay unchanged**; a sent `null`/empty value clears it (the website then shows its default). 422: a `key` that is not a content of this page, `image`/`remove_image` on a text slot, `is_active: false` on a locked page |
| `GET admin/cms/menus/{location}` (`cms.nav.read`; `header` or `footer`) | tree `[{id, key, parent_id, label, label_bn, path, page_slug, is_active, sort_order, children: [...]}]` (two levels; footer top level = column headings with `path: null`) |
| `PUT admin/cms/menus/{location}` (`cms.nav.update`) | `{items: [{id, label (≤150), label_bn?, is_active?, sort_order? (0-65535)}]}` flat list; every `id` must belong to that location (422 otherwise). Path, parent and key cannot change. → the tree as `GET` |
| `POST admin/cms/reset` (`cms.pages.reset`) | `{confirm: true}` (422 without it) → `{message}`. Deletes every CMS edit and uploaded picture and re-creates all pages, contents and menu items from the default files in one transaction (the old website sections are **not** imported again). 500 `cms_defaults_missing` when the default directory holds no pages (nothing is deleted). Logged as `cms` / `reset` |

**Public** `GET public/cms` (no sign-in, `throttle:public`):
`{pages: {<slug>: {slug, path, is_active, title, title_bn, meta_title, meta_title_bn, meta_description, meta_description_bn, banner_url, default_banner, contents: {<key>: {type, value, value_bn, image_url, default_image}}}}, menus: {header: [node], footer: [node]}}`, node `{key, label, label_bn, path, children: [node]}`. A hidden page is still listed with `is_active: false` and `contents: {}` (always an object, never `[]`). Menu: only active items; an item whose `page_slug` page is hidden is dropped together with its children; a heading (`path: null`) left without children is dropped. `image_url` is an absolute URL or `null`.

Permissions: `cms.pages.{read,update,reset}`, `cms.nav.{read,update}`. **No role has them by default**: only Super Admin until they are ticked in the Roles & permissions matrix.

Setup on an existing database: `php artisan migrate`, `php artisan db:seed --class=PermissionSeeder`, `php artisan db:seed --class=CmsDefaultsSeeder`. The seeder is idempotent and never overwrites edited rows; on the first run a page that replaces an old website section (`home`, `about`, `principal-message`, `academics`, `admission`, `contact`) takes over its title, meta, text (as `body`) and picture (as `body_image`). The old `website/sections` API and table stay unchanged.

## 3G. B8 — security rules added during hardening

- An account whose `must_change_password` is true may call only `/auth/*`; every panel route answers 403 `password_change_required`.
- A non-Super-Admin cannot change, deactivate or delete an admin account holding permissions they lack: 403 `account_more_privileged`.
- Changing the SMTP host while a password is stored requires the password again (422 on `password`).
- Sign-in is also limited per address (100/min) and per login name (20 per 15 minutes); password reset also per address (20/min).
- Every API response carries `X-Content-Type-Options`, `X-Frame-Options`, `Referrer-Policy` and a deny-all `Content-Security-Policy`; responses outside `/public/*` are `Cache-Control: no-store, private`.

Dashboard (`GET admin/dashboard/summary`) added in B8, each only with its own permission: `teachers {total, active}`, `staff {total}`, `classes`, `sections`, `teacher_attendance_today`, `upcoming_exams`, `recent_admissions`.

## 4. Endpoint catalogue by module

`{r}` = resource CRUD (`index, store, show, update, destroy`). All under `/api/v1`. Permission names follow `trd.md` §5.

| Batch | Module | Endpoints |
|---|---|---|
| B1 | §1 Admin mgmt | `admin/admins {r}` · `admin/admins/{id}/status` · `admin/dashboard/summary` · `admin/settings/{group}` GET/PUT · `admin/activity-logs` (read-only) · `admin/email-logs` (stub) |
| B1 | §20 Roles & permissions | `admin/roles {r}` · `admin/permissions/catalog` · `PUT admin/roles/{id}/permissions` · `admin/users/{id}/roles` |
| B2 ✅ | §2 Academic | `admin/academic-sessions {r}` + `POST …/{id}/make-current` · `admin/shifts` · `admin/departments` · `admin/academic-groups` · `admin/classes` · `admin/sections` · `admin/classrooms` · `admin/subjects` · `admin/class-subjects` · `admin/class-teachers` · `admin/teacher-subject-assignments` · `admin/periods` · `admin/holidays` · `admin/calendar-events` · `admin/syllabi` (each `{r}`) |
| B2 ✅ | §3 Teachers | `admin/teachers {r}` (+ `qualifications`, `experiences`, `documents` sub-resources, `POST …/{id}/reset-password`) · `admin/leave-applications` + `approve/reject` · `teacher/profile`, `teacher/assignments`, `teacher/leave-applications {r}` |
| B2 ✅ | §4 Routine | `admin/routines` (grid GET/bulk PUT) · `POST admin/routines/check-conflicts` · `admin/routine-substitutions {r}` · `admin/routine-cancellations {r}` · `teacher/routine` · `admin/teachers/{id}/routine` |
| B3 | §5 Students | `admin/admission-applications {r}` + `approve/reject` · `admin/students {r}` · `…/{id}/documents` · `GET admin/students/promotion/preview` · `POST admin/students/promotion` · `POST admin/students/{id}/transfer` (details in §3B; the ID card comes with certificates in B5) |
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
