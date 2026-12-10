<?php

namespace App\Services\Learning;

use App\Enums\EnrollmentStatus;
use App\Enums\HomeworkStatus;
use App\Enums\SubmissionStatus;
use App\Exceptions\DomainException;
use App\Http\Resources\Academic\SectionBrief;
use App\Http\Resources\Learning\SubmissionResource;
use App\Models\Document;
use App\Models\Homework;
use App\Models\HomeworkSubmission;
use App\Models\Section;
use App\Models\Student;
use App\Models\StudentEnrollment;
use App\Models\Teacher;
use App\Models\User;
use App\Services\Documents\DocumentService;
use App\Support\ActivityLogger;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Homework and assignments (spec §3/§7): setting, attachments, student submissions and checking.
 * A `$teacher` argument limits every read and write to that teacher's own homework and assignments.
 */
class HomeworkService
{
    private const RELATIONS = ['schoolClass', 'section.schoolClass', 'section.shift', 'subject', 'teacher.user', 'documents'];

    public function __construct(
        private readonly TeachingScope $scope,
        private readonly Learner $learner,
        private readonly DocumentService $documents,
        private readonly ActivityLogger $logger,
    ) {}

    /**
     * @param  array<string, mixed>  $filters
     * @return LengthAwarePaginator<int, Homework>
     */
    public function paginate(array $filters, ?string $search, int $perPage, ?Teacher $teacher): LengthAwarePaginator
    {
        $query = Homework::query()->with(self::RELATIONS)->withCount('submissions')
            ->when($search, fn (Builder $q, string $term) => $q->where(fn (Builder $inner) => $inner->where('title', 'like', "%$term%")->orWhere('description', 'like', "%$term%")));

        if ($teacher !== null) {
            $query->where('teacher_id', $teacher->id);
        }

        foreach (['school_class_id', 'subject_id', 'status', 'type'] as $column) {
            if (! empty($filters[$column])) {
                $query->where($column, $filters[$column]);
            }
        }

        if (! empty($filters['section_id'])) {
            $sectionId = (int) $filters['section_id'];
            $classId = (int) Section::query()->whereKey($sectionId)->value('school_class_id');
            $query->where(fn (Builder $q) => $q->where('section_id', $sectionId)
                ->orWhere(fn (Builder $whole) => $whole->whereNull('section_id')->where('school_class_id', $classId)));
        }

        return $query->latest('id')->paginate($perPage);
    }

    public function find(int $id, ?Teacher $teacher): Homework
    {
        $query = Homework::query()->with(self::RELATIONS)->withCount('submissions');

        if ($teacher !== null) {
            $query->where('teacher_id', $teacher->id);
        }

        return $query->findOrFail($id);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function create(array $data, ?Teacher $teacher, User $actor): Homework
    {
        $session = $this->scope->currentSession();
        $homework = Homework::query()->create($this->fields($data, $teacher) + ['academic_session_id' => $session->id, 'created_by' => $actor->id]);

        $this->logger->log('homework', 'created', $homework, "Created homework #{$homework->id}");

        return $this->find($homework->id, $teacher);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(Homework $homework, array $data, ?Teacher $teacher): Homework
    {
        $homework->fill($this->fields($data, $teacher))->save();

        $this->logger->log('homework', 'updated', $homework, "Updated homework #{$homework->id}");

        return $this->find($homework->id, $teacher);
    }

    public function delete(Homework $homework): void
    {
        if ($homework->submissions()->exists()) {
            throw new DomainException(__('messages.in_use', ['usage' => __('learning.usage_submissions')]), 'in_use');
        }

        $homework->delete();

        $this->logger->log('homework', 'deleted', $homework, "Deleted homework #{$homework->id}");
    }

    public function attach(Homework $homework, UploadedFile $file, ?string $title, User $actor): Document
    {
        return $this->documents->store($homework, $file, 'homework_attachment', $title, $actor);
    }

    public function document(Homework $homework, int $documentId): Document
    {
        return $homework->documents()->findOrFail($documentId);
    }

    /**
     * Every student the homework is for (plus anyone who handed it in before moving), with their submission.
     *
     * @return list<array<string, mixed>>
     */
    public function submissions(Homework $homework): array
    {
        $submissions = $homework->submissions()->with('documents')->get()->keyBy('student_id');

        $enrollments = StudentEnrollment::query()->with(['student', 'section.schoolClass', 'section.shift'])
            ->where('academic_session_id', $homework->academic_session_id)
            ->where(fn (Builder $q) => $q->whereIn('student_id', $submissions->keys())
                ->orWhere(fn (Builder $targeted) => $targeted->where('school_class_id', $homework->school_class_id)
                    ->where('status', EnrollmentStatus::Active->value)
                    ->when($homework->section_id, fn (Builder $s, int $id) => $s->where('section_id', $id))))
            ->orderBy('section_id')->orderBy('roll_no')->get();

        return array_values($enrollments->map(function (StudentEnrollment $e) use ($submissions): array {
            $submission = $submissions->get($e->student_id);

            return [
                'student_id' => $e->student_id,
                'name' => $e->student->name,
                'name_bn' => $e->student->name_bn,
                'roll_no' => $e->roll_no,
                'section' => SectionBrief::make($e->section),
                'submission' => $submission === null ? null : SubmissionResource::make($submission),
            ];
        })->all());
    }

    public function submission(Homework $homework, int $submissionId): HomeworkSubmission
    {
        return $homework->submissions()->with('documents')->findOrFail($submissionId);
    }

    /**
     * Checked locks the submission; returned hands it back for another attempt.
     *
     * @param  array<string, mixed>  $data
     */
    public function grade(Homework $homework, HomeworkSubmission $submission, array $data, User $actor): HomeworkSubmission
    {
        $marks = $data['marks'] ?? null;

        if ($marks !== null && $homework->total_marks !== null && (float) $marks > $homework->total_marks) {
            throw new DomainException(__('learning.marks_too_high', ['total' => $homework->total_marks]), 'marks_too_high', 422);
        }

        $submission->fill([
            'status' => SubmissionStatus::from((string) $data['status']),
            'marks' => $marks,
            'feedback' => $data['feedback'] ?? null,
            'checked_by' => $actor->id,
            'checked_at' => now(),
        ])->save();

        $this->logger->log('homework', 'submission_'.$submission->status->value, $submission, "Submission #{$submission->id} {$submission->status->value}");

        return $submission->load('documents');
    }

    // ───────────── Student / parent view ─────────────

    /**
     * @param  array<string, mixed>  $filters  subject_id, pending
     * @return LengthAwarePaginator<int, Homework>
     */
    public function paginateFor(?StudentEnrollment $enrollment, int $studentId, array $filters, int $perPage): LengthAwarePaginator
    {
        $query = Homework::query()->with(self::RELATIONS)->visibleTo($enrollment);

        if (! empty($filters['subject_id'])) {
            $query->where('subject_id', (int) $filters['subject_id']);
        }

        if (filter_var($filters['pending'] ?? false, FILTER_VALIDATE_BOOLEAN)) {
            $query->pendingFor($studentId);
        }

        $page = $query->orderByDesc('due_at')->orderByDesc('id')->paginate($perPage);

        $own = HomeworkSubmission::query()->with('documents')->where('student_id', $studentId)->whereIn('homework_id', collect($page->items())->pluck('id'))->get()->keyBy('homework_id');

        foreach ($page->items() as $homework) {
            $homework->setRelation('ownSubmission', $own->get($homework->id));
        }

        return $page;
    }

    public function findFor(?StudentEnrollment $enrollment, int $studentId, int $id): Homework
    {
        $homework = Homework::query()->with(self::RELATIONS)->visibleTo($enrollment)->findOrFail($id);
        $homework->setRelation('ownSubmission', $homework->submissions()->with('documents')->where('student_id', $studentId)->first());

        return $homework;
    }

    /**
     * Open homework the student still has to hand in (for dashboards).
     */
    public function pendingCount(Student $student): int
    {
        return Homework::query()->visibleTo($this->learner->enrollment($student))->pendingFor($student->id)->count();
    }

    /**
     * Hand in or re-do work. New files replace the earlier ones; sending only text keeps them.
     *
     * @param  list<UploadedFile>  $files
     */
    public function submit(Homework $homework, int $studentId, ?string $body, array $files, User $actor): HomeworkSubmission
    {
        if (! $homework->acceptsSubmissions()) {
            throw new DomainException(__('learning.homework_closed'), 'homework_closed');
        }

        return DB::transaction(function () use ($homework, $studentId, $body, $files, $actor): HomeworkSubmission {
            $submission = $homework->submissions()->where('student_id', $studentId)->lockForUpdate()->first();

            if ($submission?->status === SubmissionStatus::Checked) {
                throw new DomainException(__('learning.submission_locked'), 'submission_locked');
            }

            $submission ??= new HomeworkSubmission(['homework_id' => $homework->id, 'student_id' => $studentId]);
            $submission->fill([
                'submitted_at' => now(),
                'body' => $body,
                'is_late' => $homework->due_at->isPast(),
                'status' => SubmissionStatus::Submitted,
                'marks' => null,
                'checked_by' => null,
                'checked_at' => null,
            ])->save();

            if ($files !== []) {
                $replaced = $submission->documents()->get();

                foreach ($files as $file) {
                    $this->documents->store($submission, $file, 'homework_submission', null, $actor);
                }

                // Removing a file cannot be rolled back, so the old ones go only once the new ones are committed.
                DB::afterCommit(fn () => $replaced->each(fn (Document $document) => $this->documents->delete($document)));
            }

            return $submission;
        })->load('documents');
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
            throw new DomainException(__('learning.section_class_mismatch'), 'section_class_mismatch', 422);
        }

        if ($teacher !== null && ! in_array($sectionId, $this->scope->assertTeaches($teacher, $classId, $subjectId), true)) {
            throw $this->scope->notYours();
        }

        $timezone = (string) config('app.timezone');

        return [
            'school_class_id' => $classId,
            'section_id' => $sectionId,
            'subject_id' => $subjectId,
            'teacher_id' => $teacher !== null ? $teacher->id : (int) $data['teacher_id'],
            'type' => $data['type'],
            'title' => $data['title'],
            'description' => $data['description'] ?? null,
            'total_marks' => $data['total_marks'] ?? null,
            'due_at' => Carbon::parse((string) $data['due_at'])->setTimezone($timezone),
            'allow_late' => (bool) ($data['allow_late'] ?? false),
            'status' => HomeworkStatus::from((string) $data['status']),
            'publish_at' => empty($data['publish_at']) ? null : Carbon::parse((string) $data['publish_at'])->setTimezone($timezone),
        ];
    }
}
