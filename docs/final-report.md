# Final report — School & College Management System MVP

Date: 2026-12-10. Both repositories, branch `himel`. Everything is committed locally; nothing has been pushed.

## 1. What is delivered

| Repository | Role |
|---|---|
| `school-management-system-backend` | Laravel 13 API (`/api/v1`), MySQL, Sanctum tokens, Spatie permissions, queued e-mail |
| `school-management-system-frontend` | Next.js 16 app: public website and the Admin, Teacher, Student and Parent panels, English and Bangla |

| Spec section | Delivered |
|---|---|
| §1 Admin and settings | Admin accounts, dashboard, institution / academic / general / SEO / SMTP settings, activity log |
| §2 Academic | Sessions, shifts, departments, groups, classes, sections, subjects, periods, calendar, syllabus |
| §3–§4 Teachers and routine | Profiles, documents, leave, assigned students, class routine with clash checks and substitutions |
| §5, §11 Students and guardians | Admission, profiles, documents, promotion, transfer, guardians, parent panel |
| §6–§7 Student panel and lessons | Lessons, materials, homework, completion tracking |
| §8 Attendance | Student and teacher attendance, corrections, reports, absence e-mail |
| §9–§10 Exams and results | Exam setup, seat plan, marks with verification, GPA, merit list, marksheet |
| §12–§13 Fees and salary | Fee setup, invoices, manual payments, receipts, refunds, dues, expenses, teacher salary |
| §14 Notices and e-mail | Notices, e-mail log with retry, exam schedule e-mail |
| §15 Website and admission | Public pages, online application with files and tracking, contact form, website management |
| §16 Online exam and e-learning | Question bank, timed exams, grading, live class links |
| §17–§19 Certificates, events, reports | Certificates, ID cards, events, 14 reports (screen, PDF, Excel), document PDFs |
| §20 Roles and permissions | Dynamic roles with a permission matrix, enforced by the API |

The items in §21 of the specification (online payment, SMS and push notifications, mobile app, library, transport, hostel, QR/RFID attendance, teacher salary panel) were not built.

## 2. Verification

| Check | Result |
|---|---|
| Backend: Pest | 406 tests pass |
| Backend: PHPStan level 7, Pint | 0 errors, pass |
| Frontend: ESLint, TypeScript, Vitest, production build | pass (135 tests) |
| Running app against MySQL | Every public page in both languages; every panel menu page for seven roles in both languages; admission apply and tracking, contact form, publish and unpublish on the website, rate limits, forced password change, SMTP delivery to a local test server |

The running-app checks used scripts that fetch pages and post the forms. **No real browser was used.**

## 3. Not verified

- Anything that needs a browser: layout and responsiveness, dark mode, menus, confirm dialogs, the online exam countdown, autosave and auto-submit, printing.
- Delivery through the institution's real SMTP provider.
- The deployment guide on a real server (reverse proxy, HTTPS, scheduler, queue worker).
- Opening the Excel exports in Excel, and the speed of very large PDF or Excel reports.

## 4. Known limitations

- **Time zone:** set it before entering data. Times are stored as school wall-clock time, so changing the zone later reads existing times in the new zone.
- **Currency** changes only the symbol and digit grouping; amounts are not converted.
- Leave days are counted as calendar days, including weekly off days and holidays.
- The date format setting is used on certificates only.
- Student and applicant photos are on the public disk, protected only by unguessable file names.
- Twenty failed sign-ins on one login name in 15 minutes blocks that name for the rest of the window, so a stranger can lock a person out for a while.
- A gallery upload accepts up to 20 images of 5 MB, but one request is capped at 30 MB.
- Fine, discount and advance rules, and the pass rule (total mark only), are defaults for the institution to confirm.

## 4A. Changes after the first release (2026-12-10)

- The time zone, currency, working days, weekend days and period length settings now take effect.
- Files and pictures are kept with Laravel Media Library (spec §22). Upgrading an installation runs `php artisan migrate`, which copies existing files into it; back up the database and `storage/app` first. The old files under `storage/app/public` and `storage/app/private/documents` are kept and can be removed by hand after checking.

## 5. Before going live

1. Follow `docs/deployment.md`. In particular: HTTPS, a reverse proxy that sets `X-Forwarded-For`, `TRUSTED_PROXIES`, `APP_DEBUG=false`, `SITE_URL`, the scheduler and a queue worker.
2. Change the seeded Super Admin password; do not load demo data in production.
3. Enter the institution's name and details in Settings (documents print "Laravel" until then), then SMTP, and send a test notice.
4. Fill in the website sections, and open an admission circular when admissions start.
5. On a database created before this release, tick the new permissions in Roles & permissions.
6. Have someone click through each panel in a browser, take one online exam end to end, and print one marksheet, certificate, ID card, receipt and payslip.
