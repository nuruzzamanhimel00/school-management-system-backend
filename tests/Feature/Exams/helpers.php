<?php

use App\Models\ClassSubject;
use App\Models\Exam;
use App\Models\ExamSubject;
use App\Models\ExamType;
use App\Models\Subject;
use App\Models\TeacherSubjectAssignment;

/**
 * The routine fixture plus a second (unassigned) subject and a scheduled exam on 2030-03-01…20 whose paper of
 * the fixture subject (written 70 + MCQ 30, 02 March 10:00) the fixture teacher may mark.
 *
 * @return array<string, mixed>
 */
function examFixture(bool $withPapers = true): array
{
    $fx = routineFixture();
    $english = Subject::factory()->create();
    ClassSubject::query()->create(['school_class_id' => $fx['class']->id, 'subject_id' => $english->id]);
    TeacherSubjectAssignment::query()->create([
        'academic_session_id' => $fx['session']->id, 'teacher_id' => $fx['teacher']->id,
        'section_id' => $fx['section']->id, 'subject_id' => $fx['subject']->id,
    ]);

    $exam = Exam::query()->create([
        'academic_session_id' => $fx['session']->id, 'exam_type_id' => ExamType::query()->where('code', 'HY')->value('id'),
        'name' => 'Half yearly', 'start_date' => '2030-03-01', 'end_date' => '2030-03-20', 'status' => $withPapers ? 'scheduled' : 'draft',
    ]);
    $exam->classes()->sync([$fx['class']->id]);

    $fx += ['english' => $english, 'exam' => $exam];

    if ($withPapers) {
        $fx['paper'] = ExamSubject::query()->create([
            'exam_id' => $exam->id, 'school_class_id' => $fx['class']->id, 'subject_id' => $fx['subject']->id,
            'exam_date' => '2030-03-02', 'start_time' => '10:00:00', 'duration_minutes' => 180,
            'total_marks' => 100, 'pass_marks' => 33, 'written_max' => 70, 'mcq_max' => 30,
        ]);
    }

    return $fx;
}

/**
 * @param  array<string, mixed>  $fx
 */
function examFixtureExtraExam(array $fx): Exam
{
    $exam = $fx['exam']->replicate();
    $exam->fill(['name' => 'Another exam'])->save();
    $exam->classes()->sync([$fx['class']->id]);

    return $exam;
}
