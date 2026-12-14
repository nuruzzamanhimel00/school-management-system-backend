<?php

namespace Database\Seeders;

use App\Enums\AttemptStatus;
use App\Enums\ExamStatus;
use App\Enums\HomeworkStatus;
use App\Enums\HomeworkType;
use App\Enums\LessonStatus;
use App\Enums\LiveClassPlatform;
use App\Enums\LiveClassStatus;
use App\Enums\MarkStatus;
use App\Enums\MaterialType;
use App\Enums\OnlineExamStatus;
use App\Enums\QuestionDifficulty;
use App\Enums\QuestionType;
use App\Enums\ResultStatus;
use App\Enums\SubmissionStatus;
use App\Models\AcademicSession;
use App\Models\Chapter;
use App\Models\Classroom;
use App\Models\Exam;
use App\Models\ExamMark;
use App\Models\ExamResult;
use App\Models\ExamSubject;
use App\Models\ExamType;
use App\Models\Homework;
use App\Models\HomeworkSubmission;
use App\Models\Lesson;
use App\Models\LessonCompletion;
use App\Models\LessonDownload;
use App\Models\LiveClass;
use App\Models\OnlineExam;
use App\Models\OnlineExamAnswer;
use App\Models\OnlineExamAttempt;
use App\Models\Question;
use App\Models\QuestionCategory;
use App\Models\SchoolClass;
use App\Models\Section;
use App\Models\Student;
use App\Models\StudentEnrollment;
use App\Models\Subject;
use App\Models\Teacher;
use App\Models\TeacherSubjectAssignment;
use App\Models\User;
use App\Services\Exams\ExamCandidates;
use App\Services\Results\ResultProcessor;
use App\Services\Results\ResultService;
use Illuminate\Database\Seeder;

/**
 * Populates exam results, class test marks, homework submissions, lesson progress, expanded question bank,
 * graded & submitted online exam attempts, and live classes across statuses. Safe to re-run.
 */
class ComprehensiveExamsLearningDemoSeeder extends Seeder
{
    public function run(ResultProcessor $processor, ResultService $results, ExamCandidates $candidates): void
    {
        $session = AcademicSession::current();
        $admin = User::query()->where('email', 'admin@school.test')->first();

        if ($session === null || $admin === null) {
            return;
        }

        $this->publishHalfYearlyResults($session, $processor, $results, $admin);
        $this->seedPublishedClassTest($session, $processor, $results, $candidates, $admin);
        $this->seedExpandedLearningAndSubmissions($session);
        $this->seedQuestionBankAndAttempts($session);
        $this->seedLiveClasses($session);
    }

    private function publishHalfYearlyResults(AcademicSession $session, ResultProcessor $processor, ResultService $results, User $admin): void
    {
        $halfYearly = Exam::query()
            ->where('academic_session_id', $session->id)
            ->whereHas('examType', fn ($q) => $q->where('code', 'HY'))
            ->first();

        if ($halfYearly === null) {
            return;
        }

        if (! ExamResult::query()->where('exam_id', $halfYearly->id)->exists()) {
            $processor->process($halfYearly, null);
        }

        if (ExamResult::query()->where('exam_id', $halfYearly->id)->where('status', ResultStatus::Draft->value)->exists()) {
            $results->approve($halfYearly, $admin);
        }

        if (ExamResult::query()->where('exam_id', $halfYearly->id)->where('status', ResultStatus::Approved->value)->exists()) {
            $results->publish($halfYearly);
        }
    }

    private function seedPublishedClassTest(
        AcademicSession $session,
        ResultProcessor $processor,
        ResultService $results,
        ExamCandidates $candidates,
        User $admin,
    ): void {
        $ct = ExamType::query()->where('code', 'CT')->first();
        $six = SchoolClass::query()->where('level', 6)->first();
        $room = Classroom::query()->where('is_active', true)->orderBy('name')->first();
        $subjects = Subject::query()->whereIn('code', ['BAN', 'ENG', 'MATH'])->get()->keyBy('code');

        if ($ct === null || $six === null || $room === null || $subjects->count() < 3) {
            return;
        }

        $name = "First Term Class Test {$session->start_date->year}";
        $exam = Exam::query()->where('academic_session_id', $session->id)->where('name', $name)->first();

        if ($exam !== null && ExamResult::query()->where('exam_id', $exam->id)->exists()) {
            return;
        }

        if ($exam === null) {
            $exam = Exam::query()->create([
                'academic_session_id' => $session->id,
                'exam_type_id' => $ct->id,
                'name' => $name,
                'name_bn' => "প্রথম সাময়িক শ্রেণি পরীক্ষা {$session->start_date->year}",
                'start_date' => "{$session->start_date->year}-03-08",
                'end_date' => "{$session->start_date->year}-03-10",
                'status' => ExamStatus::Scheduled,
            ]);
            $exam->classes()->sync([$six->id]);
        }

        $teacherUserId = Teacher::query()->orderBy('id')->value('user_id');
        $papers = ExamSubject::query()->where('exam_id', $exam->id)->orderBy('id')->get();

        if ($papers->isEmpty()) {
            $papers = collect(['BAN', 'ENG', 'MATH'])->values()->map(fn (string $code, int $pIdx): ExamSubject => ExamSubject::query()->create([
                'exam_id' => $exam->id,
                'school_class_id' => $six->id,
                'subject_id' => $subjects[$code]->id,
                'exam_date' => sprintf('%d-03-%02d', $session->start_date->year, 8 + $pIdx),
                'start_time' => '09:30:00',
                'duration_minutes' => 90,
                'classroom_id' => $room->id,
                'total_marks' => 50,
                'pass_marks' => 17,
                'written_max' => 35,
                'mcq_max' => 15,
            ]));
        }

        foreach ($papers as $pIdx => $paper) {
            foreach ($candidates->enrollments($exam, $six->id)->values() as $sIdx => $enrollment) {
                if (! array_key_exists($paper->subject_id, $candidates->subjectMap($enrollment))) {
                    continue;
                }

                $score = 26 + (($sIdx * 7 + $pIdx * 5) % 22);
                $written = (int) floor($score * 0.7);
                ExamMark::query()->create([
                    'exam_id' => $exam->id,
                    'exam_subject_id' => $paper->id,
                    'student_enrollment_id' => $enrollment->id,
                    'student_id' => $enrollment->student_id,
                    'written' => $written,
                    'mcq' => $score - $written,
                    'total' => $score,
                    'is_absent' => false,
                    'status' => MarkStatus::Approved,
                    'entered_by' => $teacherUserId,
                    'verified_by' => $admin->id,
                    'approved_by' => $admin->id,
                    'verified_at' => now()->subMonths(2),
                    'approved_at' => now()->subMonths(2),
                ]);
            }
        }

        $processor->process($exam, null);
        $results->approve($exam, $admin);
        $results->publish($exam);
    }

    private function seedExpandedLearningAndSubmissions(AcademicSession $session): void
    {
        $six = SchoolClass::query()->where('level', 6)->first();
        $nine = SchoolClass::query()->where('level', 9)->first();
        $math = Subject::query()->where('code', 'MATH')->first();
        $eng = Subject::query()->where('code', 'ENG')->first();

        if ($six === null || $math === null || $eng === null) {
            return;
        }

        $sixSections = Section::query()->where('school_class_id', $six->id)->orderBy('name')->get();
        $mathAssignment = TeacherSubjectAssignment::query()
            ->with('teacher')
            ->where('academic_session_id', $session->id)
            ->where('subject_id', $math->id)
            ->whereIn('section_id', $sixSections->pluck('id'))
            ->first();

        if ($mathAssignment !== null) {
            $chapter = Chapter::query()->where('school_class_id', $six->id)->where('subject_id', $math->id)->first();
            $teacher = $mathAssignment->teacher;

            // Add a draft & archived lesson to test status filter
            $draftLesson = Lesson::query()->firstOrCreate(
                ['academic_session_id' => $session->id, 'school_class_id' => $six->id, 'title' => 'Fractions and Decimals (Draft)'],
                [
                    'subject_id' => $math->id,
                    'teacher_id' => $teacher->id,
                    'chapter_id' => $chapter?->id,
                    'description' => 'Upcoming lesson outline under preparation.',
                    'status' => LessonStatus::Draft->value,
                    'created_by' => $teacher->user_id,
                ],
            );
            $draftLesson->sections()->syncWithoutDetaching($sixSections->pluck('id')->all());
            $draftLesson->materials()->firstOrCreate(
                ['title' => 'Fractions Lecture Sheet'],
                ['type' => MaterialType::LectureSheet->value, 'body' => 'Step-by-step fraction simplification rules.', 'sort_order' => 1],
            );

            // Add an Assignment type + closed homework
            foreach ($sixSections as $section) {
                $assign = Homework::query()->firstOrCreate(
                    ['academic_session_id' => $session->id, 'section_id' => $section->id, 'title' => 'Term Project: Geometry in Daily Life'],
                    [
                        'school_class_id' => $six->id,
                        'subject_id' => $math->id,
                        'teacher_id' => $teacher->id,
                        'type' => HomeworkType::Assignment->value,
                        'description' => 'Collect 5 real-life examples of angles and triangles with hand-drawn diagrams.',
                        'total_marks' => 20,
                        'due_at' => now()->addDays(10),
                        'allow_late' => true,
                        'status' => HomeworkStatus::Published->value,
                        'created_by' => $teacher->user_id,
                    ],
                );

                Homework::query()->firstOrCreate(
                    ['academic_session_id' => $session->id, 'section_id' => $section->id, 'title' => 'Completed Exercise: Place Value Sheet'],
                    [
                        'school_class_id' => $six->id,
                        'subject_id' => $math->id,
                        'teacher_id' => $teacher->id,
                        'type' => HomeworkType::Homework->value,
                        'description' => 'Solve exercises 1.1 problems 1 to 10.',
                        'total_marks' => 10,
                        'due_at' => now()->subDays(5),
                        'allow_late' => false,
                        'status' => HomeworkStatus::Closed->value,
                        'created_by' => $teacher->user_id,
                    ],
                );
            }

            // Seed Lesson completions & material downloads for enrolled Class 6 students
            $publishedLessons = Lesson::query()->where('academic_session_id', $session->id)->where('status', LessonStatus::Published->value)->with('materials')->get();
            $sixStudentIds = StudentEnrollment::query()->where('academic_session_id', $session->id)->where('school_class_id', $six->id)->pluck('student_id')->take(6);

            foreach ($publishedLessons->take(2) as $lesson) {
                foreach ($sixStudentIds as $sIdx => $studentId) {
                    LessonCompletion::query()->firstOrCreate(
                        ['lesson_id' => $lesson->id, 'student_id' => $studentId],
                        ['completed_at' => now()->subDays($sIdx + 1)],
                    );
                    $mat = $lesson->materials->first();
                    $student = Student::query()->find($studentId);
                    if ($mat !== null && $student !== null && $student->user_id !== null) {
                        LessonDownload::query()->firstOrCreate(
                            ['lesson_material_id' => $mat->id, 'user_id' => $student->user_id],
                            ['student_id' => $student->id, 'downloaded_at' => now()->subDays($sIdx + 1)],
                        );
                    }
                }
            }

            // Seed 12 homework submissions (submitted, checked, returned, late)
            $homeworks = Homework::query()->where('academic_session_id', $session->id)->where('school_class_id', $six->id)->get();
            foreach ($homeworks as $hwIdx => $hw) {
                $enrollments = StudentEnrollment::query()->where('academic_session_id', $session->id)->where('section_id', $hw->section_id)->take(3)->get();
                foreach ($enrollments as $eIdx => $enr) {
                    $status = match (($hwIdx + $eIdx) % 3) {
                        0 => SubmissionStatus::Checked,
                        1 => SubmissionStatus::Submitted,
                        default => SubmissionStatus::Returned,
                    };

                    HomeworkSubmission::query()->firstOrCreate(
                        ['homework_id' => $hw->id, 'student_id' => $enr->student_id],
                        [
                            'submitted_at' => now()->subDays(2)->addHours($eIdx),
                            'body' => 'Completed all assigned exercises neatly in my class notebook.',
                            'is_late' => $eIdx === 2,
                            'status' => $status->value,
                            'marks' => $status === SubmissionStatus::Checked ? max(5, (float) $hw->total_marks - ($eIdx + 1)) : null,
                            'feedback' => $status === SubmissionStatus::Checked
                                ? 'Well structured work. Review step 3 carefully.'
                                : ($status === SubmissionStatus::Returned ? 'Please include proper units on answers 4 and 5 and resubmit.' : null),
                            'checked_by' => $status !== SubmissionStatus::Submitted ? $teacher->user_id : null,
                            'checked_at' => $status !== SubmissionStatus::Submitted ? now()->subDay() : null,
                        ],
                    );
                }
            }
        }

        // Also seed one Class 9 Science lesson & homework so student3@school.test has full data
        if ($nine !== null) {
            $nineSecA = Section::query()->where('school_class_id', $nine->id)->where('name', 'A')->first();
            $nineAssignment = $nineSecA !== null
                ? TeacherSubjectAssignment::query()->with('teacher')->where('academic_session_id', $session->id)->where('section_id', $nineSecA->id)->first()
                : null;

            if ($nineAssignment !== null) {
                $ch9 = Chapter::query()->firstOrCreate(
                    ['school_class_id' => $nine->id, 'subject_id' => $nineAssignment->subject_id, 'title' => 'Chapter 1: Foundation Overview'],
                    ['sort_order' => 1],
                );
                $l9 = Lesson::query()->firstOrCreate(
                    ['academic_session_id' => $session->id, 'school_class_id' => $nine->id, 'title' => 'Class 9 Orientation & Core Concepts'],
                    [
                        'subject_id' => $nineAssignment->subject_id,
                        'teacher_id' => $nineAssignment->teacher_id,
                        'chapter_id' => $ch9->id,
                        'description' => 'Introductory overview and board exam expectations.',
                        'status' => LessonStatus::Published->value,
                        'created_by' => $nineAssignment->teacher->user_id,
                    ],
                );
                $l9->sections()->syncWithoutDetaching([$nineSecA->id]);

                Homework::query()->firstOrCreate(
                    ['academic_session_id' => $session->id, 'section_id' => $nineSecA->id, 'title' => 'Summary Note: Unit 1 Core Principles'],
                    [
                        'school_class_id' => $nine->id,
                        'subject_id' => $nineAssignment->subject_id,
                        'teacher_id' => $nineAssignment->teacher_id,
                        'type' => HomeworkType::Homework->value,
                        'description' => 'Prepare a concise summary page before the next class.',
                        'total_marks' => 10,
                        'due_at' => now()->addDays(5),
                        'allow_late' => true,
                        'status' => HomeworkStatus::Published->value,
                        'created_by' => $nineAssignment->teacher->user_id,
                    ],
                );
            }
        }
    }

    private function seedQuestionBankAndAttempts(AcademicSession $session): void
    {
        $six = SchoolClass::query()->where('level', 6)->first();
        $subjects = Subject::query()->whereIn('code', ['BAN', 'ENG', 'MATH', 'SCI'])->get()->keyBy('code');
        $teacher = Teacher::query()->orderBy('id')->first();
        $student1 = User::query()->where('email', 'student1@school.test')->first()?->student;
        $student2 = User::query()->where('email', 'student2@school.test')->first()?->student;

        if ($six === null || $teacher === null || $subjects->count() < 4) {
            return;
        }

        $extraBank = [
            'ENG' => ['Grammar Practice', [
                ['Choose the correct plural of "child".', 2, QuestionDifficulty::Easy, ['children', 'childs', 'childes', 'childrens']],
                ['Which word is a noun?', 2, QuestionDifficulty::Medium, ['Honesty', 'Quickly', 'Bright', 'Run']],
                ['Write two sentences using the present continuous tense.', 4, QuestionDifficulty::Hard, []],
            ]],
            'BAN' => ['ব্যাকরণ ও গদ্য', [
                ['"সততার পুরস্কার" গল্পটির রচয়িতা কে?', 2, QuestionDifficulty::Easy, ['ড. মুহম্মদ শহীদুল্লাহ', 'কাজী নজরুল ইসলাম', 'রবীন্দ্রনাথ ঠাকুর', 'বেগম রোকেয়া']],
                ['বাংলা বর্ণমালায় স্বরবর্ণ কয়টি?', 2, QuestionDifficulty::Easy, ['১১টি', '১২টি', '৩৯টি', '৫০টি']],
            ]],
            'SCI' => ['Measurement & Matter', [
                ['What is the SI unit of length?', 2, QuestionDifficulty::Easy, ['Metre', 'Gram', 'Second', 'Kelvin']],
                ['Explain the difference between mass and weight.', 4, QuestionDifficulty::Medium, []],
            ]],
        ];

        $math = $subjects->get('MATH');
        foreach ($extraBank as $code => [$catName, $qList]) {
            $subject = $subjects->get($code);
            if ($subject === null) {
                continue;
            }

            $category = QuestionCategory::query()->firstOrCreate(
                ['name' => $catName, 'school_class_id' => $six->id, 'subject_id' => $subject->id],
                ['created_by' => $teacher->user_id],
            );

            foreach ($qList as [$body, $marks, $diff, $options]) {
                $q = Question::query()->firstOrCreate(
                    ['school_class_id' => $six->id, 'subject_id' => $subject->id, 'body' => $body],
                    [
                        'question_category_id' => $category->id,
                        'type' => $options === [] ? QuestionType::Short->value : QuestionType::Mcq->value,
                        'marks' => $marks,
                        'difficulty' => $diff->value,
                        'is_active' => true,
                        'created_by' => $teacher->user_id,
                    ],
                );

                if ($q->options()->doesntExist()) {
                    foreach ($options as $oIdx => $text) {
                        $q->options()->create(['text' => $text, 'is_correct' => $oIdx === 0, 'sort_order' => $oIdx + 1]);
                    }
                }
            }
        }

        // Link section scopes on existing online exams
        $sections = Section::query()->where('school_class_id', $six->id)->pluck('id')->all();
        foreach (OnlineExam::query()->where('academic_session_id', $session->id)->get() as $exam) {
            $exam->sections()->syncWithoutDetaching($sections);
        }

        // Add one past closed online exam + graded attempt for student1, plus submitted attempt on active quiz for student2
        if ($math !== null) {
            $mathQuestions = Question::query()->where('school_class_id', $six->id)->where('subject_id', $math->id)->with('options')->get();
            $closedExam = OnlineExam::query()->firstOrCreate(
                ['academic_session_id' => $session->id, 'title' => 'Diagnostic Math Assessment'],
                [
                    'school_class_id' => $six->id,
                    'subject_id' => $math->id,
                    'instructions' => 'Completed baseline test.',
                    'starts_at' => now()->subDays(12),
                    'ends_at' => now()->subDays(10),
                    'duration_minutes' => 15,
                    'total_marks' => $mathQuestions->sum('marks'),
                    'pass_marks' => 4,
                    'randomize_questions' => false,
                    'show_result' => true,
                    'status' => OnlineExamStatus::Closed->value,
                    'created_by' => $teacher->user_id,
                ],
            );

            if ($closedExam->examQuestions()->doesntExist()) {
                foreach ($mathQuestions as $i => $question) {
                    $closedExam->examQuestions()->create(['question_id' => $question->id, 'marks' => $question->marks, 'sort_order' => $i + 1]);
                }
            }
            $closedExam->sections()->syncWithoutDetaching($sections);

            // Graded attempt for student1
            if ($student1 !== null && ! OnlineExamAttempt::query()->where('online_exam_id', $closedExam->id)->where('student_id', $student1->id)->exists()) {
                $attempt = OnlineExamAttempt::query()->create([
                    'online_exam_id' => $closedExam->id,
                    'student_id' => $student1->id,
                    'started_at' => now()->subDays(11)->setTime(10, 0),
                    'expires_at' => now()->subDays(11)->setTime(10, 15),
                    'submitted_at' => now()->subDays(11)->setTime(10, 12),
                    'question_order' => $mathQuestions->pluck('id')->all(),
                    'score' => max(1, $mathQuestions->sum('marks') - 1),
                    'status' => AttemptStatus::Graded->value,
                ]);

                foreach ($mathQuestions as $q) {
                    $correctOpt = $q->options->firstWhere('is_correct', true);
                    OnlineExamAnswer::query()->create([
                        'attempt_id' => $attempt->id,
                        'question_id' => $q->id,
                        'question_option_id' => $correctOpt?->id,
                        'answer_text' => $q->type === QuestionType::Short ? 'We learned prime factorization and geometric shapes.' : null,
                        'is_correct' => true,
                        'marks_awarded' => $q->type === QuestionType::Short ? max(1, (float) $q->marks - 1) : (float) $q->marks,
                        'graded_by' => $teacher->user_id,
                    ]);
                }
            }

            // Submitted (pending short-answer grading) attempt on active Weekly quiz for student2
            $openQuiz = OnlineExam::query()->where('academic_session_id', $session->id)->where('title', 'Weekly quiz')->first();
            if ($openQuiz !== null && $student2 !== null && ! OnlineExamAttempt::query()->where('online_exam_id', $openQuiz->id)->where('student_id', $student2->id)->exists()) {
                $attempt = OnlineExamAttempt::query()->create([
                    'online_exam_id' => $openQuiz->id,
                    'student_id' => $student2->id,
                    'started_at' => now()->subMinutes(20),
                    'expires_at' => now(),
                    'submitted_at' => now()->subMinutes(5),
                    'question_order' => $mathQuestions->pluck('id')->all(),
                    'score' => null,
                    'status' => AttemptStatus::Submitted->value,
                ]);

                foreach ($mathQuestions as $q) {
                    $correctOpt = $q->options->firstWhere('is_correct', true);
                    OnlineExamAnswer::query()->create([
                        'attempt_id' => $attempt->id,
                        'question_id' => $q->id,
                        'question_option_id' => $correctOpt?->id,
                        'answer_text' => $q->type === QuestionType::Short ? 'We practiced properties of triangles.' : null,
                        'is_correct' => $q->type === QuestionType::Mcq ? true : null,
                        'marks_awarded' => $q->type === QuestionType::Mcq ? (float) $q->marks : null,
                        'graded_by' => null,
                    ]);
                }
            }
        }
    }

    private function seedLiveClasses(AcademicSession $session): void
    {
        $six = SchoolClass::query()->where('level', 6)->first();
        $sections = $six !== null ? Section::query()->where('school_class_id', $six->id)->orderBy('name')->get() : collect();
        $subjects = Subject::query()->whereIn('code', ['BAN', 'ENG', 'SCI'])->get()->keyBy('code');
        $teachers = Teacher::query()->orderBy('id')->take(3)->get()->values();

        if ($six === null || $sections->isEmpty() || $teachers->count() < 3) {
            return;
        }

        $classes = [
            ['Bangla Grammar Interactive Session', 'BAN', 0, LiveClassPlatform::GoogleMeet, LiveClassStatus::Live, now()->subMinutes(10), 'https://meet.google.com/demo-ban-101'],
            ['English Reading & Spoken Clinic', 'ENG', 1, LiveClassPlatform::Zoom, LiveClassStatus::Completed, now()->subDays(3), 'https://zoom.us/j/1122334455'],
            ['Science Experiment Q&A', 'SCI', 2, LiveClassPlatform::Other, LiveClassStatus::Cancelled, now()->addDays(2), 'https://meet.jit.si/demo-science-6'],
        ];

        foreach ($classes as $idx => [$title, $code, $tIdx, $platform, $status, $scheduledAt, $url]) {
            $subject = $subjects->get($code);
            $teacher = $teachers->get($tIdx);

            if ($subject === null || $teacher === null) {
                continue;
            }

            LiveClass::query()->firstOrCreate(
                ['academic_session_id' => $session->id, 'title' => $title],
                [
                    'school_class_id' => $six->id,
                    'section_id' => $sections[$idx % $sections->count()]->id,
                    'subject_id' => $subject->id,
                    'teacher_id' => $teacher->id,
                    'description' => 'Live interactive class for students of Class 6.',
                    'scheduled_at' => $scheduledAt,
                    'duration_minutes' => 45,
                    'platform' => $platform->value,
                    'meeting_url' => $url,
                    'status' => $status->value,
                    'created_by' => $teacher->user_id,
                ],
            );
        }
    }
}
