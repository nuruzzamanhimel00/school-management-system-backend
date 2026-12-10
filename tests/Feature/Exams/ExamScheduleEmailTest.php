<?php

use App\Enums\EmailStatus;
use App\Enums\SystemRole;
use App\Mail\ExamScheduleMail;
use App\Models\EmailLog;
use App\Models\Exam;
use App\Models\ExamSubject;
use App\Models\ExamType;
use App\Services\Mail\EmailService;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Mail;

/**
 * A scheduled exam with one dated paper for the fixture's class, one student and their guardian.
 *
 * @return array{exam: Exam, paper: ExamSubject, guardian: string}
 */
function scheduledExam(): array
{
    $fx = routineFixture();
    ['user' => $parent] = guardianWithChild($fx);

    $exam = Exam::query()->create([
        'academic_session_id' => $fx['session']->id,
        'exam_type_id' => ExamType::query()->create(['name' => 'Half yearly', 'code' => 'HY'])->id,
        'name' => 'Half Yearly',
        'name_bn' => 'অর্ধবার্ষিক',
        'start_date' => '2030-06-01',
        'end_date' => '2030-06-10',
        'status' => 'scheduled',
    ]);
    $exam->classes()->attach($fx['class']->id);
    $paper = ExamSubject::query()->create([
        'exam_id' => $exam->id, 'school_class_id' => $fx['class']->id, 'subject_id' => $fx['subject']->id,
        'exam_date' => '2030-06-02', 'start_time' => '10:00', 'duration_minutes' => 180, 'total_marks' => 100, 'pass_marks' => 33,
    ]);

    return ['exam' => $exam, 'paper' => $paper, 'guardian' => $parent->email];
}

it('queues the schedule once and again only after a change or a failure', function (): void {
    Bus::fake();
    ['exam' => $exam, 'paper' => $paper, 'guardian' => $guardian] = scheduledExam();
    signInAs(SystemRole::SuperAdmin);
    $url = "/api/v1/admin/exams/{$exam->id}/email-schedule";

    $this->postJson($url)->assertStatus(202)->assertJsonPath('data.queued', 1)->assertJsonPath('data.skipped', 0);
    $this->postJson($url)->assertStatus(202)->assertJsonPath('data.queued', 0)->assertJsonPath('data.skipped', 1);

    $paper->update(['exam_date' => '2030-06-03']);
    $this->postJson($url)->assertJsonPath('data.queued', 1);

    EmailLog::query()->latest('id')->firstOrFail()->forceFill(['status' => EmailStatus::Failed])->save();
    $this->postJson($url)->assertJsonPath('data.queued', 1);

    expect(EmailLog::query()->where('type', 'exam_schedule')->pluck('recipient_email')->unique()->all())->toBe([$guardian]);
});

it('sends the papers in the language of the recipient', function (): void {
    Bus::fake();
    ['exam' => $exam] = scheduledExam();
    signInAs(SystemRole::SuperAdmin);
    $this->postJson("/api/v1/admin/exams/{$exam->id}/email-schedule")->assertStatus(202);

    $log = EmailLog::query()->where('type', 'exam_schedule')->firstOrFail();
    $log->forceFill(['locale' => 'bn'])->save();
    Mail::fake();
    app(EmailService::class)->deliver($log);

    Mail::assertSent(ExamScheduleMail::class, function (ExamScheduleMail $mail): bool {
        $html = $mail->render();

        return $mail->examName === 'অর্ধবার্ষিক' && count($mail->papers) === 1
            && str_contains($html, 'পরীক্ষার সময়সূচি') && str_contains($html, '10:00');
    });
});

it('refuses a draft exam and users without exam setup rights', function (): void {
    Bus::fake();
    ['exam' => $exam] = scheduledExam();
    $url = "/api/v1/admin/exams/{$exam->id}/email-schedule";

    signInWithPermissions(['exams.setup.read']);
    $this->postJson($url)->assertForbidden();

    signInAs(SystemRole::SuperAdmin);
    $exam->forceFill(['status' => 'draft'])->save();
    $this->postJson($url)->assertStatus(409)->assertJsonPath('code', 'exam_not_scheduled');
    expect(EmailLog::query()->count())->toBe(0);
});
