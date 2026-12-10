<?php

namespace App\Services\StudentPanel;

use App\Enums\Weekday;
use App\Models\AcademicSession;
use App\Models\ClassRoutine;
use App\Models\Holiday;
use App\Models\RoutineCancellation;
use App\Models\RoutineSubstitution;
use App\Services\Routine\RoutineService;
use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;

/**
 * A section's concrete week (Saturday–Friday), in the same shape as the teacher's week.
 */
class SectionRoutineService
{
    /**
     * @return array{session: array{id: int, name: string}|null, week_start: string, week_end: string, days: array<array-key, mixed>, items: list<array<string, mixed>>}
     */
    public function week(?int $sectionId, CarbonInterface $anyDate): array
    {
        $start = $anyDate->copy()->startOfWeek(Carbon::SATURDAY)->startOfDay();
        $end = $start->copy()->addDays(6);
        $session = AcademicSession::current();
        $items = [];

        if ($session !== null && $sectionId !== null) {
            $routines = ClassRoutine::query()
                ->with(['section.schoolClass', 'section.shift', 'period', 'subject', 'classroom', 'teacher.user'])
                ->where('academic_session_id', $session->id)->where('section_id', $sectionId)->where('is_active', true)
                ->get();

            $ids = $routines->pluck('id');
            $range = [$start->toDateString(), $end->toDateString().' 23:59:59'];
            $cancelled = RoutineCancellation::query()->whereIn('class_routine_id', $ids)->whereBetween('date', $range)->get();
            $substituted = RoutineSubstitution::query()->with('substitute.user')->whereIn('class_routine_id', $ids)->whereBetween('date', $range)->get();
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
                $section = $routine->section;

                $items[] = [
                    'routine_id' => $routine->id,
                    'date' => $iso,
                    'day_of_week' => $routine->day_of_week,
                    'weekday' => Weekday::from($routine->day_of_week)->key(),
                    'status' => $cancel ? 'cancelled' : ($onHoliday ? 'holiday' : ($sub ? 'substituted_out' : 'regular')),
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
                    'regular_teacher' => ['id' => $routine->teacher->id, 'name' => $routine->teacher->user->name],
                    'note' => $cancel->reason ?? $sub->reason ?? null,
                    'substitute' => $sub ? ['id' => $sub->substitute->id, 'name' => $sub->substitute->user->name] : null,
                ];
            }
        }

        usort($items, fn (array $a, array $b): int => [$a['date'], $a['period']['start_time']] <=> [$b['date'], $b['period']['start_time']]);

        return [
            'session' => $session ? ['id' => $session->id, 'name' => $session->name] : null,
            'week_start' => $start->toDateString(),
            'week_end' => $end->toDateString(),
            'days' => RoutineService::days(array_column($items, 'day_of_week')),
            'items' => $items,
        ];
    }
}
