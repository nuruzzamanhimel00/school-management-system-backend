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

`GET /teacher/attendance/students/sheet`, `POST /teacher/attendance/students` (class teacher of the section for daily attendance; a subject assignment for subject-wise; otherwise `403 attendance_not_your_section`), `GET /teacher/attendance/me?month=`, `POST /teacher/attendance/check-in`, `POST /teacher/attendance/check-out`, `GET /teacher/notices`, `GET /teacher/notices/{id}/documents/{document}/download`.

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

Leave types and date rules are those of teacher leave (`from_date` today or later). Students and parents list and cancel only what they filed; the overlap check is per student, whoever filed. `GET admin/student-leaves` accepts `?search&filter[status]&filter[leave_type]&filter[student_id]` and has no `GET {id}`.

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
