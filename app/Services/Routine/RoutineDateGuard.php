<?php

namespace App\Services\Routine;

use App\Enums\Weekday;
use App\Exceptions\DomainException;
use App\Models\ClassRoutine;
use App\Models\Holiday;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;

/**
 * Shared checks for one-day changes to the routine (substitutions and cancellations).
 */
class RoutineDateGuard
{
    public function assertDateAllowed(ClassRoutine $routine, CarbonInterface $date): void
    {
        if (Weekday::fromDate($date)->value !== $routine->day_of_week) {
            throw new DomainException(__('messages.date_weekday_mismatch'), 'date_weekday_mismatch', 422);
        }

        $session = DB::table('academic_sessions')->where('id', $routine->academic_session_id)->first();

        if ($session === null || $date->toDateString() < substr((string) $session->start_date, 0, 10) || $date->toDateString() > substr((string) $session->end_date, 0, 10)) {
            throw new DomainException(__('messages.date_outside_session'), 'date_outside_session', 422);
        }

        $holiday = Holiday::query()
            ->where(fn ($q) => $q->whereNull('academic_session_id')->orWhere('academic_session_id', $routine->academic_session_id))
            ->whereDate('start_date', '<=', $date)
            ->whereDate('end_date', '>=', $date)
            ->exists();

        if ($holiday) {
            throw new DomainException(__('messages.date_on_holiday'), 'date_on_holiday', 422);
        }
    }

    /**
     * A class can be cancelled or substituted once per date, never both.
     */
    public function assertNotChanged(ClassRoutine $routine, CarbonInterface $date, ?int $ignoreSubstitutionId = null, ?int $ignoreCancellationId = null): void
    {
        $substituted = DB::table('routine_substitutions')
            ->where('class_routine_id', $routine->id)->whereDate('date', $date)
            ->when($ignoreSubstitutionId, fn ($q, int $id) => $q->where('id', '!=', $id))
            ->exists();

        $cancelled = DB::table('routine_cancellations')
            ->where('class_routine_id', $routine->id)->whereDate('date', $date)
            ->when($ignoreCancellationId, fn ($q, int $id) => $q->where('id', '!=', $id))
            ->exists();

        if ($substituted || $cancelled) {
            throw new DomainException(__('messages.routine_changed_already'), 'routine_changed_already');
        }
    }
}
