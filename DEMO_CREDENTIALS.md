# Demo Accounts & Seeder Guide

All local development demo accounts share the same verified password:

- **Default Password (all seeded demo accounts):** `Password@123`
- **Super Admin (`SuperAdminSeeder`):** Check `SUPER_ADMIN_EMAIL` / `SUPER_ADMIN_PASSWORD` in `.env` (default `admin@school.test` / `Password@123` in local setups).

> **Note:** Demo seeders only run when `APP_ENV=local` and are safe to execute repeatedly (`php artisan db:seed`) without truncating tables or overwriting real user accounts.

## 1. Admin & Staff Panel Accounts

| Role | Email | Notes |
| --- | --- | --- |
| Super Admin | `admin@school.test` | Full system access across all admin modules |
| Admin | `admin.demo@school.test` | Standard Administrator role |
| Principal | `principal@school.test` | Principal role |
| Vice Principal | `vice.principal@school.test` | Vice Principal role |
| Accountant | `accountant@school.test` | Fees, Payments, Refunds, Expenses & Payroll |

## 2. Teacher Panel Accounts

All 12 seeded teachers have active logins using `Password@123`:

| Teacher | Department / Assignment | Email |
| --- | --- | --- |
| Karim Hossain | Bangla (Class 6A Class Teacher) | `karim.hossain@school.test` |
| Nasrin Akter | English (Class 6B Class Teacher) | `nasrin.akter@school.test` |
| Rafiq Ahmed | Mathematics (Online Exam & Question Bank author) | `rafiq.ahmed@school.test` |
| Salma Khatun | Science | `salma.khatun@school.test` |
| Prof. Md. Shamsul Alam | Principal / English (Upper classes) | `shamsul.alam@school.test` |
| Farhana Yasmin | Vice Principal / Bangla (Upper classes) | `farhana.yasmin@school.test` |
| Mahmudul Hasan | Senior Lecturer (Physics) | `mahmudul.hasan@school.test` |
| Tahmina Begum | Lecturer (Chemistry) | `tahmina.begum@school.test` |
| Tanvir Rahman | Lecturer (ICT) | `tanvir.rahman@school.test` |
| Nusrat Jahan | Assistant Teacher (Social Science) | `nusrat.jahan@school.test` |
| Ashraful Islam | Lecturer (Accounting) | `ashraful.islam@school.test` |
| Habibur Rahman | Assistant Teacher (Religion) | `habibur.rahman@school.test` |

## 3. Student Panel Accounts

| Student | Placement / Scope | Email |
| --- | --- | --- |
| Rafi Hossain (`STD-2026-00001`) | Class 6 · Section A (Linked to Guardian 1, Graded & Active Quiz, Paid & Partial Fees, Results) | `student1@school.test` |
| Arif Hossain (`STD-2026-00007`) | Class 6 · Section B (Submitted Quiz awaiting manual check, Sibling discount) | `student2@school.test` |
| Shakib Al Mamun (`STD-2026-00017`) | Class 9 · Section A (Science Group, Linked to Guardian 3, Financial Aid Waiver) | `student3@school.test` |

## 4. Parent (Guardian) Panel Accounts

| Guardian | Linked Children | Email |
| --- | --- | --- |
| Abdul Karim | Siblings in Class 6A (`STD-2026-00001`) & Class 6B (`STD-2026-00007`) | `guardian1@school.test` |
| Mahmuda Begum | Child in Class 6A (`STD-2026-00002`) | `guardian2@school.test` |
| Kamrul Islam | Siblings across Class 7A (`STD-2026-00013`), Class 8A (`STD-2026-00015`) & Class 9A Science (`STD-2026-00017`) | `guardian3@school.test` |

## 5. Running the Seeders

```bash
# Run the full local demo seed suite safely (repeatable, zero truncation)
php artisan db:seed

# Or run individual demo seeders safely
php artisan db:seed --class=Database\\Seeders\\ComprehensiveAcademicDemoSeeder
php artisan db:seed --class=Database\\Seeders\\ComprehensiveExamsLearningDemoSeeder
php artisan db:seed --class=Database\\Seeders\\ComprehensiveFinanceDemoSeeder
php artisan db:seed --class=Database\\Seeders\\ComprehensiveEngagementOpsDemoSeeder
```
