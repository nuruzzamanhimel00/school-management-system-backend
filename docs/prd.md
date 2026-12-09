# PRD — Product Requirements Document

Product: **School & College Management System (Bangladesh, single institution)**
Status: Draft for owner review · Spec: `School & College Management System – Final MVP Module List.txt` · Assumptions: `00-mvp-analysis.md` §4 (A1–A18)

## 1. Purpose and goals

Give one school/college everything needed to run daily operations in one system: academics, people, attendance, exams and results, fees, communication, and a public website with online admission.

Goals
1. Replace paper/spreadsheet workflows for admission, attendance, marks/results, fee collection and notices.
2. Give each audience (admin staff, teachers, students, guardians, public) only the tools and data they are allowed to see.
3. Produce correct Bangladesh-style results (GPA, grades, merit positions) and trustworthy money records.
4. Be bilingual (Bangla/English) and usable on desktop, tablet and phone.
5. Be extendable later without rewriting the MVP.

Non-goals (excluded from MVP, spec §21): online payments, SMS/push/in-app notifications, teacher salary panel, HR, QR/RFID/biometrics, library/transport/hostel/inventory, board integration, Zoom/Meet APIs, mobile app, backup/restore feature, advanced reports/events/certificates.

## 2. Users and roles

All panels and the public website are Next.js screens; Laravel only provides the API (see `00-mvp-analysis.md` revision 2).

| Role | Panel | Typical needs |
|---|---|---|
| Super Admin | Admin | Everything; manages admins, roles, settings; always full access |
| Admin | Admin | Day-to-day administration within granted permissions |
| Principal | Admin | Oversight, approvals (marks/results/salary), reports |
| Vice Principal | Admin | Academic oversight, routines, attendance, reports |
| Accountant | Admin | Fees, payments, salary, expenses, financial reports |
| Teacher | Teacher | Own classes/subjects/routine, attendance, lessons, homework, marks, communication |
| Student | Student | Own profile, routine, attendance, materials, homework, results, fees, notices |
| Parent / Guardian | Parent | Children's attendance, routine, results, fees, messages, notices, complaints |
| Visitor (public) | Website | Information, notices, events, admission apply/track |

Roles and permissions are **dynamic**: role × module × sub-module × create/read/update/delete, enforced in the backend; menus are hidden in the UI to match.

## 3. Scope by module

Legend: **Must** = in MVP. Acceptance criteria (AC) are the testable core of each module; every AC has a Pest test.

### M1 — Admin management, dashboard, settings, activity logs (spec §1)
- Admin CRUD (create/edit/delete/list/profile), active/inactive, role assignment (single or multiple), login/logout, forgot/reset/change password.
- Dashboard cards: students, teachers, staff, classes, sections, today's student/teacher attendance (present/absent), fee collected, pending fees, upcoming exams, recent admissions, recent activities — each visible only if the viewer has the matching read permission.
- System settings: institution profile/info, academic settings, general settings, language (bn/en), email (SMTP) configuration, timezone.
- Activity log list with filters (user, module, action, date).
- AC: an inactive admin cannot log in; deleting an admin soft-deletes and never deletes the last Super Admin; settings changes are audited; dashboard cards respect permissions.

### M20 — Roles & permissions (spec §20, §1)
- Role CRUD, permission matrix by module/sub-module with Create/Read/Update/Delete, select-all/deselect-all/group select, role assigned/updated in the admin form.
- AC: every protected route checks a permission server-side; a user without `students.profile.read` gets 403 even when calling the URL directly; system roles cannot be deleted; Super Admin bypasses checks; permission changes take effect on next request.

### M2 — Academic management (spec §2)
- Academic sessions (one current), classes 1–12, groups (Science/Commerce/Humanities), departments, sections, shifts (Morning/Day), subjects (compulsory/optional), class-wise subject assignment, teacher-wise subject assignment, class teacher assignment, academic calendar, holidays, periods, classrooms, syllabus + NCTB curriculum info, (promotion and transfer actions live with Students).
- AC: only one session can be current; a subject cannot be assigned twice to the same class/group; deleting a record in use is blocked with a clear message (or soft-disabled).

### M3 — Teacher management (spec §3)
- Profile (personal, contact, parents, NID, addresses, photo, qualifications, experience, joining date, designation, department, type, employment status, documents); account (login, dashboard, profile update, password change, assigned classes/subjects/sections/students, attendance history, leave application, routine); academic activities (see M7, §3 activities below).
- AC: teacher/employee ID unique and generated; creating a teacher creates a user with role Teacher and emails credentials; a teacher sees only own assignments.

### M4 — Teacher class & routine (spec §4)
- Periods per shift, daily/weekly routine, teacher-wise and class-wise views, classroom assignment, **conflict detection** (teacher, classroom, section double-booking), substitute teacher for a date, class cancellation for a date.
- AC: saving a routine entry that double-books a teacher/room/section is rejected with the conflicting entry named; substitutions/cancellations show on the affected day's views.

### M5 — Student management (spec §5)
- Admission: online (public form) and offline (admin entry), admission/student ID generation, approval/rejection, previous school/result, documents.
- Profile: name, ID, roll, registration no, DOB, gender, blood group, religion, addresses, photo, guardian info, emergency contact.
- Academic: class/section/group/shift/subject (+optional) assignment per **academic session** (enrollment), promotion, transfer (internal + TC), ID card, status (active/inactive/graduated).
- AC: approving an application creates student + enrollment + user(+guardian) in one transaction or none; roll numbers unique per session+section; promotion creates the next-session enrollment and keeps history; IDs never duplicate under concurrent requests.

### M11 — Guardian management, parent panel (spec §11)
- Guardian profile (father/mother/guardian info), multiple children per guardian, panel: dashboard, child profile/attendance/routine/exam routine/results/homework/materials/fees/payments, teacher info, messaging with teachers, leave application, complaints, notices, events, progress report; admin→parent email; parent-teacher meeting schedule.
- AC: a guardian can read **only** their linked children's data; messages are visible only to sender and recipient.

### M8 — Attendance (spec §8)
- Student: daily/class/section/subject-wise manual attendance (present/absent/late/half-day/leave), correction (audited), monthly report, percentage. Teacher: daily manual, check-in/out, late, early leave, monthly report. Guardian emails: absent, summary, monthly.
- AC: one record per student per day (per subject for subject-wise); holidays/weekends block attendance entry; corrections keep the old value in history; absent email is queued once per student per day.

### M14 — Notices & email notifications (spec §14)
- Notices by audience (general/student/teacher/guardian/class/section/exam/holiday/admission/result), attachments, scheduling, public flag. Emails: absent, parent, teacher, admission confirmation, fee payment confirmation, fee due reminder, exam schedule, result published, notice, account creation, password reset. Queue with retries, failed-job management, send status, email logs.
- AC: emails are queued, never sent inline; a failed email appears in the log with the error and can be retried; scheduled notices appear only at/after their publish time.

### M7 — Lessons & study material (spec §7)
- Class/subject lessons, chapters, topics, rich description, PDF/doc/image uploads, video upload or YouTube/Drive link, notes, lecture sheets, assignment/homework materials, publish date + scheduling, class/section access control, download tracking, completion tracking.
- AC: a student sees only published lessons for their own class/section; downloads are authorized and counted.

### Teacher academic activities (spec §3, §16)
- Homework/assignment create, student submissions (text/file), checking with marks/feedback, class notices, marks submission link, student performance view.
- AC: late submissions are flagged; a student cannot submit after close unless allowed; only the owning teacher (or permitted admin) can grade.

### M6 — Student panel (spec §6)
- Dashboard, profile, class/section/group/subjects/teachers, routine, exam routine, attendance, materials/notes/videos, homework & submissions, results/progress/report card, fee info/payments/dues, notices, events, ID card/certificate download, leave application, complaint/feedback.
- AC: every page is scoped to the logged-in student.

### M9 — Examination management (spec §9)
- Exam types (Class Test … Viva), exams per session/class/subject (date, duration, total & pass marks, per-component maximums), exam routine, rooms, seat plan, invigilators, marks entry per component (written/MCQ/practical/viva/assignment/attendance), verification, approval, absent handling.
- AC: marks cannot exceed component max; entry locks after approval (unlock requires permission + audit); exam routine rejects room/invigilator clashes.

### M10 — Result & grading (spec §10)
- Configurable grade scale/points/mark ranges/pass marks; automatic subject totals, GPA, grade, optional-subject GPA rule, pass/fail, failed-subject tracking, class/section/group merit positions, approval, publication, marksheet, report card, progress report, history, PDF, guardian result email.
- AC: results recompute deterministically from approved marks and the active scale; a published result is immutable unless re-opened by a permitted user (audited); positions handle ties; results never visible to students/parents before publication.

### M12 — Fees & manual payments (spec §12)
- Fee types, class/group/student-wise structures, monthly generation, invoices, partial/advance/due payments, fines/late fees, discounts/scholarships/waivers, receipts, refunds, student fee history; manual payment entry (cash, bank, bKash/Nagad/Rocket) with reference, date, verification and approval. **No online payment.**
- AC: invoice totals are the sum of items − discounts + fines; paid + due always equals total; every money write is one DB transaction; receipts have unique sequential numbers; a payment cannot exceed what it allocates plus recorded advance; refunds require approval and are audited.

### M13 — Teacher salary (spec §13, admin side only)
- Salary structure (basic, house rent, medical, other allowance), bonus/festival bonus/deduction, monthly generation, approval, payment entry, history, payslip (admin). Teacher-facing salary views excluded.
- AC: one salary sheet per teacher per month; approved sheets are immutable; payment amounts reconcile to the sheet.

### M17 — Certificates & documents (spec §17)
- Student/teacher ID cards, testimonial, TC, character certificate, templates, unique certificate numbers, PDF download, document upload and student document management.
- AC: certificate numbers are unique and sequential; issuing is audited.

### M18 — Basic events (spec §18)
- Create/list events (title, description, date/time, location, image, category Sports/Cultural/Educational, event notice), upcoming list, details, public flag.

### M16 — Online exam & e-learning (spec §16)
- Question bank + categories, MCQ online exams, randomization, auto/manual marking, timer, schedule, student history, online assignments (via homework), recorded videos (via lessons), learning progress, URL-based live classes (title, class/section/subject/teacher, date-time, platform Zoom/Meet, URL, optional password, status).
- AC: the server enforces the exam window and timer (client timer is cosmetic); a submitted attempt cannot be edited; correct answers are never sent to the client before submission.

### M19 — Basic reports & export (spec §19)
- Student, attendance, examination, financial (incl. expenses), teacher reports; PDF, Excel, print.
- AC: each report respects permissions and filters; exports match the on-screen data.

### M15 — Website & online admission (spec §15)
- Homepage management, about, principal message, teacher directory, academic/class info, admission info/circular, online admission form with application tracking, notice board, news & events, gallery, contact page + messages, SEO.
- AC: admission form validates server-side, accepts only allowed file types/sizes, is rate-limited, returns a tracking number; the public API exposes only published/public data; Next.js pages are crawlable with correct metadata.

## 4. Non-functional requirements

| Area | Requirement |
|---|---|
| Security | Server-side authorization on every API route (Sanctum token + permission); token only in an httpOnly cookie, never exposed to browser JS; hashed passwords (production: min 12, mixed, uncompromised); private file storage; upload validation; rate limiting on login, password reset, public form; no secrets in client code; audit of admin/financial actions |
| Data integrity | DB transactions for multi-row writes; foreign keys; unique indexes for business uniqueness; soft deletes for master/people data |
| Performance | Paginated lists (default 15–25); eager loading (no N+1); indexes on filter columns; queued email/PDF generation for bulk jobs; list pages respond < 500 ms on 10k students (target) |
| Usability | Responsive (desktop/tablet/phone); bilingual; loading/empty/error states; accessible forms (labels, focus, keyboard) |
| Reliability | Queue retries and failed-job visibility; idempotent number generation; health route `/up` |
| Maintainability | Service layer, thin controllers, one place for permissions, typed API client and types in Next.js, `api-spec.md` as the single contract, tests with each module, lint/static analysis gate |
| Compatibility | Latest evergreen browsers; Laravel 13 / PHP 8.3 / MySQL 8; Next.js 16 / Node 22 |
| Localization | `en` and `bn`; Bangla digits not required; dates formatted per locale; timezone Asia/Dhaka default |

## 5. Success criteria for the MVP

1. All "Must" modules above are implemented with their AC passing in automated tests.
2. Each role can complete its primary journey end to end (see `app-flow.md`).
3. Backend Pint, PHPStan and Pest pass; frontend `pnpm lint`, `tsc --noEmit` and `pnpm build` pass.
4. `migrate:fresh --seed` yields a usable demo dataset (roles, permissions, grade scale, sample session/classes/users).
5. Documents (`trd.md`, `schema.md`, `deployment.md`) match the implementation.

## 6. Open questions for the owner (answer anytime; defaults in 00-mvp-analysis §4 apply otherwise)

1. Confirm the default grading scale and optional-subject rule (A6).
2. Confirm expense entry scope (A2).
3. Preferred ID/number formats for admission no., student ID, employee ID, invoice, receipt, certificate (A15).
4. Institution-specific shifts, periods, working days (default Sat–Thu? Fri holiday?) — needed before B2.
5. Email provider details (SMTP host/from address) — needed before B3.
