<?php

namespace App\Services\Exams;

use App\Exceptions\DomainException;
use App\Models\ClassSubject;
use App\Models\Exam;
use App\Models\ExamSubject;
use App\Support\ActivityLogger;
use App\Support\TimeValue;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * The papers of an exam, class by class: dates, rooms and mark distribution (spec §9).
 */
class ExamSubjectService
{
    /** Mark components, in the order they are shown. */
    public const COMPONENTS = ['written', 'mcq', 'practical', 'viva', 'assignment', 'attendance'];

    private const WITH = ['schoolClass', 'subject', 'classroom'];

    public function __construct(
        private readonly ExamService $exams,
        private readonly ActivityLogger $logger,
    ) {}

    /**
     * @return Collection<int, ExamSubject>
     */
    public function list(Exam $exam, ?int $classId = null): Collection
    {
        return ExamSubject::query()->with(self::WITH)->where('exam_id', $exam->id)
            ->when($classId !== null, fn (Builder $q) => $q->where('school_class_id', $classId))
            ->orderBy('school_class_id')->orderByRaw('exam_date is null')->orderBy('exam_date')->orderBy('start_time')->orderBy('id')
            ->get();
    }

    /**
     * Suggested rows built from the class-subjects (100 / 33 when the class has no marks of its own).
     *
     * @return list<array{subject: array{id: int, name: string, name_bn: string|null}, total_marks: string, pass_marks: string}>
     */
    public function defaults(Exam $exam, int $classId): array
    {
        $this->assertExamClass($exam, $classId);

        $rows = ClassSubject::query()->with('subject')->where('school_class_id', $classId)->where('is_active', true)
            ->orderBy('sort_order')->orderBy('id')->get()->unique('subject_id');

        return array_values($rows->map(function (ClassSubject $row): array {
            $total = (float) ($row->full_marks ?? 100);

            return [
                'subject' => ['id' => $row->subject->id, 'name' => $row->subject->name, 'name_bn' => $row->subject->name_bn],
                'total_marks' => number_format($total, 2, '.', ''),
                'pass_marks' => number_format((float) ($row->pass_marks ?? floor($total * 33 / 100)), 2, '.', ''),
            ];
        })->all());
    }

    /**
     * Replace the papers of one class.
     *
     * @param  list<array<string, mixed>>  $rows
     * @return Collection<int, ExamSubject>
     */
    public function replace(Exam $exam, int $classId, array $rows): Collection
    {
        $this->exams->assertNotPublished($exam);
        $this->assertExamClass($exam, $classId);

        DB::transaction(function () use ($exam, $classId, $rows): void {
            Exam::query()->whereKey($exam->id)->lockForUpdate()->first();

            $groups = $this->subjectGroups($classId);
            $rows = $this->normalize($exam, $rows, $groups);
            $this->assertNoTimeClash($rows, $groups);
            $this->assertNoRoomClash($exam, $classId, $rows);

            $existing = ExamSubject::query()->where('exam_id', $exam->id)->where('school_class_id', $classId)->get()->keyBy('subject_id');
            $keep = array_column($rows, 'subject_id');

            foreach ($existing->except($keep) as $removed) {
                if ($removed->marks()->exists()) {
                    throw new DomainException(__('exams.subject_has_marks'), 'exam_subject_has_marks');
                }

                $removed->delete();
            }

            foreach ($rows as $index => $row) {
                $current = $existing->get($row['subject_id']);

                if ($current === null) {
                    ExamSubject::query()->create(['exam_id' => $exam->id, 'school_class_id' => $classId] + $row);

                    continue;
                }

                $this->assertMarksFit($current, $row, $index);
                $current->fill($row)->save();
            }
        });

        $this->logger->log('exams', 'subjects_saved', $exam, "Saved the papers of exam #{$exam->id}", ['school_class_id' => $classId]);

        return $this->list($exam, $classId);
    }

    private function assertExamClass(Exam $exam, int $classId): void
    {
        if (! $exam->classes()->where('school_classes.id', $classId)->exists()) {
            throw new DomainException(__('exams.class_not_in_exam'), 'exam_class_invalid', 422);
        }
    }

    /**
     * subject_id => the groups it is offered to in the class; an empty list means every group.
     *
     * @return array<int, list<int>>
     */
    private function subjectGroups(int $classId): array
    {
        $groups = [];

        foreach (ClassSubject::query()->where('school_class_id', $classId)->where('is_active', true)->get() as $row) {
            $subjectId = $row->subject_id;

            if ($row->academic_group_id === null) {
                $groups[$subjectId] = [];
            } elseif (! array_key_exists($subjectId, $groups)) {
                $groups[$subjectId] = [(int) $row->academic_group_id];
            } elseif ($groups[$subjectId] !== []) {
                $groups[$subjectId][] = (int) $row->academic_group_id;
            }
        }

        return $groups;
    }

    /**
     * Validate the rules that need the whole row and turn it into model attributes.
     *
     * @param  list<array<string, mixed>>  $rows
     * @param  array<int, list<int>>  $groups
     * @return list<array<string, mixed>>
     */
    private function normalize(Exam $exam, array $rows, array $groups): array
    {
        $result = [];
        $errors = [];
        $start = $exam->start_date->format('Y-m-d');
        $end = $exam->end_date->format('Y-m-d');

        foreach ($rows as $i => $row) {
            $subjectId = (int) $row['subject_id'];
            $total = $this->cents($row['total_marks']);
            $pass = $this->cents($row['pass_marks']);
            $date = $row['exam_date'] ?? null;
            $time = $row['start_time'] ?? null;
            $maxima = [];

            foreach (self::COMPONENTS as $component) {
                $maxima[$component] = $this->cents($row[$component.'_max'] ?? 0);
            }

            $sum = array_sum($maxima);

            if ($sum === 0) {
                $maxima['written'] = $total;
            } elseif ($sum !== $total) {
                $errors["subjects.$i.total_marks"] = __('exams.components_mismatch');
            }

            if ($pass > $total) {
                $errors["subjects.$i.pass_marks"] = __('exams.pass_above_total');
            }

            if ($date !== null && ($date < $start || $date > $end)) {
                $errors["subjects.$i.exam_date"] = __('exams.date_outside_exam');
            }

            if (! array_key_exists($subjectId, $groups)) {
                $errors["subjects.$i.subject_id"] = __('exams.subject_not_offered');
            }

            $attributes = [
                'subject_id' => $subjectId,
                'exam_date' => $date,
                'start_time' => $time === null ? null : TimeValue::normalize((string) $time),
                'duration_minutes' => isset($row['duration_minutes']) ? (int) $row['duration_minutes'] : null,
                'classroom_id' => isset($row['classroom_id']) ? (int) $row['classroom_id'] : null,
                'total_marks' => $total / 100,
                'pass_marks' => $pass / 100,
            ];

            foreach ($maxima as $component => $cents) {
                $attributes[$component.'_max'] = $cents / 100;
            }

            $result[] = $attributes;
        }

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        return $result;
    }

    /**
     * Two papers of one class may not overlap, unless no student can sit both (different groups).
     *
     * @param  list<array<string, mixed>>  $rows
     * @param  array<int, list<int>>  $groups
     */
    private function assertNoTimeClash(array $rows, array $groups): void
    {
        foreach ($rows as $i => $row) {
            $slot = $this->slot($row);

            if ($slot === null || ! $slot->hasTime()) {
                continue;
            }

            foreach (array_slice($rows, $i + 1) as $other) {
                $otherSlot = $this->slot($other);

                if ($otherSlot === null || ! $otherSlot->hasTime() || ! $slot->overlaps($otherSlot)) {
                    continue;
                }

                $a = $groups[$row['subject_id']] ?? [];
                $b = $groups[$other['subject_id']] ?? [];

                if ($a === [] || $b === [] || array_intersect($a, $b) !== []) {
                    throw new DomainException(__('exams.time_clash'), 'exam_time_clash', 422);
                }
            }
        }
    }

    /**
     * A room is shared only by papers of the same exam that sit at exactly the same time.
     *
     * @param  list<array<string, mixed>>  $rows
     */
    private function assertNoRoomClash(Exam $exam, int $classId, array $rows): void
    {
        $others = ExamSubject::query()
            ->whereIn('classroom_id', array_filter(array_column($rows, 'classroom_id')))
            ->whereNotNull('exam_date')->whereNotNull('start_time')
            ->where(fn (Builder $q) => $q->where('exam_id', '!=', $exam->id)->orWhere('school_class_id', '!=', $classId))
            ->whereHas('exam')
            ->get();

        foreach ($rows as $i => $row) {
            $slot = $this->slot($row);

            if ($row['classroom_id'] === null || $slot === null || ! $slot->hasTime()) {
                continue;
            }

            $taken = [];

            foreach (array_slice($rows, $i + 1) as $other) {
                if ($other['classroom_id'] === $row['classroom_id']) {
                    $taken[] = [$this->slot($other), true];
                }
            }

            foreach ($others->where('classroom_id', $row['classroom_id']) as $paper) {
                $taken[] = [PaperSlot::of($paper->exam_date?->format('Y-m-d'), $paper->start_time, $paper->duration_minutes), $paper->exam_id === $exam->id];
            }

            foreach ($taken as [$otherSlot, $sameExam]) {
                if ($otherSlot !== null && $otherSlot->hasTime() && $slot->overlaps($otherSlot) && ! ($sameExam && $slot->sameAs($otherSlot))) {
                    throw new DomainException(__('exams.room_clash'), 'exam_room_clash', 422);
                }
            }
        }
    }

    /**
     * A component maximum cannot drop below a mark that was already entered.
     *
     * @param  array<string, mixed>  $row
     */
    private function assertMarksFit(ExamSubject $paper, array $row, int $index): void
    {
        foreach (self::COMPONENTS as $component) {
            $entered = $paper->marks()->max($component);

            if ($entered !== null && $this->cents($entered) > $this->cents($row[$component.'_max'])) {
                throw ValidationException::withMessages(["subjects.$index.{$component}_max" => __('exams.max_below_marks')]);
            }
        }
    }

    /**
     * @param  array<string, mixed>  $row
     */
    private function slot(array $row): ?PaperSlot
    {
        return PaperSlot::of($row['exam_date'], $row['start_time'], $row['duration_minutes']);
    }

    private function cents(mixed $value): int
    {
        return (int) round(((float) $value) * 100);
    }
}
