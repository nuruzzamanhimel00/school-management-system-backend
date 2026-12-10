<?php

namespace App\Services\Exams;

use App\Enums\ExamStatus;
use App\Exceptions\DomainException;
use App\Models\Exam;
use App\Models\User;
use App\Support\ActivityLogger;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Exam setup: the exam itself, its classes and its draft/scheduled status (spec §9).
 */
class ExamService
{
    private const FIELDS = ['academic_session_id', 'exam_type_id', 'name', 'name_bn', 'start_date', 'end_date'];

    public function __construct(private readonly ActivityLogger $logger) {}

    /**
     * @param  array<string, mixed>  $filters
     * @return LengthAwarePaginator<int, Exam>
     */
    public function paginate(array $filters, ?string $search, int $perPage): LengthAwarePaginator
    {
        return $this->query($filters, $search)->paginate($perPage);
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return list<array{value: int, label: string, label_bn: string|null}>
     */
    public function options(array $filters): array
    {
        return array_values($this->query($filters, null)->limit(500)->get()
            ->map(fn (Exam $exam): array => ['value' => $exam->id, 'label' => $exam->name, 'label_bn' => $exam->name_bn])
            ->all());
    }

    public function find(int $id): Exam
    {
        return Exam::query()->with(['examType', 'academicSession', 'classes'])->withCount('subjects')->findOrFail($id);
    }

    /**
     * Setup of a published exam is frozen until its results are reopened.
     */
    public function assertNotPublished(Exam $exam): void
    {
        if ($exam->status === ExamStatus::Published) {
            throw new DomainException(__('exams.published'), 'exam_published');
        }
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function create(array $data, User $actor): Exam
    {
        $exam = DB::transaction(function () use ($data, $actor): Exam {
            $exam = Exam::query()->create(array_intersect_key($data, array_flip(self::FIELDS)) + [
                'status' => ExamStatus::Draft,
                'created_by' => $actor->id,
            ]);
            $exam->classes()->sync($data['class_ids']);

            return $exam;
        });

        $this->logger->log('exams', 'created', $exam, "Created exam #{$exam->id}");

        return $this->find($exam->id);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(Exam $exam, array $data): Exam
    {
        $this->assertNotPublished($exam);

        DB::transaction(function () use ($exam, $data): void {
            if ((int) $data['academic_session_id'] !== $exam->academic_session_id && $exam->subjects()->exists()) {
                throw new DomainException(__('exams.session_locked'), 'exam_session_locked');
            }

            $classIds = array_map(intval(...), (array) $data['class_ids']);

            if ($exam->subjects()->whereNotIn('school_class_id', $classIds)->exists()) {
                throw new DomainException(__('exams.class_in_use'), 'exam_class_in_use');
            }

            $outside = $exam->subjects()->whereNotNull('exam_date')->where(function (Builder $q) use ($data): void {
                $q->whereDate('exam_date', '<', $data['start_date'])->orWhereDate('exam_date', '>', $data['end_date']);
            })->exists();

            if ($outside) {
                throw ValidationException::withMessages(['start_date' => __('exams.papers_outside_dates')]);
            }

            $exam->fill(array_intersect_key($data, array_flip(self::FIELDS)))->save();
            $exam->classes()->sync($classIds);
        });

        $this->logger->log('exams', 'updated', $exam, "Updated exam #{$exam->id}");

        return $this->find($exam->id);
    }

    public function delete(Exam $exam): void
    {
        $this->assertNotPublished($exam);

        if ($exam->marks()->exists()) {
            throw new DomainException(__('exams.has_marks'), 'exam_has_marks');
        }

        // Without marks nothing of value hangs off the exam; clearing the children keeps rooms and classes deletable.
        DB::transaction(function () use ($exam): void {
            $exam->invigilators()->delete();
            $exam->seatPlans()->delete();
            $exam->subjects()->delete();
            $exam->classes()->detach();
            $exam->delete();
        });

        $this->logger->log('exams', 'deleted', $exam, "Deleted exam #{$exam->id}");
    }

    public function setStatus(Exam $exam, ExamStatus $status): Exam
    {
        $this->assertNotPublished($exam);

        if ($status === ExamStatus::Scheduled && ! $exam->subjects()->exists()) {
            throw new DomainException(__('exams.no_subjects'), 'exam_no_subjects', 422);
        }

        if ($status === ExamStatus::Draft && $exam->marks()->exists()) {
            throw new DomainException(__('exams.has_marks'), 'exam_has_marks');
        }

        if ($exam->status !== $status) {
            $exam->forceFill(['status' => $status])->save();
            $this->logger->log('exams', 'status_changed', $exam, "Exam #{$exam->id} is now {$status->value}");
        }

        return $this->find($exam->id);
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return Builder<Exam>
     */
    private function query(array $filters, ?string $search): Builder
    {
        $query = Exam::query()->with(['examType', 'academicSession', 'classes'])->withCount('subjects');

        foreach (['academic_session_id', 'exam_type_id', 'status'] as $column) {
            if (! empty($filters[$column])) {
                $query->where($column, $filters[$column]);
            }
        }

        if ($search !== null && $search !== '') {
            $query->where(function (Builder $q) use ($search): void {
                $q->where('name', 'like', "%$search%")->orWhere('name_bn', 'like', "%$search%");
            });
        }

        return $query->orderByDesc('start_date')->orderByDesc('id');
    }
}
