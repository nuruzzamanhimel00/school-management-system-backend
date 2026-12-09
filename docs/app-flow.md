# App Flow

How users move through the system. Diagrams use Mermaid (rendered by GitLab/GitHub/VS Code). All screens are Next.js pages (`/{lang}/admin`, `/teacher`, `/student`, `/parent`, public pages under `/{lang}`); all data comes from the Laravel API `/api/v1` (see `api-spec.md`). `{lang}` is `en` or `bn`.

## 1. Authentication and panel routing

```mermaid
flowchart TD
  A[Visit /lang/login] --> B[Server Action: POST /auth/login]
  B --> B0{Credentials valid?}
  B0 -- no --> B1[Show error, throttle after 5 tries/min] --> A
  B0 -- yes --> C{users.status = active?}
  C -- no --> C1[Reject: account inactive] --> A
  C -- yes --> T[Store token in httpOnly cookie]
  T --> D{must_change_password?}
  D -- yes --> D1[/change-password/] --> E
  D -- no --> E{panel from API}
  E -- admin roles --> P1[/lang/admin dashboard/]
  E -- teacher --> P2[/lang/teacher dashboard/]
  E -- student --> P3[/lang/student dashboard/]
  E -- parent --> P4[/lang/parent dashboard/]
```

- Forgot password: `/forgot-password` → API queues reset email whose link points to the Next.js `/reset-password?token=…&email=…` → login.
- `proxy.ts`: no cookie on a panel URL → redirect to login (returns to the intended page after login). Visiting another panel's URL → API answers 403 → 403 screen. A page the user lacks permission for → 403 screen; the menu already hides it.
- Logout: Server Action calls `POST /auth/logout`, deletes the cookie. Token expiry or revocation → API 401 → cookie cleared → login.
- Locale: URL segment `/{lang}` (from user preference on first visit, else default); switcher in the top bar (EN | বাংলা) rewrites the segment and updates `PUT /auth/profile` locale when logged in.

## 2. Authorization on every request

```mermaid
sequenceDiagram
  participant U as Browser
  participant N as Next.js (server)
  participant M as API middleware
  participant C as Controller
  participant S as Service
  U->>N: GET /en/admin/students
  N->>N: read token cookie, session (/auth/me, cached per request)
  N->>M: GET /api/v1/admin/students (Bearer)
  M->>M: auth:sanctum → active user → panel role → permission students.profile.read
  alt denied
    M-->>N: 403 {code}
    N-->>U: 403 screen
  else allowed
    M->>C: forward
    C->>S: validated input (FormRequest)
    S-->>C: data (scoped to what the user may see)
    C-->>N: JSON resource
    N-->>U: rendered page (UI hides actions by can(permission))
  end
```

## 3. Admin-side journeys

### 3.1 First-time setup (Super Admin)
1. Login → Settings → institution profile, academic settings, timezone, language, email (SMTP) → save (audited).
2. Roles & permissions → review seeded roles → adjust matrix.
3. Create admins (role assignment) → each receives account email.
4. Academic: create session (mark current) → shifts → classes/groups/sections → subjects → class-subject assignment → periods → classrooms → holidays/calendar.
5. Teachers → create (account email) → assign subjects/sections/class teachers → build routine.

### 3.2 Admission to enrollment
```mermaid
flowchart TD
  O[Online form on website] --> AP[(admission_applications: pending)]
  OF[Admin enters offline application] --> AP
  AP --> R{Admin reviews}
  R -- reject --> RJ[Status rejected + reason, optional email]
  R -- approve --> T[[One transaction]]
  T --> S1[Create student + generate admission no / student ID]
  S1 --> S2[Create user (role Student) + guardian user(s)]
  S2 --> S3[Create enrollment: session, class, section, group, shift, roll]
  S3 --> S4[Assign compulsory subjects, set optional subjects]
  S4 --> S5[Queue account-creation + admission-confirmation emails]
  S5 --> DONE[Application status enrolled; audit log]
```
Applicant can track status on the website with application no. + token.

### 3.3 Daily attendance
Teacher/Admin → pick date/class/section (blocked on holidays) → list students (default Present) → mark → save → upsert in one transaction → for each `absent`: queue guardian email (once/day) → corrections later via "Correct" (reason required; history kept).

### 3.4 Exams → results
```mermaid
flowchart LR
  A[Create exam + classes] --> B[Exam subjects: dates, max marks per component, rooms]
  B --> C[Seat plan + invigilators + exam routine]
  C --> D[Teachers enter marks per subject]
  D --> E[Verify]
  E --> F[Approve by Principal/permitted role]
  F --> G[Process results: totals, GPA, grade, positions]
  G --> H[Approve results]
  H --> I[Publish → students/parents can see; result emails queued]
  I --> J[Marksheet / report card PDF]
```
Re-opening an approved/published stage requires a specific permission and writes an audit entry.

### 3.5 Fees and payments (manual)
```mermaid
flowchart TD
  FS[Fee types + structures: class/group/student] --> G[Generate monthly invoices (queued, chunked)]
  G --> INV[(fee_invoices: unpaid)]
  INV --> PAY[Accountant records payment: method, reference, date]
  PAY --> V{Verification / approval enabled?}
  V -- yes --> VA[Verified → Approved] --> RC
  V -- no --> RC
  RC[[Transaction: allocate to invoices, update paid/due, issue receipt no.]] --> E[Queue payment-confirmation email]
  INV --> DUE[Due reminder emails (scheduled command)]
  PAY --> RF[Optional refund request → approval → record]
```
Advance payments leave `advance_amount`, auto-allocated to the next generated invoice.

### 3.6 Notices
Create notice (audience, class/section, attachments, publish time, public flag, email toggle) → scheduled command publishes at time → if `send_email`, queue one email per recipient (chunked) → status visible in email log; failures can be retried.

### 3.7 Salary
Set structure per teacher → add bonuses/deductions → generate month sheets (one per teacher) → approve → record payment (creates an expense) → payslip PDF (admin only).

## 4. Teacher journey
Login → dashboard (today's routine, pending marks, recent notices) → My classes/subjects/sections/students → mark attendance → publish lessons/materials → create homework → check submissions (marks, feedback) → enter exam marks (own subjects only) → message guardians → apply for leave → view own attendance history.

## 5. Student journey
Login → dashboard (today's routine, notices, due fees) → profile → routine/exam routine → attendance → lessons and downloads (tracked) → homework: view → submit (text/file) → feedback → online exam: start (server timer) → submit → results/report card (after publication) → fees/payments/dues → notices/events → download ID card/certificates → leave/complaint.

## 6. Parent journey
Login → dashboard with child switcher → each child's profile/attendance/routine/exam routine/results/homework/materials/fees/payments → message teachers → leave application / complaint → notices/events → meeting schedule. Every query is scoped through `guardian_student`.

## 7. Public website and online admission (Next.js public pages → `/api/v1/public/*`)

```mermaid
sequenceDiagram
  participant V as Visitor
  participant N as Next.js
  participant A as Laravel /api/v1
  V->>N: open site
  N->>A: GET site/home, notices, events (cached via use cache)
  V->>N: Admission → choose circular/class
  N->>A: GET admission/options
  V->>N: submit form (+ photo/docs)
  N->>A: POST admission/applications (validated, throttled)
  A-->>N: application_no + tracking token
  N-->>V: confirmation + track link (+ confirmation email queued by backend)
  V->>N: Track status
  N->>A: GET admission/applications/{no}?token=…
  A-->>N: status only
```
Other pages: home, about, principal message, teacher directory, academics/classes, admission info, notices, news & events, gallery, contact (POST /contact), SEO metadata and sitemap.

## 8. Email flow
Action in a Service → `EmailDispatcher` writes `email_logs(queued)` and dispatches a queued Mailable → worker sends via SMTP → success: `sent`, failure: retries (3, backoff) then `failed` with error → admin "Email logs" shows status; "Retry" re-queues; Failed jobs also visible via `failed_jobs`.

## 9. Error and edge handling (applies everywhere)
- Validation errors: API `422 {errors}` → Server Action returns them → inline per field; banner for non-field errors (`message`/`code`).
- Domain conflicts (duplicate roll, routine clash, closed period): rejected with a specific translated message; nothing partially saved (transaction).
- Concurrent double-submit: disabled submit while processing + server-side uniqueness/locks.
- Deleting referenced data: blocked with explanation, or soft-disabled.
- Token expiry/revocation (401): clear cookie, redirect to login, return to the intended page after login.
- API unreachable / 5xx: panel `error.tsx` with retry; public pages fall back to the last cached content where available.
