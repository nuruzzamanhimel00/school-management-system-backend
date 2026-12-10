<?php

use App\Enums\SystemRole;
use App\Models\Exam;
use App\Models\ExamMark;
use App\Models\ExamSubject;
use App\Models\ExamType;
use App\Models\Student;
use App\Models\User;
use Illuminate\Testing\TestResponse;
use Laravel\Sanctum\Sanctum;

if (! function_exists('studentLogin')) {
    /** Give a student record a portal account and sign in with it. */
    function studentLogin(Student $student): User
    {
        $user = $student->user ?? User::factory()->withRole(SystemRole::Student)->create();
        $student->forceFill(['user_id' => $user->id])->save();
        Sanctum::actingAs($user);

        return $user;
    }

    /** The response is a PDF file sent as an attachment. */
    function assertPdf(TestResponse $response): string
    {
        $response->assertOk()->assertHeader('Content-Type', 'application/pdf');
        expect($response->headers->get('Content-Disposition'))->toStartWith('attachment; filename="')->toEndWith('.pdf"');
        $bytes = (string) $response->getContent();
        expect(substr($bytes, 0, 5))->toBe('%PDF-')->and(strlen($bytes))->toBeGreaterThan(1500);

        return $bytes;
    }

    /**
     * One exam with a single paper, approved marks for two students, processed by the signed-in admin.
     * The result is published when asked.
     *
     * @param  array<string, mixed>|null  $fx  an existing routine fixture
     * @return array<string, mixed>
     */
    function printableExam(bool $publish = true, ?array $fx = null): array
    {
        $fx ??= routineFixture();
        $exam = Exam::query()->create([
            'academic_session_id' => $fx['session']->id, 'exam_type_id' => ExamType::query()->firstOrFail()->id, 'name' => 'Half Yearly 2030',
            'name_bn' => 'অর্ধ-বার্ষিক পরীক্ষা ২০৩০', 'start_date' => '2030-06-01', 'end_date' => '2030-06-20', 'status' => 'scheduled',
        ]);
        $exam->classes()->attach($fx['class']->id);
        $paper = ExamSubject::query()->create([
            'exam_id' => $exam->id, 'school_class_id' => $fx['class']->id, 'subject_id' => $fx['subject']->id,
            'total_marks' => 100, 'pass_marks' => 33, 'written_max' => 100,
        ]);

        $students = [];

        foreach (['first' => 85, 'second' => 20] as $name => $mark) {
            $enrollment = enrollStudent($fx, ['name' => ucfirst($name), 'name_bn' => 'রহিম উদ্দিন'], $name === 'first' ? 11 : 12);
            ExamMark::query()->create([
                'exam_id' => $exam->id, 'exam_subject_id' => $paper->id, 'student_enrollment_id' => $enrollment->id,
                'student_id' => $enrollment->student_id, 'written' => $mark, 'total' => $mark, 'is_absent' => false, 'status' => 'approved',
            ]);
            $students[$name] = $enrollment;
        }

        signInAs(SystemRole::Admin);
        test()->postJson("/api/v1/admin/results/{$exam->id}/process")->assertOk();

        if ($publish) {
            test()->postJson("/api/v1/admin/results/{$exam->id}/approve")->assertOk();
            test()->postJson("/api/v1/admin/results/{$exam->id}/publish")->assertOk();
        }

        return $fx + ['exam' => $exam, 'students' => $students];
    }
}
