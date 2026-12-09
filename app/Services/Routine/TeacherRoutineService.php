<?php

namespace App\Services\Routine;

use App\Enums\Weekday;
use App\Models\AcademicSession;
use App\Models\ClassRoutine;
use App\Models\Holiday;
use App\Models\RoutineCancellation;
use App\Models\RoutineSubstitution;
use App\Models\Teacher;
use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * A teacher's concrete week (Saturday–Friday): regular classes, classes cancelled or handed to a substitute
 * on a given date, and classes the teacher covers as a substitute.
 */
class TeacherRoutineService
{
    /**
     * @return array{session: AcademicSession|null, week_start: string, week_end: string, items: list<array<string, mixed>>}
     */
    public function week(Teacher $teacher, CarbonInterface $anyDate): array
    {
        $start = $anyDate->copy()->startOfWeek(Carbon::SATURDAY)->startOfDay();
        $end = $start->copy()->addDays(6);
        $session = AcademicSession::current();

        $with = ['section.schoolClass', 'section.shift', 'period', 'subject', 'classroom', 'teacher.user'];
        $items = [];

        if ($session !== null) {
            $routines = ClassRoutine::query()->with($with)
                ->where('academic_session_id', $session->id)->where('teacher_id', $teacher->id)->where('is_active', true)
                ->get();

            $ids = $routines->pluck('id');
            $cancelled = RoutineCancellation::query()->whereIn('class_routine_id', $ids)->whereBetween('date', [$start->toDateString(), $end->toDateString()])->get();
            $substituted = RoutineSubstitution::query()->with('substitute.user')->whereIn('class_routine_id', $ids)->whereBetween('date', [$start->toDateString(), $end->toDateString()])->get();

            $holidays = Holiday::query()
                ->where(fn ($q) => $q->whereNull('academic_session_id')->orWhere('academic_session_id', $session->id))
                ->whereDate('start_date', '<=', $end)->whereDate('end_date', '>=', $start)
                ->get();

            foreach ($routines as $routine) {
                $date = $start->copy()->addDays($routine->day_of_week);
                $iso = $date->toDateString();

                if ($iso < $session->start_date->toDateString() || $iso > $session->end_date->toDateString()) {
                    continue;
                }

                $onHoliday = $holidays->contains(fn (Holiday $h) => $h->start_date->toDateString() <= $iso && $h->end_date->toDateString() >= $iso);
                $cancel = $cancelled->first(fn (RoutineCancellation $c) => $c->class_routine_id === $routine->id && $c->date->toDateString() === $iso);
                $sub = $substituted->first(fn (RoutineSubstitution $s) => $s->class_routine_id === $routine->id && $s->date->toDateString() === $iso);

                $items[] = $this->item($routine, $date, $cancel ? 'cancelled' : ($onHoliday ? 'holiday' : ($sub ? 'substituted_out' : 'regular')), [
                    'note' => $cancel->reason ?? $sub->reason ?? null,
                    'substitute' => $sub ? ['id' => $sub->substitute->id, 'name' => $sub->substitute->user->name] : null,
                ]);
            }

            $covering = RoutineSubstitution::query()
                ->with(['routine.section.schoolClass', 'routine.section.shift', 'routine.period', 'routine.subject', 'routine.classroom', 'routine.teacher.user'])
                ->where('substitute_teacher_id', $teacher->id)
                ->whereBetween('date', [$start->toDateString(), $end->toDateString()])
                ->get();

            foreach ($covering as $substitution) {
                $items[] = $this->item($substitution->routine, Carbon::parse($substitution->date), 'substituting', [
                    'note' => $substitution->reason,
                    'substitute' => null,
                ]);
            }
        }

        usort($items, fn (array $a, array $b): int => [$a['date'], $a['period']['start_time']] <=> [$b['date'], $b['period']['start_time']]);

        return ['session' => $session, 'week_start' => $start->toDateString(), 'week_end' => $end->toDateString(), 'items' => $items];
    }

    /**
     * Today's classes for the teacher dashboard.
     *
     * @return Collection<int, array<string, mixed>>
     */
    public function today(Teacher $teacher): Collection
    {
        $today = now()->toDateString();

        return collect($this->week($teacher, now())['items'])->where('date', $today)->values();
    }

    /**
     * @param  array<string, mixed>  $extra
     * @return array<string, mixed>
     */
    private function item(ClassRoutine $routine, CarbonInterface $date, string $status, array $extra): array
    {
        $section = $routine->section;

        return [
            'routine_id' => $routine->id,
            'date' => $date->toDateString(),
            'day_of_week' => $routine->day_of_week,
            'weekday' => Weekday::from($routine->day_of_week)->key(),
            'status' => $status,
            'period' => [
                'id' => $routine->period->id,
                'name' => $routine->period->name,
                'start_time' => substr($routine->period->start_time, 0, 5),
                'end_time' => substr($routine->period->end_time, 0, 5),
            ],
            'section' => [
                'id' => $section->id,
                'name' => $section->name,
                'label' => $section->schoolClass->name.' – '.$section->name,
                'label_bn' => ($section->schoolClass->name_bn ?? $section->schoolClass->name).' – '.$section->name,
            ],
            'subject' => ['id' => $routine->subject->id, 'name' => $routine->subject->name, 'name_bn' => $routine->subject->name_bn],
            'classroom' => $routine->classroom ? ['id' => $routine->classroom->id, 'name' => $routine->classroom->name] : null,
            'regular_teacher' => $routine->teacher->relationLoaded('user') ? ['id' => $routine->teacher->id, 'name' => $routine->teacher->user->name] : null,
        ] + $extra;
    }
}
