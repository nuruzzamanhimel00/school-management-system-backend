<?php

namespace App\Services\OnlineExams;

use App\Enums\LiveClassStatus;
use App\Models\LiveClass;
use App\Models\Section;
use App\Models\StudentEnrollment;
use App\Models\Teacher;
use App\Models\User;
use App\Services\Learning\TeachingScope;
use App\Support\ActivityLogger;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;

/**
 * URL-based live classes (spec §16). A `$teacher` argument limits everything to the teacher's own classes.
 */
class LiveClassService
{
    private const RELATIONS = ['schoolClass', 'section', 'subject', 'teacher.user'];

    /** A class stays "upcoming" for this long after its start time. */
    private const UPCOMING_HOURS = 3;

    public function __construct(
        private readonly TeachingScope $teaching,
        private readonly StaffScope $scope,
        private readonly ActivityLogger $logger,
    ) {}

    /**
     * @param  array<string, mixed>  $filters
     * @return LengthAwarePaginator<int, LiveClass>
     */
    public function paginate(array $filters, int $perPage, ?Teacher $teacher): LengthAwarePaginator
    {
        $query = $this->query($teacher);

        foreach (['status', 'school_class_id'] as $column) {
            if (! empty($filters[$column])) {
                $query->where($column, $filters[$column]);
            }
        }

        return $this->when($query, (string) ($filters['when'] ?? ''))->paginate($perPage);
    }

    /**
     * The student's own class: the whole class or their section.
     *
     * @return LengthAwarePaginator<int, LiveClass>
     */
    public function paginateFor(?StudentEnrollment $enrollment, string $when, int $perPage): LengthAwarePaginator
    {
        $query = LiveClass::query()->with(self::RELATIONS);

        if ($enrollment === null) {
            $query->whereRaw('1 = 0');
        } else {
            $query->where('academic_session_id', $enrollment->academic_session_id)->where('school_class_id', $enrollment->school_class_id)
                ->where(fn (Builder $q) => $q->whereNull('section_id')->orWhere('section_id', $enrollment->section_id));
        }

        return $this->when($query, $when === 'past' ? 'past' : 'upcoming')->paginate($perPage);
    }

    public function find(int $id, ?Teacher $teacher): LiveClass
    {
        return $this->query($teacher)->findOrFail($id);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function create(array $data, ?Teacher $teacher, User $actor): LiveClass
    {
        $session = $this->teaching->currentSession();
        $live = LiveClass::query()->create($this->fields($data, $teacher) + [
            'academic_session_id' => $session->id,
            'status' => $data['status'] ?? LiveClassStatus::Scheduled->value,
            'created_by' => $actor->id,
        ]);

        $this->logger->log('online_exams', 'live_class_created', $live, "Created live class #{$live->id}");

        return $this->find($live->id, $teacher);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(LiveClass $live, array $data, ?Teacher $teacher): LiveClass
    {
        $fields = $this->fields($data, $teacher);

        if (! empty($data['status'])) {
            $fields['status'] = $data['status'];
        }

        $live->fill($fields)->save();

        $this->logger->log('online_exams', 'live_class_updated', $live, "Updated live class #{$live->id}");

        return $this->find($live->id, $teacher);
    }

    public function delete(LiveClass $live): void
    {
        $live->delete();

        $this->logger->log('online_exams', 'live_class_deleted', $live, "Deleted live class #{$live->id}");
    }

    /**
     * @return Builder<LiveClass>
     */
    private function query(?Teacher $teacher): Builder
    {
        $query = LiveClass::query()->with(self::RELATIONS);

        if ($teacher !== null) {
            $query->where('teacher_id', $teacher->id);
        }

        return $query;
    }

    /**
     * Upcoming = not finished or cancelled and not long past (soonest first); past = everything else (latest first).
     *
     * @param  Builder<LiveClass>  $query
     * @return Builder<LiveClass>
     */
    private function when(Builder $query, string $when): Builder
    {
        $upcoming = fn (Builder $q) => $q->whereNotIn('status', [LiveClassStatus::Completed->value, LiveClassStatus::Cancelled->value])
            ->where(fn (Builder $t) => $t->where('status', LiveClassStatus::Live->value)->orWhere('scheduled_at', '>=', now()->subHours(self::UPCOMING_HOURS)));

        return match ($when) {
            'upcoming' => $query->where($upcoming)->orderBy('scheduled_at')->orderBy('id'),
            'past' => $query->whereNot($upcoming)->orderByDesc('scheduled_at')->orderByDesc('id'),
            default => $query->orderByDesc('scheduled_at')->orderByDesc('id'),
        };
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function fields(array $data, ?Teacher $teacher): array
    {
        $classId = (int) $data['school_class_id'];
        $subjectId = (int) $data['subject_id'];
        $sectionId = empty($data['section_id']) ? null : (int) $data['section_id'];

        if ($sectionId !== null && ! Section::query()->whereKey($sectionId)->where('school_class_id', $classId)->exists()) {
            throw ValidationException::withMessages(['section_id' => __('online_exams.section_class_mismatch')]);
        }

        $own = $this->scope->assertPair($teacher, $classId, $subjectId);

        if ($teacher !== null) {
            if ($sectionId !== null && ! in_array($sectionId, $own, true)) {
                throw $this->teaching->notYours();
            }

            if ($sectionId === null && ! $this->scope->coversClass($own, $classId)) {
                throw ValidationException::withMessages(['section_id' => __('online_exams.section_required')]);
            }
        }

        return [
            'school_class_id' => $classId,
            'section_id' => $sectionId,
            'subject_id' => $subjectId,
            'teacher_id' => $teacher !== null ? $teacher->id : (int) $data['teacher_id'],
            'title' => $data['title'],
            'description' => $data['description'] ?? null,
            'scheduled_at' => Carbon::parse((string) $data['scheduled_at'])->setTimezone((string) config('app.timezone')),
            'duration_minutes' => empty($data['duration_minutes']) ? null : (int) $data['duration_minutes'],
            'platform' => $data['platform'],
            'meeting_url' => $data['meeting_url'],
            'meeting_password' => empty($data['meeting_password']) ? null : (string) $data['meeting_password'],
        ];
    }
}
