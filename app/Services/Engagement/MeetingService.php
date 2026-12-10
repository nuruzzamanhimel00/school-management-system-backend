<?php

namespace App\Services\Engagement;

use App\Enums\MeetingStatus;
use App\Exceptions\DomainException;
use App\Models\AcademicSession;
use App\Models\ParentTeacherMeeting;
use App\Models\Teacher;
use App\Models\User;
use App\Support\ActivityLogger;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;

/**
 * Parent–teacher meeting schedule (spec §11): arranged by the office, read by parents and teachers.
 */
class MeetingService
{
    private const WITH = ['teacher.user', 'student'];

    private const FIELDS = ['title', 'scheduled_at', 'ends_at', 'location', 'mode', 'meeting_url', 'description', 'teacher_id', 'student_id', 'status'];

    public function __construct(private readonly ActivityLogger $logger) {}

    /**
     * @param  array<string, mixed>  $filters
     * @return LengthAwarePaginator<int, ParentTeacherMeeting>
     */
    public function paginate(array $filters, int $perPage): LengthAwarePaginator
    {
        $query = ParentTeacherMeeting::query()->with(self::WITH);

        foreach (['status', 'teacher_id', 'student_id'] as $column) {
            if (! empty($filters[$column])) {
                $query->where($column, $filters[$column]);
            }
        }

        if (! empty($filters['search'])) {
            $query->where('title', 'like', '%'.$filters['search'].'%');
        }

        return $query->orderByDesc('scheduled_at')->orderByDesc('id')->paginate($perPage);
    }

    /**
     * General meetings plus those about one of the parent's children.
     *
     * @param  list<int>  $studentIds
     * @return LengthAwarePaginator<int, ParentTeacherMeeting>
     */
    public function forGuardian(array $studentIds, int $perPage): LengthAwarePaginator
    {
        return $this->concerning('student_id', $studentIds, $perPage);
    }

    /**
     * @return LengthAwarePaginator<int, ParentTeacherMeeting>
     */
    public function forTeacher(Teacher $teacher, int $perPage): LengthAwarePaginator
    {
        return $this->concerning('teacher_id', [$teacher->id], $perPage);
    }

    public function find(int $id): ParentTeacherMeeting
    {
        return ParentTeacherMeeting::query()->with(self::WITH)->findOrFail($id);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function create(array $data, User $actor): ParentTeacherMeeting
    {
        $session = AcademicSession::current() ?? throw new DomainException(__('messages.no_current_session'), 'no_current_session', 422);
        $fields = array_intersect_key($data, array_flip(self::FIELDS));
        $fields['status'] ??= MeetingStatus::Scheduled->value;

        $meeting = ParentTeacherMeeting::query()->create($fields + ['academic_session_id' => $session->id, 'created_by' => $actor->id]);

        $this->logger->log('communication', 'meeting_created', $meeting, "Scheduled meeting #{$meeting->id}");

        return $this->find($meeting->id);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(ParentTeacherMeeting $meeting, array $data): ParentTeacherMeeting
    {
        $fields = array_intersect_key($data, array_flip(self::FIELDS));

        if (($fields['status'] ?? null) === null) {
            unset($fields['status']);
        }

        $meeting->fill($fields)->save();

        $this->logger->log('communication', 'meeting_updated', $meeting, "Updated meeting #{$meeting->id}");

        return $this->find($meeting->id);
    }

    public function delete(ParentTeacherMeeting $meeting): void
    {
        $meeting->delete();

        $this->logger->log('communication', 'meeting_deleted', $meeting, "Deleted meeting #{$meeting->id}");
    }

    /**
     * @param  list<int>  $ids
     * @return LengthAwarePaginator<int, ParentTeacherMeeting>
     */
    private function concerning(string $column, array $ids, int $perPage): LengthAwarePaginator
    {
        return ParentTeacherMeeting::query()->with(self::WITH)
            ->where(fn (Builder $q) => $q->whereNull($column)->orWhereIn($column, $ids))
            ->orderByDesc('scheduled_at')->orderByDesc('id')
            ->paginate($perPage);
    }
}
