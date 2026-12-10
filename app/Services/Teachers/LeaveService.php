<?php

namespace App\Services\Teachers;

use App\Enums\LeaveStatus;
use App\Exceptions\DomainException;
use App\Models\LeaveApplication;
use App\Models\User;
use App\Support\ActivityLogger;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;

/**
 * Teacher leave applications (spec §3). Teachers apply and cancel their own; admins approve or reject.
 * Student leave shares the table and is handled by App\Services\Engagement\StudentLeaveService.
 */
class LeaveService
{
    public function __construct(private readonly ActivityLogger $logger) {}

    /**
     * @param  array<string, mixed>  $filters
     * @return LengthAwarePaginator<int, LeaveApplication>
     */
    public function paginate(array $filters, int $perPage, ?User $owner = null): LengthAwarePaginator
    {
        $query = LeaveApplication::query()->with(['applicant', 'reviewer'])->where('applicant_role', 'teacher')->latest('id');

        if ($owner !== null) {
            $query->where('applicant_user_id', $owner->id);
        }

        foreach (['status', 'leave_type'] as $column) {
            if (! empty($filters[$column])) {
                $query->where($column, $filters[$column]);
            }
        }

        if (! empty($filters['from'])) {
            $query->whereDate('to_date', '>=', $filters['from']);
        }

        if (! empty($filters['to'])) {
            $query->whereDate('from_date', '<=', $filters['to']);
        }

        if (! empty($filters['search'])) {
            $term = $filters['search'];
            $query->whereHas('applicant', fn (Builder $q) => $q->where('name', 'like', "%$term%"));
        }

        return $query->paginate($perPage);
    }

    public function find(int $id, ?User $owner = null): LeaveApplication
    {
        $query = LeaveApplication::query()->with(['applicant', 'reviewer'])->where('applicant_role', 'teacher');

        if ($owner !== null) {
            $query->where('applicant_user_id', $owner->id);
        }

        return $query->findOrFail($id);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function apply(User $user, array $data): LeaveApplication
    {
        $from = Carbon::parse((string) $data['from_date']);
        $to = Carbon::parse((string) $data['to_date']);

        $overlap = LeaveApplication::query()
            ->where('applicant_user_id', $user->id)
            ->whereIn('status', [LeaveStatus::Pending->value, LeaveStatus::Approved->value])
            ->whereDate('from_date', '<=', $to)
            ->whereDate('to_date', '>=', $from)
            ->exists();

        if ($overlap) {
            throw new DomainException(__('messages.leave_overlap'), 'leave_overlap');
        }

        $leave = LeaveApplication::query()->create([
            'applicant_user_id' => $user->id,
            'applicant_role' => 'teacher',
            'leave_type' => $data['leave_type'],
            'from_date' => $from,
            'to_date' => $to,
            'days' => (int) $from->diffInDays($to) + 1,
            'reason' => $data['reason'],
            'status' => LeaveStatus::Pending,
        ]);

        $this->logger->log('leave', 'applied', $leave, "Leave application #{$leave->id}", ['days' => $leave->days]);

        return $this->find($leave->id);
    }

    public function cancel(LeaveApplication $leave): LeaveApplication
    {
        $this->guardPending($leave);

        $leave->forceFill(['status' => LeaveStatus::Cancelled])->save();
        $this->logger->log('leave', 'cancelled', $leave, "Cancelled leave application #{$leave->id}");

        return $this->find($leave->id);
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

        $this->logger->log('leave', $decision->value, $leave, "Leave application #{$leave->id} {$decision->value}", ['note' => $note]);

        return $this->find($leave->id);
    }

    private function guardPending(LeaveApplication $leave): void
    {
        if ($leave->status !== LeaveStatus::Pending) {
            throw new DomainException(__('messages.leave_not_pending'), 'leave_not_pending');
        }
    }
}
