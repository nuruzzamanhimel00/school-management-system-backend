<?php

use App\Models\OnlineExam;
use App\Models\OnlineExamAttempt;

require_once __DIR__.'/Fixtures.php';

it('lets a teacher build and publish an exam', function (): void {
    $fx = onlineExamFixture();
    actAsExamTeacher($fx);

    $id = $this->postJson('/api/v1/teacher/online-exams', [
        'school_class_id' => $fx['class']->id, 'subject_id' => $fx['subject']->id, 'title' => 'Unit test',
        'starts_at' => '2030-01-09 10:00', 'ends_at' => '2030-01-09 12:00', 'duration_minutes' => 20, 'pass_marks' => 3,
    ])->assertCreated()
        ->assertJsonPath('data.status', 'draft')
        // The teacher does not teach section B, so the exam is limited to their own section.
        ->assertJsonPath('data.sections.0.id', $fx['section']->id)
        ->json('data.id');

    $this->postJson("/api/v1/teacher/online-exams/$id/publish")->assertStatus(422)->assertJsonPath('code', 'exam_has_no_questions');

    $this->putJson("/api/v1/teacher/online-exams/$id/questions", ['questions' => [['question_id' => $fx['mcq']->id]]])
        ->assertOk()->assertJsonPath('data.total_marks', '2.00');
    $this->postJson("/api/v1/teacher/online-exams/$id/publish")->assertStatus(422)->assertJsonPath('code', 'pass_marks_too_high');

    $this->putJson("/api/v1/teacher/online-exams/$id/questions", ['questions' => [['question_id' => $fx['short']->id], ['question_id' => $fx['mcq']->id, 'marks' => 3]]])
        ->assertOk()->assertJsonPath('data.total_marks', '8.00')->assertJsonPath('data.questions.0.question_id', $fx['short']->id);
    $this->postJson("/api/v1/teacher/online-exams/$id/publish")->assertOk()->assertJsonPath('data.status', 'published');
});

it('never sends the correct answers before the exam window is over', function (): void {
    $fx = onlineExamFixture();
    $exam = makeExam($fx);
    actAsStudent($fx['a']);

    $paper = $this->postJson("/api/v1/student/online-exams/{$exam->id}/start")->assertOk()
        ->assertJsonPath('data.seconds_left', 1800)->json('data');

    expect(json_encode($paper))->not->toContain('is_correct')->not->toContain('Because');

    $right = $fx['mcq']->options()->where('is_correct', true)->value('id');
    $this->putJson("/api/v1/student/online-exams/{$exam->id}/answers", ['answers' => [
        ['question_id' => $fx['mcq']->id, 'question_option_id' => $right],
        ['question_id' => $fx['short']->id, 'answer_text' => 'My answer'],
    ]])->assertOk()->assertJsonPath('data.saved', 2);

    // Starting again resumes the same attempt with the saved answers.
    $this->postJson("/api/v1/student/online-exams/{$exam->id}/start")->assertOk()
        ->assertJsonPath('data.attempt_id', $paper['attempt_id'])
        ->assertJsonPath('data.questions.0.selected_option_id', $right);

    $this->postJson("/api/v1/student/online-exams/{$exam->id}/submit")->assertOk()
        ->assertJsonPath('data.status', 'submitted')
        ->assertJsonPath('data.score', null)
        ->assertJsonPath('data.answers', null);

    $this->postJson("/api/v1/student/online-exams/{$exam->id}/start")->assertStatus(409)->assertJsonPath('code', 'already_submitted');
    $this->postJson("/api/v1/student/online-exams/{$exam->id}/submit")->assertStatus(409)->assertJsonPath('code', 'already_submitted');
    expect(OnlineExamAttempt::query()->count())->toBe(1);

    actAsExamTeacher($fx);
    $this->getJson("/api/v1/teacher/online-exams/{$exam->id}/attempts")->assertOk()->assertJsonPath('data.0.needs_grading', true);
    $grade = "/api/v1/teacher/online-exams/{$exam->id}/attempts/{$paper['attempt_id']}/grade";
    $this->putJson($grade, ['answers' => [['question_id' => $fx['mcq']->id, 'marks_awarded' => 1]]])->assertUnprocessable();
    $this->putJson($grade, ['answers' => [['question_id' => $fx['short']->id, 'marks_awarded' => 6]]])->assertUnprocessable();
    $this->putJson($grade, ['answers' => [['question_id' => $fx['short']->id, 'marks_awarded' => 4]]])->assertOk()
        ->assertJsonPath('data.attempt.status', 'graded')->assertJsonPath('data.attempt.score', '6.00');

    actAsStudent($fx['a']);
    $this->getJson("/api/v1/student/online-exams/{$exam->id}/result")->assertOk()
        ->assertJsonPath('data.score', '6.00')->assertJsonPath('data.passed', true)->assertJsonPath('data.answers', null);

    $this->travelTo('2030-01-08 12:00:31');
    actAsStudent($fx['a']);
    $this->getJson("/api/v1/student/online-exams/{$exam->id}/result")->assertOk()
        ->assertJsonPath('data.answers.0.options.0.is_correct', true)
        ->assertJsonPath('data.answers.0.explanation', 'Because.');
});

it('keeps the time on the server and submits expired attempts', function (): void {
    $fx = onlineExamFixture();
    $exam = makeExam($fx, [], [$fx['mcq']]);
    $options = $fx['mcq']->options()->pluck('id', 'text');
    actAsStudent($fx['a']);

    $this->postJson("/api/v1/student/online-exams/{$exam->id}/start")->assertOk();
    $this->putJson("/api/v1/student/online-exams/{$exam->id}/answers", ['answers' => [['question_id' => $fx['mcq']->id, 'question_option_id' => $options['Wrong']]]])->assertOk();

    // Inside the 30 seconds of grace the answer still counts, afterwards it does not.
    $this->travelTo('2030-01-08 10:30:20');
    $this->putJson("/api/v1/student/online-exams/{$exam->id}/answers", ['answers' => [['question_id' => $fx['mcq']->id, 'question_option_id' => $options['Wrong']]]])->assertOk();
    $this->travelTo('2030-01-08 10:30:31');
    $this->putJson("/api/v1/student/online-exams/{$exam->id}/answers", ['answers' => [['question_id' => $fx['mcq']->id, 'question_option_id' => $options['Right']]]])
        ->assertStatus(409);

    $attempt = OnlineExamAttempt::query()->firstOrFail();
    expect($attempt->status->value)->toBe('graded')
        ->and($attempt->score)->toBe('0.00')
        ->and($attempt->submitted_at?->format('H:i:s'))->toBe('10:30:00');
});

it('submits abandoned attempts from the scheduled command', function (): void {
    $fx = onlineExamFixture();
    $exam = makeExam($fx);
    actAsStudent($fx['a']);
    $this->postJson("/api/v1/student/online-exams/{$exam->id}/start")->assertOk();

    $this->artisan('online-exams:close-expired')->assertSuccessful();
    expect(OnlineExamAttempt::query()->firstOrFail()->status->value)->toBe('in_progress');

    $this->travelTo('2030-01-08 10:31:00');
    $this->artisan('online-exams:close-expired')->assertSuccessful();
    // An unanswered short question scores zero, so nothing is left to mark.
    expect(OnlineExamAttempt::query()->firstOrFail()->status->value)->toBe('graded');
});

it('limits students to open exams of their own class and section', function (): void {
    $fx = onlineExamFixture();
    $upcoming = makeExam($fx, ['starts_at' => '2030-01-09 09:00:00', 'ends_at' => '2030-01-09 10:00:00']);
    $limited = makeExam($fx);
    $limited->sections()->sync([$fx['section']->id]);
    $draft = makeExam($fx, ['status' => 'draft']);

    actAsStudent($fx['a']);
    $this->getJson('/api/v1/student/online-exams')->assertOk()->assertJsonCount(2, 'data')->assertJsonPath('data.0.state', 'upcoming');
    $this->postJson("/api/v1/student/online-exams/{$upcoming->id}/start")->assertStatus(409)->assertJsonPath('code', 'exam_not_open');
    $this->postJson("/api/v1/student/online-exams/{$draft->id}/start")->assertNotFound();
    $this->getJson("/api/v1/student/online-exams/{$limited->id}/paper")->assertNotFound();

    actAsStudent($fx['b']);
    $this->getJson('/api/v1/student/online-exams')->assertOk()->assertJsonCount(1, 'data');
    $this->postJson("/api/v1/student/online-exams/{$limited->id}/start")->assertNotFound();
});

it('ends the exam early and locks it once students have attempted it', function (): void {
    $fx = onlineExamFixture();
    $exam = makeExam($fx);
    actAsStudent($fx['a']);
    $this->postJson("/api/v1/student/online-exams/{$exam->id}/start")->assertOk();

    actAsExamAdmin();
    $base = "/api/v1/admin/online-exams/{$exam->id}";
    $this->postJson("$base/unpublish")->assertStatus(409)->assertJsonPath('code', 'exam_has_attempts');
    $this->deleteJson($base)->assertStatus(409)->assertJsonPath('code', 'exam_has_attempts');
    $this->putJson("$base/questions", ['questions' => []])->assertStatus(409)->assertJsonPath('code', 'exam_has_attempts');
    $this->postJson("$base/close")->assertOk()->assertJsonPath('data.status', 'closed')->assertJsonPath('data.attempts_count', 1);

    expect(OnlineExamAttempt::query()->firstOrFail()->status->value)->toBe('graded')
        ->and(OnlineExam::query()->findOrFail($exam->id)->ends_at->format('H:i'))->toBe('10:00');

    actAsStudent($fx['a']);
    $this->putJson("/api/v1/student/online-exams/{$exam->id}/answers", ['answers' => []])->assertStatus(409)->assertJsonPath('code', 'already_submitted');
});

it('scopes teachers to their own exams and students', function (): void {
    $fx = onlineExamFixture();
    $exam = makeExam($fx);
    $foreign = makeExam($fx, ['created_by' => null, 'title' => 'By the office']);

    actAsStudent($fx['b']);
    $this->postJson("/api/v1/student/online-exams/{$exam->id}/start")->assertOk();

    actAsExamTeacher($fx);
    $this->getJson('/api/v1/teacher/online-exams')->assertOk()->assertJsonCount(2, 'data');
    $this->postJson("/api/v1/teacher/online-exams/{$foreign->id}/close")->assertForbidden()->assertJsonPath('code', 'not_your_exam');
    // The student of section B is not theirs to see.
    $this->getJson("/api/v1/teacher/online-exams/{$exam->id}/attempts")->assertOk()->assertJsonCount(0, 'data');

    actingAsTeacher();
    $this->getJson("/api/v1/teacher/online-exams/{$exam->id}")->assertNotFound();
});
