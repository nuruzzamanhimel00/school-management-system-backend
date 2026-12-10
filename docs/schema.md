# Database Schema

Design for MySQL 8 (InnoDB, utf8mb4), portable to SQLite for tests. Companion to `trd.md` §6. **This is the design the migrations will follow**; if implementation needs a change, update this file in the same commit.

Conventions: `id` = unsigned bigint PK. `ts` = `created_at`/`updated_at`. `sd` = `deleted_at` (soft delete). `cb` = `created_by` nullable FK→`users` (`nullOnDelete`). FK columns are indexed. Enum-like columns are `string(20–30)` backed by PHP enums (not DB enums, for portability). `U(a,b)` = unique index. Money `decimal(12,2)`, marks `decimal(6,2)`.

Legend for the *Batch* column: B1…B8 per `plan.md`.

---

## 0. Existing (framework) tables — keep

`users` (extended below), `password_reset_tokens`, `sessions` (unused — the API is stateless), `cache`, `cache_locks`, `jobs`, `job_batches`, `failed_jobs`. Added by `install:api` (Sanctum): `personal_access_tokens` (tokenable morph, name, token hash U, abilities, last_used_at, expires_at, ts).

## 1. Foundation, auth, RBAC, settings, audit (B1)

| Table | Columns / rules |
|---|---|
| `users` (extend) | name, email U, phone null, password, email_verified_at, `status` (active/inactive), `locale` (en/bn, default en), `avatar_path` null, `must_change_password` bool, `last_login_at` null, remember_token, ts, sd |
| Spatie: `roles`, `permissions`, `model_has_roles`, `model_has_permissions`, `role_has_permissions` | standard package schema; add to `roles`: `is_system` bool, `description` null, `label_en`, `label_bn` null; add to `permissions`: `module`, `submodule`, `action`, `label_en`, `label_bn` (all indexed) |
| `settings` | group, key, value (text/json), ts; U(group,key). Groups: institution, academic, general, mail, localization, seo, website, result, fees, numbering |
| `activity_logs` | user_id null FK, action string(60), module string(40), subject_type null, subject_id null, description text null, properties json null, ip_address(45), user_agent(255), created_at; idx(module,action), idx(subject_type,subject_id), idx(user_id,created_at) |
| `number_sequences` | key string(40), scope string(20) (e.g. year) default '', last_number unsigned bigint, ts; U(key,scope) |
| `documents` (polymorphic uploads) | documentable_type, documentable_id, type string(40) (nid, birth_certificate, previous_result, photo_doc, notice_attachment, certificate, other), title, disk, path, original_name, mime, size unsigned int, uploaded_by null FK, ts; idx(documentable_type,documentable_id) |

## 2. Academic management (B2)

| Table | Columns / rules |
|---|---|
| `academic_sessions` | name U (e.g. 2026), start_date, end_date, is_current bool, status (upcoming/active/closed), ts. Service guarantees a single `is_current` |
| `shifts` | name U (Morning/Day), start_time, end_time, is_active, ts, sd |
| `departments` | name U, code U null, description null, is_active, ts, sd |
| `academic_groups` | name U (Science/Commerce/Humanities), is_active, ts, sd |
| `school_classes` | name U, level int (1–12) U, stage (school/college), sort_order, is_active, ts, sd |
| `class_groups` | school_class_id FK, academic_group_id FK; U(pair) — groups offered by a class |
| `classrooms` | name U, room_no null, building null, capacity null, is_active, ts, sd |
| `sections` | school_class_id FK, shift_id FK null, name, capacity null, classroom_id FK null, is_active, ts, sd; U(school_class_id,shift_id,name) |
| `subjects` | name, name_bn null, code U, type (theory/practical/theory_practical), is_active, ts, sd |
| `class_subjects` | school_class_id FK, subject_id FK, academic_group_id FK null, is_optional bool, full_marks null, pass_marks null, sort_order, is_active, ts; U(school_class_id,subject_id,academic_group_id) — compulsory vs optional here |
| `class_teacher_assignments` | academic_session_id, section_id, teacher_id, ts; U(academic_session_id,section_id) |
| `teacher_subject_assignments` | academic_session_id, teacher_id, section_id, subject_id, ts; U(academic_session_id,section_id,subject_id) (one teacher per subject per section) |
| `periods` | shift_id FK, name, start_time, end_time, sort_order, is_break bool, ts; U(shift_id,sort_order) |
| `holidays` | academic_session_id null, title, start_date, end_date, type (public/institution/exam/other), description null, ts; idx(start_date,end_date) |
| `academic_calendar_events` | academic_session_id, title, type (event/exam/holiday/other), start_date, end_date null, description null, cb, ts |
| `syllabi` | academic_session_id, school_class_id, subject_id, title, description null, nctb_reference null, document via `documents`, cb, ts, sd; U(academic_session_id,school_class_id,subject_id,title) |

## 3. Teachers (B2)

| Table | Columns / rules |
|---|---|
| `teachers` | user_id U FK, employee_id U, name_bn null, father_name null, mother_name null, date_of_birth null, gender (male/female/other), blood_group null, religion null, phone, nid null, present_address null, permanent_address null, photo_path null, joining_date, designation, department_id FK null, teacher_type (full_time/part_time/contractual), employment_status (active/on_leave/resigned/terminated), ts, sd |
| `teacher_qualifications` | teacher_id FK(cascade), degree, institution, board_or_university null, passing_year null, result null, ts |
| `teacher_experiences` | teacher_id FK(cascade), organization, designation, from_date, to_date null, description null, ts |
| `leave_applications` | applicant_user_id FK, applicant_role (teacher/student/guardian), student_id FK null, leave_type, from_date, to_date, days, reason, status (pending/approved/rejected/cancelled), reviewed_by FK null, reviewed_at null, review_note null, ts; idx(status), idx(applicant_user_id) |

Teacher documents → `documents` (documentable = Teacher).

## 4. Routine (B2)

| Table | Columns / rules |
|---|---|
| `class_routines` | academic_session_id, section_id, period_id, day_of_week tinyint (0=Sat … 6=Fri; configurable week start), subject_id, teacher_id, classroom_id null, is_active, ts; U(academic_session_id,section_id,period_id,day_of_week); U(academic_session_id,teacher_id,period_id,day_of_week); U(academic_session_id,classroom_id,period_id,day_of_week) (nullable classroom ⇒ unique ignores nulls). Cross-shift time-overlap conflicts are checked by `RoutineConflictDetector` |
| `routine_substitutions` | class_routine_id FK, date, substitute_teacher_id FK, reason null, cb, ts; U(class_routine_id,date) |
| `routine_cancellations` | class_routine_id FK, date, reason, cb, ts; U(class_routine_id,date) |

## 5. Students, admission, guardians (B3)

| Table | Columns / rules |
|---|---|
| `admission_applications` | application_no U, tracking_token (hashed), source (online/offline), academic_session_id, school_class_id, academic_group_id null, shift_id null, applicant_name, name_bn null, date_of_birth, gender, blood_group null, religion null, birth_registration_no null, photo_path null, father_name, father_phone null, mother_name, mother_phone null, guardian_name, guardian_relation, guardian_phone, guardian_email null, guardian_nid null, guardian_occupation null, present_address, permanent_address, previous_school null, previous_class null, previous_result null, status (pending/under_review/approved/rejected/enrolled), reviewed_by FK null, reviewed_at null, review_note null, student_id FK null, ts, sd; idx(status), idx(academic_session_id,school_class_id) |
| `students` | user_id U FK null, admission_no U, student_uid U (student ID), registration_no U null, name, name_bn null, date_of_birth, gender, blood_group null, religion null, birth_registration_no null, nationality default 'Bangladeshi', photo_path null, present_address, permanent_address, emergency_contact_name, emergency_contact_phone, previous_school null, previous_class null, previous_result null, admission_date, status (active/inactive/graduated/transferred), admission_application_id FK null, ts, sd |
| `student_enrollments` | student_id FK, academic_session_id FK, school_class_id FK, section_id FK, academic_group_id FK null, shift_id FK null, roll_no int, status (active/promoted/repeated/transferred/dropped/graduated), promoted_from_enrollment_id FK null, ts; U(student_id,academic_session_id); U(academic_session_id,section_id,roll_no); idx(school_class_id,section_id) |
| `enrollment_subjects` | student_enrollment_id FK(cascade), subject_id FK, is_optional bool, is_fourth_subject bool, ts; U(student_enrollment_id,subject_id) |
| `student_promotions` | student_id, from_enrollment_id, to_enrollment_id, promoted_by FK, promoted_at, remarks null, ts |
| `student_transfers` | student_id, type (internal/out), from_section_id null, to_section_id null, transfer_date, reason null, certificate_id FK null, cb, ts |
| `guardians` | user_id U FK null, name, name_bn null, phone, email null, nid null, occupation null, address null, emergency_contact null, photo_path null, ts, sd |
| `guardian_student` | guardian_id FK, student_id FK, relation (father/mother/guardian/other), is_primary bool, can_receive_email bool default true, ts; U(guardian_id,student_id) |
| `parent_teacher_meetings` | academic_session_id, title, scheduled_at, ends_at null, location null, mode (in_person/online), meeting_url null, description null, teacher_id FK null, student_id FK null, guardian_id FK null, status (scheduled/completed/cancelled), cb, ts |
| `messages` | sender_user_id FK, recipient_user_id FK, student_id FK null (context), parent_message_id FK null, subject null, body text, read_at null, ts, sd; idx(recipient_user_id,read_at), idx(parent_message_id) |
| `complaints` | user_id FK, student_id FK null, category (complaint/feedback), subject, body, status (open/in_review/resolved/closed), response null, responded_by FK null, responded_at null, ts |

Student documents (birth certificate, previous result, photos, …) → `documents`.

## 6. Attendance (B3)

| Table | Columns / rules |
|---|---|
| `student_attendances` | academic_session_id, student_enrollment_id FK, student_id FK, school_class_id, section_id, subject_id FK null, period_id FK null, date, scope_key string(24) (`daily` or `subject:{id}`), status (present/absent/late/half_day/leave), remarks null, marked_by FK, ts; U(student_enrollment_id,date,scope_key); idx(section_id,date), idx(date,status) |
| `student_attendance_corrections` | student_attendance_id FK(cascade), old_status, new_status, reason, corrected_by FK, created_at |
| `teacher_attendances` | teacher_id FK, date, status (present/absent/late/half_day/leave), check_in_at null, check_out_at null, late_minutes default 0, early_leave_minutes default 0, remarks null, marked_by FK null, ts; U(teacher_id,date) |

## 7. Notices & email (B3)

| Table | Columns / rules |
|---|---|
| `notices` | title, body, type (general/student/teacher/guardian/exam/holiday/admission/result), audience (all/students/teachers/guardians/class/section), school_class_id FK null, section_id FK null, is_public bool, send_email bool, publish_at null, expires_at null, is_published bool, cb, ts, sd; idx(is_published,publish_at) |
| `email_logs` | type string(40), user_id FK null, recipient_email, recipient_name null, subject, related_type null, related_id null, status (queued/sent/failed), attempts tinyint default 0, error text null, queued_at, sent_at null, ts; idx(status), idx(related_type,related_id) |

Notice attachments → `documents`.

## 8. Lessons & homework (B4)

| Table | Columns / rules |
|---|---|
| `chapters` | school_class_id FK, subject_id FK, title, sort_order, ts; U(school_class_id,subject_id,title) |
| `topics` | chapter_id FK(cascade), title, sort_order, ts |
| `lessons` | academic_session_id, school_class_id, subject_id, teacher_id, chapter_id null, topic_id null, title, description null, publish_at null, status (draft/scheduled/published/archived), cb, ts, sd; idx(school_class_id,subject_id,status) |
| `lesson_sections` | lesson_id FK(cascade), section_id FK; U(pair) — empty set ⇒ whole class |
| `lesson_materials` | lesson_id FK(cascade), type (pdf/document/image/video/youtube/drive/note/lecture_sheet), title, body text null (notes), document_id FK null (uploaded), url null (links), sort_order, ts |
| `lesson_downloads` | lesson_material_id FK, student_id FK null, user_id FK, downloaded_at |
| `lesson_completions` | lesson_id FK, student_id FK, completed_at; U(lesson_id,student_id) |
| `homeworks` | academic_session_id, school_class_id, section_id FK null, subject_id, teacher_id, type (homework/assignment), title, description null, total_marks null, due_at, allow_late bool, publish_at null, status (draft/published/closed), ts, sd |
| `homework_submissions` | homework_id FK, student_id FK, submitted_at, body text null, is_late bool, status (submitted/checked/returned), marks null, feedback null, checked_by FK null, checked_at null, ts; U(homework_id,student_id) |

Homework attachments and submission files → `documents`.

## 9. Examination & results (B5)

| Table | Columns / rules |
|---|---|
| `exam_types` | name U, name_bn null, code U, sort_order, is_active, ts (seed: Class Test, Weekly, Monthly, Half Yearly, Annual, Pre-Test, Test, Model Test, Practical, Viva) |
| `exams` | academic_session_id, exam_type_id, name, name_bn null, start_date, end_date, status (draft/scheduled/published), cb, ts, sd; name unique per session among live rows (validation) |
| `exam_classes` | exam_id FK(cascade), school_class_id FK; U(pair) |
| `exam_subjects` | exam_id FK(cascade), school_class_id FK, subject_id FK, exam_date null, start_time null, duration_minutes null, classroom_id FK null, total_marks, pass_marks, written_max/mcq_max/practical_max/viva_max/assignment_max/attendance_max (default 0), ts; U(exam_id,school_class_id,subject_id) |
| `exam_seat_plans` | exam_id, classroom_id, student_id, seat_no; U(exam_id,student_id), U(exam_id,classroom_id,seat_no) |
| `exam_invigilators` | exam_id, exam_subject_id null, classroom_id, teacher_id, date, ts; U(exam_id,classroom_id,teacher_id,date) |
| `exam_marks` | exam_id, exam_subject_id FK, student_enrollment_id FK, student_id, written/mcq/practical/viva/assignment/attendance (decimal null), total (decimal), is_absent bool, status (draft/submitted/verified/approved), entered_by FK, verified_by/at null, approved_by/at null, ts; U(exam_subject_id,student_enrollment_id) |
| `grade_scales` | name, is_default bool, optional_subject_threshold_point decimal(3,2) default 2.00, is_active, ts |
| `grade_ranges` | grade_scale_id FK(cascade), grade string(4), min_percent decimal(5,2), max_percent decimal(5,2), grade_point decimal(3,2), remark null; U(grade_scale_id,grade) |
| `exam_results` | exam_id, student_enrollment_id FK, student_id, school_class_id, section_id, academic_group_id null, grade_scale_id, total_marks decimal, gpa decimal(3,2), grade string(4), result_status (pass/fail/absent), failed_subject_count, class_position null, section_position null, group_position null, status (draft/approved/published), approved_by/at null, published_at null, ts; U(exam_id,student_enrollment_id); idx(exam_id,school_class_id,gpa) |
| `exam_result_subjects` | exam_result_id FK(cascade), subject_id, is_optional bool, is_absent bool, full_marks decimal, total_marks decimal, grade, grade_point, is_pass bool; U(exam_result_id,subject_id) |

## 10. Certificates (B5)

| Table | Columns / rules |
|---|---|
| `certificate_templates` | type (student_id_card/teacher_id_card/testimonial/transfer_certificate/character_certificate), name, title, title_bn null, body (plain text with placeholders, never HTML), body_bn null, signatory_title null, is_active, ts |
| `certificates` | certificate_template_id FK, type, certificate_no U, subject_type, subject_id (Student/Teacher), issued_date, issued_by FK, data json, status (issued/revoked), revoked_reason null, revoked_at null, ts; idx(subject_type,subject_id) |

## 11. Fees, payments, expenses, salary (B6)

| Table | Columns / rules |
|---|---|
| `fee_types` | name U, code U, frequency (one_time/monthly/yearly/per_exam/other), is_active, ts, sd |
| `fee_structures` | academic_session_id, fee_type_id, school_class_id FK null, academic_group_id FK null, amount, due_day tinyint null, is_active, ts; U(academic_session_id,fee_type_id,school_class_id,academic_group_id) |
| `student_fee_overrides` | student_id, academic_session_id, fee_type_id, amount, reason null, cb, ts; U(student_id,academic_session_id,fee_type_id) |
| `discounts` | name, kind (discount/scholarship/waiver), calc (fixed/percent), value, is_active, ts |
| `student_discounts` | student_id, discount_id, fee_type_id FK null, academic_session_id, valid_from null, valid_to null, remarks null, approved_by FK null, ts |
| `fine_rules` | fee_type_id FK null, calc (per_day/fixed), amount, grace_days default 0, max_amount null, is_active, ts |
| `fee_invoices` | invoice_no U, student_id, student_enrollment_id FK, academic_session_id, billing_month char(7) null (YYYY-MM), issue_date, due_date, subtotal, discount_total, fine_total, total, paid_total default 0, due_total, status (unpaid/partial/paid/cancelled), notes null, generated_by FK, ts; idx(student_id,status), idx(academic_session_id,billing_month); U(student_id,academic_session_id,billing_month) for monthly invoices |
| `fee_invoice_items` | fee_invoice_id FK(cascade), fee_type_id FK, description, amount, discount, fine, net |
| `payments` | payment_no U, receipt_no U null (set on approval), student_id, payment_date, amount, allocated_amount, advance_amount (= amount − allocated), method (cash/bank/bkash/nagad/rocket), transaction_ref null, bank_name null, status (pending/verified/approved/rejected), received_by FK, verified_by/at null, approved_by/at null, rejected_reason null, note null, ts; idx(student_id), idx(status,payment_date) |
| `payment_allocations` | payment_id FK, fee_invoice_id FK, amount; U(payment_id,fee_invoice_id) |
| `refunds` | payment_id FK, fee_invoice_id FK null, amount, reason, status (requested/approved/rejected/paid), requested_by, approved_by null, refunded_at null, ts |
| `expenses` | title, category string(40), amount, expense_date, method, reference null, note null, source_type null, source_id null (e.g. salary payment), cb, ts; idx(expense_date,category) |
| `salary_structures` | teacher_id FK, basic_salary, house_rent, medical_allowance, other_allowance, effective_from, is_active, ts; idx(teacher_id,effective_from) |
| `salary_adjustments` | teacher_id, month char(7), type (bonus/festival_bonus/deduction), amount, reason null, cb, ts |
| `salary_sheets` | teacher_id, month char(7), basic, house_rent, medical, other_allowance, bonus, festival_bonus, deduction, gross, net, status (generated/approved/paid/cancelled), approved_by/at null, ts; U(teacher_id,month) |
| `salary_payments` | salary_sheet_id FK, amount, payment_date, method, reference null, paid_by FK, ts |

## 12. Events, website, admission setup (B6–B8)

| Table | Columns / rules |
|---|---|
| `events` | title, description, category (sports/cultural/educational/other), start_at, end_at null, location null, image_path null, is_public bool, is_published bool, cb, ts, sd; idx(start_at) |
| `website_sections` | key U (home_hero, about, principal_message, academic_info, admission_info, contact), title, title_bn null, content, content_bn null, image_path null, meta_title null, meta_description null, sort_order, is_active, ts |
| `news_posts` | title, title_bn null, slug U, body, body_bn null, image_path null, meta_title null, meta_description null, is_published bool, published_at null, cb, ts, sd |
| `gallery_albums` | title, cover_path null, is_published, sort_order, ts · `gallery_photos`: gallery_album_id FK(cascade), path, caption null, sort_order, ts |
| `admission_circulars` | academic_session_id, title, description, start_date, end_date, is_active, ts |
| `admission_circular_classes` | admission_circular_id FK(cascade), school_class_id FK, seats null; U(pair) |
| `contact_messages` | name, email, phone null, subject, message, status (new/read/replied), ip_address, ts |

## 13. Online exam & e-learning (B7)

| Table | Columns / rules |
|---|---|
| `question_categories` | name, subject_id FK null, school_class_id FK null, ts |
| `questions` | question_category_id FK, subject_id, school_class_id, type (mcq/short), body, marks decimal, difficulty (easy/medium/hard), explanation null, is_active, cb, ts, sd |
| `question_options` | question_id FK(cascade), text, is_correct bool, sort_order |
| `online_exams` | academic_session_id, school_class_id, subject_id, title, instructions null, starts_at, ends_at, duration_minutes, total_marks, pass_marks, randomize_questions bool, show_result bool, status (draft/published/closed), cb, ts, sd |
| `online_exam_sections` | online_exam_id FK(cascade), section_id FK; U(pair) |
| `online_exam_questions` | online_exam_id FK(cascade), question_id FK, marks decimal, sort_order; U(pair) |
| `online_exam_attempts` | online_exam_id FK, student_id FK, started_at, expires_at, submitted_at null, question_order json, score decimal null, status (in_progress/submitted/graded), ts; U(online_exam_id,student_id) |
| `online_exam_answers` | attempt_id FK(cascade), question_id FK, question_option_id FK null, answer_text null, is_correct bool null, marks_awarded decimal null, graded_by FK null; U(attempt_id,question_id) |
| `live_classes` | academic_session_id, school_class_id, section_id null, subject_id, teacher_id, title, description null, scheduled_at, duration_minutes null, platform (zoom/google_meet/other), meeting_url, meeting_password (encrypted) null, status (scheduled/live/completed/cancelled), ts, sd |

---

## Relationship summary (core)

```
users 1─1 teachers / students / guardians        users *─* roles (Spatie) *─* permissions
academic_sessions 1─* student_enrollments *─1 students 1─* guardian_student *─1 guardians
school_classes 1─* sections 1─* student_enrollments ;  school_classes *─* subjects (class_subjects)
teachers 1─* teacher_subject_assignments *─1 subjects/sections ; sections 1─* class_routines *─1 periods/teachers/classrooms
student_enrollments 1─* student_attendances ; exam_subjects 1─* exam_marks *─1 student_enrollments
exams 1─* exam_results 1─* exam_result_subjects ; fee_invoices 1─* fee_invoice_items ; payments *─* fee_invoices (payment_allocations)
teachers 1─* salary_sheets 1─* salary_payments ; admission_applications 1─1 students (on approval)
```

## Seed data (B1+)

- 8 system roles + permission catalog; Super Admin user (credentials from env/seeder prompt, never committed).
- Default `settings` (institution placeholders, timezone Asia/Dhaka, locale en, numbering prefixes).
- Shifts (Morning, Day), groups (Science, Commerce, Humanities), classes 1–12, exam types, default grade scale (see `00-mvp-analysis.md` A6), certificate templates, fee types.
- Demo dataset (local only, factory-based): a current session, sections, subjects, a few teachers, students, guardians.

## Estimated size

Roughly 100 tables (framework + Spatie + domain). Largest growth: `student_attendances` (students × school days), `exam_marks`, `fee_invoices/payments`, `activity_logs`, `email_logs` — all indexed as above; no partitioning needed for a single institution.

## 11. B3 deviations from the tables above (as built)

- `admission_applications`: also `applicant_email`, `emergency_contact_name/phone`, father/mother names and phones; `student_id` is added as a foreign key after `students` exists.
- `students`: also father/mother name and phone.
- `student_enrollments`, `enrollment_subjects`, `student_promotions` (+`outcome`), `student_transfers` (+`destination_school`) as in §5; one active enrollment per student per session.
- `student_attendances`: `scope_key` is `daily` or `subject:{id}` so the unique key stays one row per enrollment, date and scope.
- `notices`: also `title_bn`, `body_bn`, `published_at`, `email_queued_at` (the e-mail goes out once per notice).
- `email_logs`: also `locale` and a JSON `payload`; the message is rebuilt from the ids when it is sent or retried.

## 13. B7 deviations from the tables above (as built)

- `question_categories`, `online_exams`, `live_classes`: also `created_by`. `questions.question_category_id` is optional.
- `website_sections`, `news_posts`: as in §12. `gallery_albums`: also `title_bn`; there is no `cover_path` column. `admission_circulars`: also `title_bn`, `description_bn`.

## 12. B6 deviations from the tables above (as built)

- `fee_types`, `discounts`: also `name_bn`. Fee types are hard-deleted when unused (no soft delete), so a code can be reused.
- `fee_structures`: unique per session + type + `scope_key` (class and group, either may be empty).
- `fee_invoices`: also `fine_waived` and `cancel_reason`; there is no unique key on the billing month — duplicates are prevented in the service with row locks.
- `refunds`: also `rejected_reason`. `salary_sheets`: also `paid_total`. `events`: also `title_bn` and `description_bn`.
