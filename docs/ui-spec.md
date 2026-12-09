# UI Specification

Covers **everything the user sees**, all in the Next.js app (frontend repo): the four panels (Admin, Teacher, Student, Parent) and the public website. The backend has no UI. Principles: consistent, fast to scan, bilingual, responsive, accessible, no UI kit dependency (in-repo components on Tailwind v4, Server Components first).

## 1. Design tokens

Defined once in `app/globals.css` (`:root` variables + `@theme inline`), shared by panels and the public site. Public pages may use a more expressive layout but the same tokens.

| Token | Value / rule |
|---|---|
| Font | Geist (existing) + a Bangla-capable fallback (Noto Sans Bengali via `next/font`) so `bn` renders cleanly |
| Colors | Brand primary (indigo-600 family), neutral slate scale, semantic: success (emerald), warning (amber), danger (red), info (sky). All text/background pairs ≥ WCAG AA |
| Radius / shadow | `rounded-lg` controls, `rounded-xl` cards, subtle `shadow-sm` |
| Spacing | 4-px scale; page padding `p-4 md:p-6`; section gap `gap-6` |
| Dark mode | Follows OS (`dark:` variants), same as existing pages |
| Breakpoints | Tailwind defaults: base (phone), `md` tablet, `lg` desktop |

## 2. Layouts

| Layout | Used by | Structure |
|---|---|---|
| `GuestLayout` (`app/[lang]/(auth)/layout.tsx`) | login, forgot/reset password | Centered card, institution logo/name, language switcher |
| `PanelShell` component | all panels | Collapsible sidebar (grouped, permission-filtered via `can()`) + top bar (page title, language switcher, user menu) + content; mobile: off-canvas sidebar |
| `admin/layout.tsx` | admin-side roles | `PanelShell` + admin menu; verifies session + panel role server-side |
| `teacher/`, `student/`, `parent/` `layout.tsx` | respective panels | Same shell, panel-specific menus (parent adds child switcher in top bar) |
| `(public)/layout.tsx` | website | Header nav, language switcher, footer with contact info, notice ticker optional |

Each panel route group also has `loading.tsx` (skeleton), `error.tsx` and `not-found.tsx`; a shared 403 screen is shown when the API answers `403`.

Top bar always: institution name, language toggle (EN | বাংলা), notifications indicator excluded (in-app notifications are not in MVP), profile menu (Profile, Change password, Logout).

## 3. Navigation (admin sidebar groups; each item gated by permission)

Dashboard · **People** (Admins, Teachers, Students, Guardians) · **Academic** (Sessions, Classes, Sections, Groups, Departments, Shifts, Subjects, Class subjects, Assignments, Periods, Classrooms, Calendar & Holidays, Syllabus) · **Routine** (Class routine, Teacher routine, Substitutions) · **Admissions** (Applications, Circulars) · **Attendance** (Students, Teachers, Reports) · **Exams** (Types, Exams, Routine & rooms, Marks, Results, Grade scale) · **Learning** (Lessons, Homework, Online exams, Question bank, Live classes) · **Fees** (Fee setup, Invoices, Payments, Discounts, Refunds, Expenses) · **Salary** (Structures, Sheets, Payments) · **Communication** (Notices, Messages, Email logs, Meetings, Complaints) · **Certificates** (Templates, Issue, ID cards) · **Events** · **Website** (Sections, News, Gallery, Contact messages) · **Reports** · **Settings** (Institution, Academic, General, Email, Localization, SEO) · **Access** (Roles & permissions) · **Activity logs**.

Teacher menu: Dashboard, My routine, My classes, Attendance, Lessons, Homework, Marks entry, Students, Messages, Notices, Leave, My attendance, Profile.
Student menu: Dashboard, Profile, Routine, Attendance, Lessons, Homework, Online exams, Results, Fees, Notices & Events, Documents, Leave, Complaints.
Parent menu: Dashboard (child switcher), Child profile, Attendance, Routine, Results, Homework, Fees & Payments, Messages, Meetings, Leave, Complaints, Notices & Events.

## 4. Component library (`components/ui`, in-repo, no UI kit)

`Button` (variants primary/secondary/danger/ghost, sizes, pending state via `useFormStatus`) · `Input`, `Textarea`, `Select`, `Checkbox`, `Radio`, `DatePicker` (native `<input type=date>` styled), `FileInput` (type/size hints, preview) · `FormField` (label + control + help + error + required marker) · `Card`, `PageHeader` (title, breadcrumbs, actions) · `Table` (sticky header, responsive → stacked cards on phones, sortable headers via query string, row actions menu) · `Pagination` (driven by API `meta`/`links`) · `FilterBar` (search + selects, syncs to the URL query string so pages stay server-rendered and shareable) · `Badge` (status colors from enum) · `Alert`/`Flash` · `Modal`, `ConfirmDialog` (destructive confirm) · `Tabs` · `EmptyState` · `Skeleton` · `Dropdown` · `PermissionMatrix` (grouped checkboxes, select-all/deselect-all/group) · `StatCard` (dashboard) · `Stepper` (multi-step forms) · `LanguageSwitcher` · `Can` (permission gate) · icons as small in-repo SVG components.

Rules: every interactive component is keyboard operable with visible focus; icons come with accessible names; no color-only status (badge has text). Server Components by default; only interactive pieces are `"use client"`.

## 5. Page patterns

| Pattern | Layout of the page | Notes |
|---|---|---|
| **Index (list)** | `PageHeader` (title + "Add" button if `can(create)`) → `FilterBar` → `Table` → `Pagination` | Server Component reads `searchParams`, calls the API list endpoint inside `<Suspense>`; shareable URLs; empty state with CTA; row actions Edit/View/Delete gated by permission; delete uses `ConfirmDialog` + Server Action |
| **Create / Edit form** | `PageHeader` → `Card` with `FormField`s in a 1–2 column grid | Server Action + `useActionState`; API `422` errors shown inline per field; disabled + spinner while submitting; Cancel returns to index; long forms use `Stepper` or `Tabs` (e.g. Student: Personal → Guardian → Academic → Documents) |
| **Show (detail)** | Header summary + `Tabs` (Overview, related lists, History) | Actions bar (Edit, Approve, Print) per permission |
| **Bulk entry grid** | Sticky header controls (date/class/section) + editable table | Attendance, marks entry; keyboard-friendly (tab/enter), "mark all present", unsaved-changes warning, save summary |
| **Approval workflow** | Status badge + timeline + action buttons (Verify / Approve / Reject with reason) | Shows who/when |
| **Dashboard** | `StatCard` grid → recent lists | Cards hidden when the user lacks the permission |
| **Report** | Filters → summary → table → export buttons (PDF/Excel/Print) | Print stylesheet |

States everywhere: loading (skeleton/spinner), empty, error (flash/inline), forbidden (403 page), not found (404 page).

## 6. Forms and validation UX
- Required fields marked; server errors from Laravel shown under the field and summarised at top for long forms; focus moves to the first error.
- Dates in `YYYY-MM-DD` inputs, displayed per locale; money right-aligned with 2 decimals; phone numbers accept `01XXXXXXXXX` (BD) and `+8801…`.
- File inputs show allowed types/sizes before upload; images preview.
- Destructive actions always confirm and name the target.

## 7. Localization (Bangla / English)
All UI text through the dictionary helper `t()` (keys in `dictionaries/{en,bn}.json`, locale in the `[lang]` URL segment, `Accept-Language` forwarded to the API so server messages match). Layouts tolerate longer Bangla strings (no fixed-width labels); numbers/dates formatted with the active locale; both languages tested for overflow. Bilingual data fields (`name_bn`, `title_bn`, `content_bn`) render by locale with fallback to the base language.

## 8. Responsive behavior
Phone: sidebar off-canvas, tables become stacked cards, forms single column, bulk-entry grids horizontally scrollable with sticky first column. Tablet: collapsible sidebar. Desktop: persistent sidebar. Touch targets ≥ 40 px.

## 9. Accessibility
Semantic landmarks (`header`, `nav`, `main`), one `h1` per page, labels bound to controls, `aria-invalid` + `aria-describedby` for errors, focus trap in modals with `Esc` close, skip-to-content link, sufficient contrast, reduced-motion respected.

## 10. Key screens per module (checklist used in `plan.md`)

| Module | Screens |
|---|---|
| M1/M20 | Login, Forgot/Reset/Change password, Admin list/create/edit/profile, Role list/create/edit with `PermissionMatrix`, Settings (tabs), Activity logs, Admin dashboard |
| M2 | CRUD lists for sessions, classes, groups, departments, shifts, sections, subjects, classrooms, periods; Class-subject assignment matrix; Teacher-subject assignment; Class-teacher assignment; Calendar; Holidays; Syllabus |
| M3/M4 | Teacher list/create/edit/show (tabs: Profile, Qualifications, Experience, Documents, Assignments, Attendance, Leave); Routine builder (weekly grid, conflict warnings), teacher/class routine views, Substitutions, Cancellations |
| M5/M11 | Applications list/review/approve/reject, Offline admission form (stepper), Student list/show/edit, Enrollment, Promotion wizard, Transfer + TC, Guardian list/show, ID card print |
| M8 | Student attendance grid, Correction dialog, Teacher attendance grid, Monthly reports |
| M14 | Notice list/create (audience, schedule, attachments), Email logs + retry |
| M7/Homework | Lesson list/create (chapters/topics/materials), Homework list/create, Submissions grading |
| M6 + Teacher/Parent panels | Dashboards, routine, attendance, lessons, homework submit, results, fees, messages, meetings, leave, complaints |
| M9/M10 | Exam setup, Exam subjects matrix, Seat plan, Invigilators, Marks entry grid, Verify/Approve, Grade scale editor, Result processing, Merit list, Marksheet/Report card views |
| M17 | Template editor, Issue certificate, ID card print/PDF |
| M12/M13 | Fee types/structures, Invoice list/show, Payment entry (allocation preview), Receipt, Discounts, Refunds, Expenses, Salary structure, Sheets, Payment entry, Payslip |
| M16 | Question bank, Online exam builder, Student exam runner (timer, autosave, submit), Grading, Live class list |
| M18/M19 | Events CRUD, Report pages with exports |
| M15 (public site) | Home, About, Principal message, Teachers, Academics/Classes, Admission info & circulars, Application form, Track, Notices, News, Events, Gallery, Contact |
