<?php

use App\Models\Payment;
use App\Models\Student;
use App\Models\StudentAttendance;
use App\Models\TeacherAttendance;
use Database\Seeders\AcademicDemoSeeder;
use Database\Seeders\AcademicSeeder;
use Database\Seeders\DashboardDemoSeeder;
use Database\Seeders\DemoUserSeeder;
use Database\Seeders\FeeDemoSeeder;
use Database\Seeders\FeeSeeder;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\RoleSeeder;
use Database\Seeders\StudentDemoSeeder;

it('fills six months of admissions and payments and today\'s attendance, once', function () {
    // A Sunday late in the year, so the whole six-month window is inside the session.
    $this->travelTo('2026-12-20 12:00:00');
    $this->seed([PermissionSeeder::class, RoleSeeder::class, AcademicSeeder::class, FeeSeeder::class, DemoUserSeeder::class, AcademicDemoSeeder::class, StudentDemoSeeder::class, FeeDemoSeeder::class]);

    $this->seed(DashboardDemoSeeder::class);

    $counts = fn (): array => [Student::query()->count(), Payment::query()->count(), StudentAttendance::query()->count(), TeacherAttendance::query()->count()];
    $first = $counts();

    foreach (['2026-07', '2026-08', '2026-09', '2026-10', '2026-11', '2026-12'] as $month) {
        expect(Student::query()->where('admission_date', 'like', "$month%")->count())->toBeGreaterThan(0)
            ->and(Payment::query()->where('payment_date', 'like', "$month%")->count())->toBeGreaterThan(0);
    }

    expect(StudentAttendance::query()->whereDate('date', '2026-12-20')->count())->toBeGreaterThan(0)
        ->and(TeacherAttendance::query()->whereDate('date', '2026-12-20')->count())->toBeGreaterThan(0);

    $this->seed(DashboardDemoSeeder::class);

    expect($counts())->toBe($first);
});
