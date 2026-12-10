<?php

use App\Enums\MarkStatus;
use App\Models\Exam;
use App\Models\ExamMark;
use App\Models\ExamSeatPlan;
use App\Models\Teacher;
use App\Services\Exams\MarkService;
use Database\Seeders\AcademicDemoSeeder;
use Database\Seeders\AcademicSeeder;
use Database\Seeders\ExamDemoSeeder;
use Database\Seeders\ExamSeeder;
use Database\Seeders\StudentDemoSeeder;

it('seeds one approved exam and one open exam for the demo class', function () {
    $this->seed([AcademicSeeder::class, ExamSeeder::class, AcademicDemoSeeder::class, StudentDemoSeeder::class, ExamDemoSeeder::class]);
    $this->seed(ExamDemoSeeder::class);

    [$halfYearly, $annual] = Exam::query()->orderBy('start_date')->get();
    $teacher = Teacher::query()->where('employee_id', 'TCH-2026-0001')->firstOrFail();

    expect(Exam::query()->count())->toBe(2)
        ->and(ExamMark::query()->where('exam_id', $halfYearly->id)->count())->toBeGreaterThan(0)
        ->and(ExamMark::query()->where('status', '!=', MarkStatus::Approved)->count())->toBe(0)
        ->and(ExamMark::query()->where('exam_id', $annual->id)->count())->toBe(0)
        ->and(ExamSeatPlan::query()->where('exam_id', $annual->id)->count())->toBe(12)
        ->and(app(MarkService::class)->papers($annual->id, $teacher))->toHaveCount(2);

    foreach (app(MarkService::class)->papers($halfYearly->id) as $row) {
        expect($row['entered'])->toBe($row['candidates'])->and($row['status'])->toBe('approved');
    }
});
