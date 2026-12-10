<?php

use App\Enums\SystemRole;
use App\Models\OnlineExam;
use App\Models\Question;
use Laravel\Sanctum\Sanctum;

require_once __DIR__.'/../Learning/Fixtures.php';

/**
 * learningFixture() at 2030-01-08 10:00 with a two-mark MCQ and a five-mark short question by the teacher.
 *
 * @return array<string, mixed>
 */
function onlineExamFixture(): array
{
    test()->travelTo('2030-01-08 10:00:00');
    $fx = learningFixture();

    return $fx + ['mcq' => makeQuestion($fx), 'short' => makeQuestion($fx, ['type' => 'short', 'marks' => 5, 'body' => 'Explain.'])];
}

/**
 * @param  array<string, mixed>  $fx
 * @param  array<string, mixed>  $attributes
 */
function makeQuestion(array $fx, array $attributes = []): Question
{
    $question = Question::query()->create($attributes + [
        'school_class_id' => $fx['class']->id, 'subject_id' => $fx['subject']->id, 'type' => 'mcq', 'body' => 'Pick the right one.',
        'marks' => 2, 'difficulty' => 'easy', 'explanation' => 'Because.', 'created_by' => $fx['teacher']->user_id,
    ]);

    if ($question->type->value === 'mcq') {
        $question->options()->create(['text' => 'Right', 'is_correct' => true, 'sort_order' => 1]);
        $question->options()->create(['text' => 'Wrong', 'is_correct' => false, 'sort_order' => 2]);
    }

    return $question;
}

/**
 * A published exam of the teacher for the whole class: open from 09:00 to 12:00, 30 minutes per attempt.
 *
 * @param  array<string, mixed>  $fx
 * @param  array<string, mixed>  $attributes
 * @param  list<Question>|null  $questions
 */
function makeExam(array $fx, array $attributes = [], ?array $questions = null): OnlineExam
{
    $questions ??= [$fx['mcq'], $fx['short']];
    $exam = OnlineExam::query()->create($attributes + [
        'academic_session_id' => $fx['session']->id, 'school_class_id' => $fx['class']->id, 'subject_id' => $fx['subject']->id,
        'title' => 'Quiz', 'starts_at' => '2030-01-08 09:00:00', 'ends_at' => '2030-01-08 12:00:00', 'duration_minutes' => 30,
        'total_marks' => array_sum(array_map(fn (Question $q): float => (float) $q->marks, $questions)), 'pass_marks' => 2,
        'status' => 'published', 'created_by' => $fx['teacher']->user_id,
    ]);

    foreach ($questions as $i => $question) {
        $exam->examQuestions()->create(['question_id' => $question->id, 'marks' => $question->marks, 'sort_order' => $i + 1]);
    }

    return $exam;
}

/**
 * @param  array<string, mixed>  $fx
 */
function actAsExamTeacher(array $fx): void
{
    Sanctum::actingAs($fx['teacher']->user);
}

function actAsExamAdmin(): void
{
    signInAs(SystemRole::Admin);
}
