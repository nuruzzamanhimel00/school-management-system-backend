<?php

namespace App\Services\Exams;

use App\Exceptions\DomainException;
use App\Models\Exam;
use App\Models\ExamInvigilator;
use App\Models\ExamSubject;
use App\Models\Teacher;
use App\Support\ActivityLogger;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Invigilation duties: which teacher watches which room on which day.
 */
class InvigilatorService
{
    private const WITH = ['classroom', 'teacher.user', 'examSubject.subject', 'examSubject.schoolClass'];

    public function __construct(
        private readonly ExamService $exams,
        private readonly ActivityLogger $logger,
    ) {}

    /**
     * @return Collection<int, ExamInvigilator>
     */
    public function list(Exam $exam): Collection
    {
        return ExamInvigilator::query()->with(self::WITH)->where('exam_id', $exam->id)
            ->orderBy('date')->orderBy('classroom_id')->orderBy('id')->get();
    }

    /**
     * @param  array<string, mixed>  $data  classroom_id, teacher_id, date, exam_subject_id?
     */
    public function create(Exam $exam, array $data): ExamInvigilator
    {
        $this->exams->assertNotPublished($exam);
        $date = (string) $data['date'];

        if ($date < $exam->start_date->format('Y-m-d') || $date > $exam->end_date->format('Y-m-d')) {
            throw ValidationException::withMessages(['date' => __('exams.date_outside_exam')]);
        }

        $paper = null;

        if (! empty($data['exam_subject_id'])) {
            $paper = ExamSubject::query()->where('exam_id', $exam->id)->find((int) $data['exam_subject_id'])
                ?? throw ValidationException::withMessages(['exam_subject_id' => __('exams.paper_not_in_exam')]);

            if ($paper->exam_date !== null && $paper->exam_date->format('Y-m-d') !== $date) {
                throw ValidationException::withMessages(['date' => __('exams.date_not_paper_date')]);
            }
        }

        $duty = DB::transaction(function () use ($exam, $data, $date, $paper): ExamInvigilator {
            Teacher::query()->whereKey($data['teacher_id'])->lockForUpdate()->first();
            $this->assertFree($exam, (int) $data['teacher_id'], (int) $data['classroom_id'], PaperSlot::of($date, $paper?->start_time, $paper?->duration_minutes) ?? new PaperSlot($date));

            return ExamInvigilator::query()->create([
                'exam_id' => $exam->id,
                'exam_subject_id' => $paper?->id,
                'classroom_id' => (int) $data['classroom_id'],
                'teacher_id' => (int) $data['teacher_id'],
                'date' => $date,
            ]);
        });

        $this->logger->log('exams', 'invigilator_added', $exam, "Assigned an invigilator to exam #{$exam->id}", ['teacher_id' => $duty->teacher_id]);

        return $duty->load(self::WITH);
    }

    public function delete(Exam $exam, int $id): void
    {
        $this->exams->assertNotPublished($exam);
        $duty = ExamInvigilator::query()->where('exam_id', $exam->id)->findOrFail($id);
        $duty->delete();

        $this->logger->log('exams', 'invigilator_removed', $exam, "Removed an invigilator from exam #{$exam->id}", ['teacher_id' => $duty->teacher_id]);
    }

    /**
     * One teacher cannot be in two rooms at once, nor be listed twice for the same room and day of an exam.
     */
    private function assertFree(Exam $exam, int $teacherId, int $classroomId, PaperSlot $slot): void
    {
        $duties = ExamInvigilator::query()->with('examSubject')
            ->where('teacher_id', $teacherId)->whereDate('date', $slot->date)
            ->whereHas('exam', fn (Builder $q) => $q->whereNull('deleted_at'))
            ->get();

        foreach ($duties as $duty) {
            if ($duty->classroom_id === $classroomId) {
                if ($duty->exam_id === $exam->id) {
                    throw $this->clash();
                }

                continue;
            }

            $other = PaperSlot::of($slot->date, $duty->examSubject?->start_time, $duty->examSubject?->duration_minutes) ?? new PaperSlot($slot->date);

            if ($slot->overlaps($other)) {
                throw $this->clash();
            }
        }
    }

    private function clash(): DomainException
    {
        return new DomainException(__('exams.invigilator_clash'), 'invigilator_clash', 422);
    }
}
