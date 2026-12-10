<?php

namespace App\Services\Attendance;

use App\Exceptions\DomainException;
use App\Models\AcademicSession;
use App\Models\Holiday;
use App\Support\SettingsRepository;
use Carbon\CarbonInterface;

/**
 * Which dates may carry attendance: not in the future, inside the current session, not a weekly off day
 * (settings `academic.weekend_days`) and not a holiday.
 */
class AttendanceCalendar
{
    private const DAYS = ['sun' => 0, 'mon' => 1, 'tue' => 2, 'wed' => 3, 'thu' => 4, 'fri' => 5, 'sat' => 6];

    public function __construct(private readonly SettingsRepository $settings) {}

    /**
     * @throws DomainException
     */
    public function assertMarkable(CarbonInterface $date): AcademicSession
    {
        if ($date->isFuture() && ! $date->isToday()) {
            throw new DomainException(__('messages.attendance_future_date'), 'attendance_future_date', 422);
        }

        $session = AcademicSession::current() ?? throw new DomainException(__('messages.no_current_session'), 'no_current_session', 422);

        if ($date->lt($session->start_date->startOfDay()) || $date->gt($session->end_date->endOfDay())) {
            throw new DomainException(__('messages.attendance_outside_session'), 'attendance_outside_session', 422);
        }

        if ($this->isOffDay($date)) {
            throw new DomainException(__('messages.attendance_holiday'), 'attendance_holiday', 422);
        }

        return $session;
    }

    public function isOffDay(CarbonInterface $date): bool
    {
        return $this->isWeekend($date) || $this->isHoliday($date);
    }

    public function isWeekend(CarbonInterface $date): bool
    {
        $off = array_filter(array_map(
            fn (string $day): ?int => self::DAYS[strtolower(trim($day))] ?? null,
            explode(',', (string) $this->settings->get('academic', 'weekend_days')),
        ), fn (?int $day): bool => $day !== null);

        return in_array($date->dayOfWeek, $off, true);
    }

    public function isHoliday(CarbonInterface $date): bool
    {
        return Holiday::query()->whereDate('start_date', '<=', $date->toDateString())->whereDate('end_date', '>=', $date->toDateString())->exists();
    }
}
