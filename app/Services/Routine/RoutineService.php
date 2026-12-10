<?php

namespace App\Services\Routine;

use App\Enums\Weekday;
use App\Exceptions\DomainException;
use App\Exceptions\RoutineConflictException;
use App\Models\AcademicSession;
use App\Models\ClassRoutine;
use App\Models\Period;
use App\Models\Section;
use App\Support\ActivityLogger;
use App\Support\SchoolPreferences;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Weekly class routine (spec §4): a grid per section, per teacher or per classroom.
 */
class RoutineService
{
    private const WITH = ['section.schoolClass', 'section.shift', 'period', 'subject', 'teacher.user', 'classroom'];

    public function __construct(
        private readonly ActivityLogger $logger,
        private readonly RoutineConflictDetector $detector,
    ) {}

    /**
     * The routine grid for one view. At least one of section/teacher/classroom narrows it; without any, the
     * whole session is returned.
     *
     * @param  array{academic_session_id?: int|null, section_id?: int|null, teacher_id?: int|null, classroom_id?: int|null}  $filters
     * @return array{session: AcademicSession, periods: Collection<int, Period>, entries: Collection<int, ClassRoutine>}
     */
    public function grid(array $filters): array
    {
        $session = $this->resolveSession($filters['academic_session_id'] ?? null);

        $entries = ClassRoutine::query()->with(self::WITH)
            ->where('academic_session_id', $session->id)
            ->when($filters['section_id'] ?? null, fn ($q, $id) => $q->where('section_id', $id))
            ->when($filters['teacher_id'] ?? null, fn ($q, $id) => $q->where('teacher_id', $id))
            ->when($filters['classroom_id'] ?? null, fn ($q, $id) => $q->where('classroom_id', $id))
            ->orderBy('day_of_week')
            ->get();

        $periods = Period::query()->with('shift')
            ->when($this->shiftOf($filters['section_id'] ?? null), fn ($q, int $shiftId) => $q->where('shift_id', $shiftId))
            ->orderBy('shift_id')->orderBy('start_time')
            ->get();

        return ['session' => $session, 'periods' => $periods, 'entries' => $entries];
    }

    /**
     * @param  array<string, mixed>  $data
     * @return list<array{code: string, message: string, routine_id: int|null}>
     */
    public function check(array $data, ?ClassRoutine $existing = null): array
    {
        return $this->detector->detect($this->complete($data), $existing?->id);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function create(array $data): ClassRoutine
    {
        $entry = $this->complete($data);

        $routine = DB::transaction(function () use ($entry): ClassRoutine {
            $this->assertNoConflicts($entry, null);

            return ClassRoutine::query()->create($entry);
        });

        $this->logger->log('routines', 'created', $routine, "Routine entry #{$routine->id}");

        return $this->find($routine->id);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(ClassRoutine $routine, array $data): ClassRoutine
    {
        $entry = $this->complete($data);

        DB::transaction(function () use ($routine, $entry): void {
            $this->assertNoConflicts($entry, $routine->id);
            $routine->fill($entry)->save();
        });

        $this->logger->log('routines', 'updated', $routine, "Routine entry #{$routine->id}");

        return $this->find($routine->id);
    }

    public function delete(ClassRoutine $routine): void
    {
        $id = $routine->id;
        $routine->delete();

        $this->logger->log('routines', 'deleted', $routine, "Deleted routine entry #$id");
    }

    public function find(int $id): ClassRoutine
    {
        return ClassRoutine::query()->with(self::WITH)->findOrFail($id);
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array{academic_session_id: int, section_id: int, period_id: int, day_of_week: int, subject_id: int, teacher_id: int, classroom_id: int|null, is_active: bool}
     */
    private function complete(array $data): array
    {
        $sessionId = $data['academic_session_id'] ?? $this->resolveSession(null)->id;

        return [
            'academic_session_id' => (int) $sessionId,
            'section_id' => (int) $data['section_id'],
            'period_id' => (int) $data['period_id'],
            'day_of_week' => (int) $data['day_of_week'],
            'subject_id' => (int) $data['subject_id'],
            'teacher_id' => (int) $data['teacher_id'],
            'classroom_id' => isset($data['classroom_id']) ? (int) $data['classroom_id'] : null,
            'is_active' => (bool) ($data['is_active'] ?? true),
        ];
    }

    /**
     * @param  array{academic_session_id: int, section_id: int, period_id: int, day_of_week: int, subject_id: int, teacher_id: int, classroom_id: int|null, is_active: bool}  $entry
     */
    private function assertNoConflicts(array $entry, ?int $ignoreId): void
    {
        $conflicts = $this->detector->detect($entry, $ignoreId);

        if ($conflicts !== []) {
            throw new RoutineConflictException($conflicts);
        }
    }

    private function resolveSession(mixed $id): AcademicSession
    {
        $session = $id !== null && $id !== ''
            ? AcademicSession::query()->findOrFail((int) $id)
            : AcademicSession::current();

        return $session ?? throw new DomainException(__('messages.no_current_session'), 'no_current_session', 409);
    }

    private function shiftOf(mixed $sectionId): ?int
    {
        return $sectionId ? Section::query()->whereKey($sectionId)->value('shift_id') : null;
    }

    /**
     * The columns of a routine grid: the school's working days, plus any off day that already holds a class.
     *
     * @param  iterable<array-key, int>  $used  Weekday values of the entries shown
     * @return list<array{key: string, value: int}>
     */
    public static function days(iterable $used = []): array
    {
        $values = array_unique([...app(SchoolPreferences::class)->workingDays(), ...collect($used)->all()]);
        sort($values);

        return array_map(fn (int $value): array => ['key' => Weekday::from($value)->key(), 'value' => $value], $values);
    }
}
