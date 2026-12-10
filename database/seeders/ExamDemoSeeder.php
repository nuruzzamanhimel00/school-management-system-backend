<?php

namespace Database\Seeders;

use App\Enums\ExamStatus;
use App\Enums\MarkStatus;
use App\Models\AcademicSession;
use App\Models\Classroom;
use App\Models\Exam;
use App\Models\ExamMark;
use App\Models\ExamSubject;
use App\Models\ExamType;
use App\Models\SchoolClass;
use App\Models\Subject;
use App\Models\Teacher;
use App\Models\User;
use App\Services\Exams\ExamCandidates;
use App\Services\Exams\SeatPlanService;
use Illuminate\Database\Seeder;
use Illuminate\Support\Collection;

/**
 * Local-only sample data for B5: a Class 6 half-yearly exam whose marks are all approved (ready for result
 * processing) and an annual exam without marks, so karim.hossain@school.test can enter Bangla marks.
 * Run after StudentDemoSeeder and ExamSeeder.
 */
class ExamDemoSeeder extends Seeder
{
    public function run(ExamCandidates $candidates, SeatPlanService $seats): void
    {
        $session = AcademicSession::current();
        $six = SchoolClass::query()->where('level', 6)->first();

        if ($session === null || $six === null || Exam::query()->exists()) {
            return;
        }

        $subjects = Subject::query()->whereIn('code', ['BAN', 'ENG', 'MATH', 'SCI'])->get()->keyBy('code');
        $year = $session->start_date->year;
        $rooms = Classroom::query()->where('is_active', true)->whereNotNull('capacity')->orderBy('name')->take(2)->get();

        $halfYearly = $this->exam($session, $six, 'HY', "Half Yearly Examination $year", "অর্ধ-বার্ষিক পরীক্ষা $year", "$year-06-07", "$year-06-11");

        if ($halfYearly === null || $subjects->count() < 4 || $rooms->isEmpty()) {
            return;
        }

        $this->enterMarks($candidates, $halfYearly, $this->papers($halfYearly, $six, $subjects, ["$year-06-07", "$year-06-08", "$year-06-09", "$year-06-10"], $rooms->first()));

        $annual = $this->exam($session, $six, 'AN', "Annual Examination $year", "বার্ষিক পরীক্ষা $year", "$year-12-13", "$year-12-20");

        if ($annual === null) {
            return;
        }

        $papers = $this->papers($annual, $six, $subjects, ["$year-12-13", "$year-12-14", "$year-12-15", "$year-12-17"], $rooms->first());
        $seats->generate($annual, [$six->id], array_values($rooms->modelKeys()));

        foreach (Teacher::query()->orderBy('id')->take($rooms->count())->get() as $i => $teacher) {
            $annual->invigilators()->create([
                'exam_subject_id' => $papers->first()->id,
                'classroom_id' => $rooms[$i]->id,
                'teacher_id' => $teacher->id,
                'date' => "$year-12-13",
            ]);
        }
    }

    private function exam(AcademicSession $session, SchoolClass $class, string $typeCode, string $name, string $nameBn, string $start, string $end): ?Exam
    {
        $type = ExamType::query()->where('code', $typeCode)->first();

        if ($type === null) {
            return null;
        }

        $exam = Exam::query()->create([
            'academic_session_id' => $session->id, 'exam_type_id' => $type->id, 'name' => $name, 'name_bn' => $nameBn,
            'start_date' => $start, 'end_date' => $end, 'status' => ExamStatus::Scheduled,
        ]);
        $exam->classes()->sync([$class->id]);

        return $exam;
    }

    /**
     * @param  Collection<string, Subject>  $subjects  keyed by code
     * @param  list<string>  $dates
     * @return Collection<int, ExamSubject>
     */
    private function papers(Exam $exam, SchoolClass $class, Collection $subjects, array $dates, Classroom $room): Collection
    {
        return collect(['BAN', 'ENG', 'MATH', 'SCI'])->map(fn (string $code, int $i): ExamSubject => ExamSubject::query()->create([
            'exam_id' => $exam->id, 'school_class_id' => $class->id, 'subject_id' => $subjects[$code]->id,
            'exam_date' => $dates[$i], 'start_time' => '10:00:00', 'duration_minutes' => 180, 'classroom_id' => $room->id,
            'total_marks' => 100, 'pass_marks' => 33, 'written_max' => 70, 'mcq_max' => 30,
        ]));
    }

    /**
     * Varied but repeatable marks: one failed paper and one absence among otherwise passing students.
     *
     * @param  Collection<int, ExamSubject>  $papers
     */
    private function enterMarks(ExamCandidates $candidates, Exam $exam, Collection $papers): void
    {
        $teacherId = Teacher::query()->orderBy('id')->value('user_id');
        $approverId = User::query()->orderBy('id')->value('id');
        $now = now();

        foreach ($papers->values() as $p => $paper) {
            foreach ($candidates->enrollments($exam, $paper->school_class_id)->values() as $s => $enrollment) {
                if (! array_key_exists($paper->subject_id, $candidates->subjectMap($enrollment))) {
                    continue;
                }

                $absent = $s === 7 && $p === 3;
                $score = $s === 5 && $p === 2 ? 24 : 45 + (($s * 17 + $p * 11) % 50);
                $written = (int) floor($score * 0.7);

                ExamMark::query()->create([
                    'exam_id' => $exam->id, 'exam_subject_id' => $paper->id,
                    'student_enrollment_id' => $enrollment->id, 'student_id' => $enrollment->student_id,
                    'written' => $absent ? null : $written, 'mcq' => $absent ? null : $score - $written,
                    'total' => $absent ? 0 : $score, 'is_absent' => $absent, 'status' => MarkStatus::Approved,
                    'entered_by' => $teacherId, 'verified_by' => $approverId, 'verified_at' => $now,
                    'approved_by' => $approverId, 'approved_at' => $now,
                ]);
            }
        }
    }
}
