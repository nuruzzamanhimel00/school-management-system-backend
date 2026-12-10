# School Management System — API

Laravel API of a school and college management system (single institution, Bangladesh). It has no screens: the
public website and the Admin, Teacher, Student and Parent panels are the Next.js app in the frontend repository.

## Run locally

PHP 8.3, Composer 2, MySQL 8.

```bash
composer install
cp .env.example .env          # set the MySQL values, then:
php artisan key:generate
php artisan migrate --seed    # local environment also seeds demo data
php artisan storage:link
php artisan serve             # http://localhost:8000
php artisan queue:work        # e-mail
php artisan schedule:work     # scheduled notices, fines, exam deadlines
```

Demo accounts (local only) use the password `Password@123`: `admin@school.test` (Super Admin),
`rafiq.ahmed@school.test` (teacher), `student1@school.test`, `guardian1@school.test`.

## Checks

```bash
php artisan test --compact
vendor/bin/pint --dirty
vendor/bin/phpstan analyse    # on Windows run from an upper-case drive path
```

## Documentation

- `docs/api-spec.md` — the API contract
- `docs/deployment.md` — production setup and security requirements
- `docs/prd.md`, `docs/trd.md`, `docs/schema.md` — scope, design and data model
- `PROGRESS.md` — what is built, known issues
