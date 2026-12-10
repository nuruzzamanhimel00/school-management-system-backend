<?php

namespace App\Services\Engagement;

use App\Enums\ComplaintStatus;
use App\Models\Complaint;
use App\Models\User;
use App\Support\ActivityLogger;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;

/**
 * Complaints and feedback (spec §6, §11): filed by students and guardians, answered by the office.
 */
class ComplaintService
{
    private const WITH = ['user.student', 'user.guardian', 'student.media', 'responder'];

    public function __construct(private readonly ActivityLogger $logger) {}

    /**
     * @param  array<string, mixed>  $filters
     * @return LengthAwarePaginator<int, Complaint>
     */
    public function paginate(array $filters, int $perPage, ?User $owner = null): LengthAwarePaginator
    {
        $query = Complaint::query()->with(self::WITH)->latest('id');

        if ($owner !== null) {
            $query->where('user_id', $owner->id);
        }

        foreach (['status', 'category'] as $column) {
            if (! empty($filters[$column])) {
                $query->where($column, $filters[$column]);
            }
        }

        if (! empty($filters['search'])) {
            $term = $filters['search'];
            $query->where(fn (Builder $q) => $q->where('subject', 'like', "%$term%")->orWhere('body', 'like', "%$term%")
                ->orWhereHas('user', fn (Builder $u) => $u->where('name', 'like', "%$term%")));
        }

        return $query->paginate($perPage);
    }

    public function find(int $id, ?User $owner = null): Complaint
    {
        return Complaint::query()->with(self::WITH)
            ->when($owner, fn (Builder $q, User $user) => $q->where('user_id', $user->id))
            ->findOrFail($id);
    }

    /**
     * @param  array<string, mixed>  $data  category, subject, body
     */
    public function create(User $user, ?int $studentId, array $data): Complaint
    {
        $complaint = Complaint::query()->create([
            'user_id' => $user->id,
            'student_id' => $studentId,
            'category' => $data['category'],
            'subject' => $data['subject'],
            'body' => $data['body'],
            'status' => ComplaintStatus::Open,
        ]);

        $this->logger->log('communication', 'complaint_filed', $complaint, "Complaint #{$complaint->id}");

        return $this->find($complaint->id);
    }

    public function respond(Complaint $complaint, ComplaintStatus $status, ?string $response, User $actor): Complaint
    {
        $complaint->status = $status;

        if ($response !== null && $response !== $complaint->response) {
            $complaint->fill(['response' => $response, 'responded_by' => $actor->id, 'responded_at' => now()]);
        }

        $complaint->save();

        $this->logger->log('communication', 'complaint_updated', $complaint, "Complaint #{$complaint->id} is {$status->value}");

        return $this->find($complaint->id);
    }
}
