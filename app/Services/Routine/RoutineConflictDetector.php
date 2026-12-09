<?php

namespace App\Services\Routine;

use App\Models\ClassRoutine;
use App\Models\Period;
use App\Models\Section;
use App\Models\Teacher;
use Illuminate\Support\Facades\DB;

/**
 * Finds everything that stops a routine entry from being saved (spec §4 "Routine conflict detection").
 * The database unique indexes are the last line of defence; this reports *why* in a friendly way and also
 * catches clashes between periods of different shifts whose clock times overlap.
 */
class RoutineConflictDetector
{
    /**
     * @param  array{academic_session_id: int, section_id: int, period_id: int, day_of_week: int, subject_id: int, teacher_id: int, classroom_id?: int|null}  $entry
     * @return list<array{code: string, message: string, routine_id: int|null}>
     */
    public function detect(array $entry, ?int $ignoreId = null): array
    {
        $conflicts = [];
        $add = function (string $code, ?int $routineId = null) use (&$conflicts): void {
            $conflicts[] = ['code' => $code, 'message' => __("messages.$code"), 'routine_id' => $routineId];
        };

        $section = Section::query()->find($entry['section_id']);
        $period = Period::query()->find($entry['period_id']);

        if ($section === null || $period === null) {
            return $conflicts;
        }

        if ($period->is_break) {
            $add('period_is_break');
        }

        if ($section->shift_id !== null && $period->shift_id !== $section->shift_id) {
            $add('period_shift_mismatch');
        }

        $subjectInClass = DB::table('class_subjects')
            ->where('school_class_id', $section->school_class_id)
            ->where('subject_id', $entry['subject_id'])
            ->exists();

        if (! $subjectInClass) {
            $add('subject_not_in_class');
        }

        $teacher = Teacher::query()->find($entry['teacher_id']);

        if ($teacher === null || $teacher->employment_status->value !== 'active') {
            $add('teacher_not_active');
        }

        $sameSlot = fn () => ClassRoutine::query()
            ->where('academic_session_id', $entry['academic_session_id'])
            ->where('day_of_week', $entry['day_of_week'])
            ->when($ignoreId, fn ($query, int $id) => $query->where('id', '!=', $id));

        $sectionClash = $sameSlot()->where('section_id', $section->id)->where('period_id', $period->id)->first();

        if ($sectionClash !== null) {
            $add('section_busy', $sectionClash->id);
        }

        $teacherClash = $sameSlot()->where('teacher_id', $entry['teacher_id'])->whereIn('period_id', $this->overlappingPeriodIds($period))->first();

        if ($teacherClash !== null) {
            $add('teacher_busy', $teacherClash->id);
        }

        if (! empty($entry['classroom_id'])) {
            $roomClash = $sameSlot()->where('classroom_id', $entry['classroom_id'])->whereIn('period_id', $this->overlappingPeriodIds($period))->first();

            if ($roomClash !== null) {
                $add('classroom_busy', $roomClash->id);
            }
        }

        return $conflicts;
    }

    /**
     * IDs of every period (this one included) whose clock time overlaps $period.
     *
     * @return list<int>
     */
    public function overlappingPeriodIds(Period $period): array
    {
        $ids = Period::query()
            ->where('start_time', '<', $period->end_time)
            ->where('end_time', '>', $period->start_time)
            ->pluck('id')
            ->map(fn ($id): int => (int) $id)
            ->all();

        return array_values($ids);
    }
}
