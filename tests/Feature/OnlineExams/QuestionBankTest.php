<?php

require_once __DIR__.'/Fixtures.php';

/**
 * @param  array<string, mixed>  $fx
 * @param  array<string, mixed>  $overrides
 * @return array<string, mixed>
 */
function questionPayload(array $fx, array $overrides = []): array
{
    return $overrides + [
        'school_class_id' => $fx['class']->id, 'subject_id' => $fx['subject']->id, 'type' => 'mcq', 'body' => 'Two plus two?',
        'marks' => 2, 'difficulty' => 'easy',
        'options' => [['text' => 'Four', 'is_correct' => true], ['text' => 'Five', 'is_correct' => false]],
    ];
}

it('creates questions for the teacher\'s own subjects only', function (): void {
    $fx = onlineExamFixture();
    actAsExamTeacher($fx);

    $this->postJson('/api/v1/teacher/questions', questionPayload($fx))->assertCreated()
        ->assertJsonPath('data.options.0.is_correct', true)->assertJsonPath('data.marks', '2.00')->assertJsonPath('data.can_edit', true);

    $this->postJson('/api/v1/teacher/questions', questionPayload($fx, ['options' => [['text' => 'A', 'is_correct' => false], ['text' => 'B', 'is_correct' => false]]]))
        ->assertUnprocessable()->assertJsonValidationErrors('options');

    $this->getJson('/api/v1/teacher/question-bank/options')->assertOk()->assertJsonPath('data.classes.0.sections.0.id', $fx['section']->id);

    actingAsTeacher();
    $this->postJson('/api/v1/teacher/questions', questionPayload($fx))->assertForbidden()->assertJsonPath('code', 'not_your_subject');
    $this->getJson('/api/v1/teacher/questions')->assertOk()->assertJsonCount(0, 'data');
});

it('lets a teacher change only their own questions', function (): void {
    $fx = onlineExamFixture();
    $office = makeQuestion($fx, ['created_by' => null]);
    actAsExamTeacher($fx);

    $this->getJson('/api/v1/teacher/questions')->assertOk()->assertJsonCount(3, 'data');
    $this->deleteJson("/api/v1/teacher/questions/{$office->id}")->assertForbidden()->assertJsonPath('code', 'not_your_question');
});

it('freezes the marking of an attempted question', function (): void {
    $fx = onlineExamFixture();
    $exam = makeExam($fx, [], [$fx['mcq']]);
    actAsStudent($fx['a']);
    $this->postJson("/api/v1/student/online-exams/{$exam->id}/start")->assertOk();

    actAsExamAdmin();
    $url = "/api/v1/admin/questions/{$fx['mcq']->id}";
    $same = questionPayload($fx, ['body' => 'Reworded', 'options' => [['text' => 'Right', 'is_correct' => true], ['text' => 'Wrong', 'is_correct' => false]]]);

    $this->putJson($url, $same)->assertOk()->assertJsonPath('data.body', 'Reworded')->assertJsonPath('data.in_use', true);
    $this->putJson($url, ['marks' => 3] + $same)->assertStatus(409)->assertJsonPath('code', 'question_in_use');
    $this->putJson($url, questionPayload($fx))->assertStatus(409)->assertJsonPath('code', 'question_in_use');
    $this->deleteJson($url)->assertStatus(409)->assertJsonPath('code', 'question_in_use');
});

it('keeps categories and academic records that are in use', function (): void {
    $fx = onlineExamFixture();
    actAsExamAdmin();

    $id = $this->postJson('/api/v1/admin/question-categories', ['name' => 'Algebra', 'subject_id' => $fx['subject']->id, 'school_class_id' => $fx['class']->id])
        ->assertCreated()->json('data.id');
    $fx['mcq']->update(['question_category_id' => $id]);

    $this->getJson('/api/v1/admin/question-categories')->assertOk()->assertJsonPath('data.0.questions_count', 1);
    $this->deleteJson("/api/v1/admin/question-categories/$id")->assertStatus(409)->assertJsonPath('code', 'in_use');
    $this->deleteJson("/api/v1/admin/subjects/{$fx['subject']->id}")->assertStatus(409)->assertJsonPath('code', 'in_use');
});
