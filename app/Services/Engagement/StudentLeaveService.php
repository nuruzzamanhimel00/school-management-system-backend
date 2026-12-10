<?php

namespace App\Services\Engagement;

use App\Enums\EnrollmentStatus;
use App\Enums\LeaveStatus;
use App\Exceptions\DomainException;
use App\Models\AcademicSession;
use App\Models\LeaveApplication;
use App\Models\Student;
use App\Models\Teacher;
use App\Models\User;
use App\Support\ActivityLogger;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Student leave (spec §6, §11): applied by the student or a guardian, reviewed by the class teacher or the office.
 */
class StudentLeaveService
{
    private const ROLES = ['student', 'guardian'];

    private const WITH = ['applicant', 'reviewer', 'student.enrollments.section.schoolClass', 'student.enrollments.section.shift'];

    public function __construct(
        private readonly ActivityLogger $logger,
        private readonly TeacherStudentLinks $links,
    ) {}

    /**
     * @return Builder<LeaveApplication>
     */
    public function query(): Builder
    {
        return LeaveApplication::query()->with(self::WITH)->whereIn('applicant_role', self::ROLES)->whereNotNull('student_id');
    }

    /**
     * What the user filed themselves, limited to the students they may still act for.
     *
     * @param  list<int>  $studentIds
     * @return Builder<LeaveApplication>
     */
    public function own(User $user, array $studentIds): Builder
    {
        return $this->query()->where('applicant_user_id', $user->id)->whereIn('student_id', $studentIds);
    }

    /**
     * Leave of students in the sections where the teacher is class teacher.
     *
     * @return Builder<LeaveApplication>
     */
    public function forClassTeacher(Teacher $teacher): Builder
    {
        $sectionIds = $this->links->classTeacherSectionIds($teacher);
        $sessionId = AcademicSession::current()?->id;

        return $this->query()->whereHas('student.enrollments', fn (Builder $q) => $q
            ->where('academic_session_id', $sessionId)
            ->where('status', EnrollmentStatus::Active->value)
            ->whereIn('section_id', $sectionIds));
    }

    /**
     * @param  Builder<LeaveApplication>  $query
     * @param  array<string, mixed>  $filters
     * @return LengthAwarePaginator<int, LeaveApplication>
     */
    public function paginate(Builder $query, array $filters, int $perPage): LengthAwarePaginator
    {
        foreach (['status', 'leave_type', 'student_id'] as $column) {
            if (! empty($filters[$column])) {
                $query->where($column, $filters[$column]);
            }
        }

        if (! empty($filters['search'])) {
            $term = $filters['search'];
            $query->where(fn (Builder $q) => $q
                ->whereHas('student', fn (Builder $s) => $s->where('name', 'like', "%$term%"))
                ->orWhereHas('applicant', fn (Builder $a) => $a->where('name', 'like', "%$term%")));
        }

        return $query->latest('id')->paginate($perPage);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function apply(Student $student, User $applicant, string $role, array $data): LeaveApplication
    {
        $from = Carbon::parse((string) $data['from_date']);
        $to = Carbon::parse((string) $data['to_date']);

        $leave = DB::transaction(function () use ($student, $applicant, $role, $data, $from, $to): LeaveApplication {
            // Two guardians (or the student and a guardian) must not file the same days twice.
            Student::query()->whereKey($student->id)->lockForUpdate()->first();

            $overlap = LeaveApplication::query()
                ->where('student_id', $student->id)
                ->whereIn('status', [LeaveStatus::Pending->value, LeaveStatus::Approved->value])
                ->whereDate('from_date', '<=', $to)
                ->whereDate('to_date', '>=', $from)
                ->exists();

            if ($overlap) {
                throw new DomainException(__('messages.leave_overlap'), 'leave_overlap');
            }

            return LeaveApplication::query()->create([
                'applicant_user_id' => $applicant->id,
                'applicant_role' => $role,
                'student_id' => $student->id,
                'leave_type' => $data['leave_type'],
                'from_date' => $from,
                'to_date' => $to,
                'days' => (int) $from->diffInDays($to) + 1,
                'reason' => $data['reason'],
                'status' => LeaveStatus::Pending,
            ]);
        });

        $this->logger->log('leave', 'applied', $leave, "Student leave application #{$leave->id}", ['days' => $leave->days]);

        return $this->query()->findOrFail($leave->id);
    }

    public function cancel(LeaveApplication $leave): LeaveApplication
    {
        $this->guardPending($leave);

        $leave->forceFill(['status' => LeaveStatus::Cancelled])->save();
        $this->logger->log('leave', 'cancelled', $leave, "Cancelled student leave application #{$leave->id}");

        return $this->query()->findOrFail($leave->id);
    }

    public function review(LeaveApplication $leave, LeaveStatus $decision, User $reviewer, ?string $note): LeaveApplication
    {
        $this->guardPending($leave);

        $leave->forceFill([
            'status' => $decision,
            'reviewed_by' => $reviewer->id,
            'reviewed_at' => now(),
            'review_note' => $note,
        ])->save();

        $this->logger->log('leave', $decision->value, $leave, "Student leave application #{$leave->id} {$decision->value}", ['note' => $note]);

        return $this->query()->findOrFail($leave->id);
    }

    private function guardPending(LeaveApplication $leave): void
    {
        if ($leave->status !== LeaveStatus::Pending) {
            throw new DomainException(__('messages.leave_not_pending'), 'leave_not_pending');
        }
    }
}
