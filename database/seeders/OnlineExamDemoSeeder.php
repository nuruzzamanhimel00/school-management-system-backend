<?php

namespace Database\Seeders;

use App\Models\AcademicSession;
use App\Models\LiveClass;
use App\Models\OnlineExam;
use App\Models\Question;
use App\Models\QuestionCategory;
use App\Models\StudentEnrollment;
use App\Models\TeacherSubjectAssignment;
use App\Models\User;
use Illuminate\Database\Seeder;

/**
 * Local-only sample data for B7: a small question bank, an open and an upcoming online exam and one live class
 * for the class of student1@school.test. Run after the academic and student demo seeders.
 */
class OnlineExamDemoSeeder extends Seeder
{
    /** [body, marks, options (the first one is correct); none = short answer] */
    private const QUESTIONS = [
        ['Which of these is a prime number?', 2, ['7', '9', '15', '21']],
        ['What is 15 + 27?', 2, ['42', '32', '41', '52']],
        ['How many sides does a triangle have?', 1, ['3', '4', '5']],
        ['In a few words, what did you learn in the last class?', 5, []],
    ];

    public function run(): void
    {
        $session = AcademicSession::current();
        $student = User::query()->where('email', 'student1@school.test')->first()?->student;

        if ($session === null || $student === null || Question::query()->exists()) {
            return;
        }

        $enrollment = StudentEnrollment::query()->where('student_id', $student->id)->where('academic_session_id', $session->id)->first();

        if ($enrollment === null) {
            return;
        }

        $assignments = TeacherSubjectAssignment::query()->with(['teacher', 'subject'])
            ->where('academic_session_id', $session->id)->where('section_id', $enrollment->section_id)->get();
        $assignment = $assignments->first(fn (TeacherSubjectAssignment $a): bool => $a->subject->code === 'MATH') ?? $assignments->first();

        if ($assignment === null) {
            return;
        }

        $teacher = $assignment->teacher;
        $classId = $enrollment->school_class_id;
        $subjectId = $assignment->subject_id;

        $category = QuestionCategory::query()->create([
            'name' => 'Practice set', 'school_class_id' => $classId, 'subject_id' => $subjectId, 'created_by' => $teacher->user_id,
        ]);

        $questions = [];

        foreach (self::QUESTIONS as [$body, $marks, $options]) {
            $question = Question::query()->create([
                'question_category_id' => $category->id, 'school_class_id' => $classId, 'subject_id' => $subjectId,
                'type' => $options === [] ? 'short' : 'mcq', 'body' => $body, 'marks' => $marks, 'difficulty' => 'easy',
                'is_active' => true, 'created_by' => $teacher->user_id,
            ]);

            foreach ($options as $i => $text) {
                $question->options()->create(['text' => $text, 'is_correct' => $i === 0, 'sort_order' => $i + 1]);
            }

            $questions[] = $question;
        }

        $exams = [
            ['Weekly quiz', now()->subHour(), now()->addDays(7), $questions],
            ['Monthly online test', now()->addDays(3), now()->addDays(4), array_slice($questions, 0, 3)],
        ];

        foreach ($exams as [$title, $startsAt, $endsAt, $set]) {
            $exam = OnlineExam::query()->create([
                'academic_session_id' => $session->id, 'school_class_id' => $classId, 'subject_id' => $subjectId, 'title' => $title,
                'instructions' => 'Answer every question. Your answers are saved while you work.',
                'starts_at' => $startsAt, 'ends_at' => $endsAt, 'duration_minutes' => 20,
                'total_marks' => array_sum(array_map(fn (Question $q): float => (float) $q->marks, $set)), 'pass_marks' => 2,
                'randomize_questions' => false, 'show_result' => true, 'status' => 'published', 'created_by' => $teacher->user_id,
            ]);

            foreach ($set as $i => $question) {
                $exam->examQuestions()->create(['question_id' => $question->id, 'marks' => $question->marks, 'sort_order' => $i + 1]);
            }
        }

        LiveClass::query()->create([
            'academic_session_id' => $session->id, 'school_class_id' => $classId, 'section_id' => $enrollment->section_id,
            'subject_id' => $subjectId, 'teacher_id' => $teacher->id, 'title' => 'Revision class',
            'description' => 'We will go through last week\'s exercises.', 'scheduled_at' => now()->addDay()->setTime(10, 0),
            'duration_minutes' => 45, 'platform' => 'zoom', 'meeting_url' => 'https://zoom.us/j/0000000000',
            'status' => 'scheduled', 'created_by' => $teacher->user_id,
        ]);
    }
}
