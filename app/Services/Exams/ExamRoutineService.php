<?php

namespace App\Services\Exams;

use App\Enums\ExamStatus;
use App\Models\Exam;
use App\Models\ExamInvigilator;
use App\Models\ExamSeatPlan;
use App\Models\ExamSubject;
use App\Models\Student;
use App\Models\Teacher;
use App\Services\Learning\Learner;
use App\Support\TimeValue;
use Illuminate\Database\Eloquent\Builder;

/**
 * The exam routine as the panels see it: a student's own papers and seat, a teacher's invigilation duties.
 * Draft exams are invisible.
 */
class ExamRoutineService
{
    public function __construct(
        private readonly Learner $learner,
        private readonly ExamCandidates $candidates,
    ) {}

    /**
     * @return list<array<string, mixed>>
     */
    public function forStudent(Student $student): array
    {
        $enrollment = $this->learner->enrollment($student);

        if ($enrollment === null) {
            return [];
        }

        $subjects = array_keys($this->candidates->subjectMap($enrollment));

        $exams = Exam::query()
            ->with(['subjects' => fn ($q) => $q->where('school_class_id', $enrollment->school_class_id)->whereIn('subject_id', $subjects), 'subjects.subject', 'subjects.classroom'])
            ->where('academic_session_id', $enrollment->academic_session_id)
            ->whereIn('status', [ExamStatus::Scheduled, ExamStatus::Published])
            ->whereHas('classes', fn (Builder $q) => $q->where('school_classes.id', $enrollment->school_class_id))
            ->orderByDesc('start_date')->orderByDesc('id')
            ->get();

        $seats = ExamSeatPlan::query()->with('classroom')->where('student_id', $student->id)
            ->whereIn('exam_id', $exams->modelKeys())->get()->keyBy('exam_id');

        return array_values($exams->map(function (Exam $exam) use ($seats): array {
            $seat = $seats->get($exam->id);

            return [
                'id' => $exam->id,
                'name' => $exam->name,
                'name_bn' => $exam->name_bn,
                'status' => $exam->status->value,
                'start_date' => $exam->start_date->format('Y-m-d'),
                'end_date' => $exam->end_date->format('Y-m-d'),
                'papers' => array_values($exam->subjects
                    ->sortBy(fn (ExamSubject $paper): string => ($paper->exam_date?->format('Y-m-d') ?? '9999-99-99').' '.($paper->start_time ?? '99:99'))
                    ->map(fn (ExamSubject $paper): array => [
                        'subject' => ['id' => $paper->subject->id, 'name' => $paper->subject->name, 'name_bn' => $paper->subject->name_bn, 'code' => $paper->subject->code],
                        'exam_date' => $paper->exam_date?->format('Y-m-d'),
                        'start_time' => TimeValue::short($paper->start_time),
                        'duration_minutes' => $paper->duration_minutes,
                        'classroom' => $paper->classroom === null ? null : ['name' => $paper->classroom->name, 'room_no' => $paper->classroom->room_no],
                        'total_marks' => $paper->total_marks,
                        'pass_marks' => $paper->pass_marks,
                    ])->all()),
                'seat' => $seat === null ? null : [
                    'classroom' => ['name' => $seat->classroom->name, 'room_no' => $seat->classroom->room_no],
                    'seat_no' => $seat->seat_no,
                ],
            ];
        })->all());
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function dutiesFor(Teacher $teacher): array
    {
        $duties = ExamInvigilator::query()->with(['exam', 'classroom', 'examSubject.subject'])
            ->where('teacher_id', $teacher->id)
            ->whereHas('exam', fn (Builder $q) => $q->whereIn('status', [ExamStatus::Scheduled, ExamStatus::Published]))
            ->orderByDesc('date')->orderByDesc('id')
            ->limit(200)->get();

        return array_values($duties->map(fn (ExamInvigilator $duty): array => [
            'id' => $duty->id,
            'exam' => ['id' => $duty->exam->id, 'name' => $duty->exam->name, 'name_bn' => $duty->exam->name_bn],
            'date' => $duty->date->format('Y-m-d'),
            'start_time' => TimeValue::short($duty->examSubject?->start_time),
            'duration_minutes' => $duty->examSubject?->duration_minutes,
            'classroom' => ['name' => $duty->classroom->name, 'room_no' => $duty->classroom->room_no],
            'subject' => $duty->examSubject === null ? null : [
                'id' => $duty->examSubject->subject->id,
                'name' => $duty->examSubject->subject->name,
                'name_bn' => $duty->examSubject->subject->name_bn,
            ],
        ])->all());
    }
}
