<?php

namespace App\Services\Students;

use App\Enums\EnrollmentStatus;
use App\Enums\StudentStatus;
use App\Enums\SystemRole;
use App\Enums\TransferType;
use App\Exceptions\DomainException;
use App\Models\AcademicSession;
use App\Models\Section;
use App\Models\Student;
use App\Models\StudentEnrollment;
use App\Models\StudentTransfer;
use App\Models\User;
use App\Services\Accounts\AccountProvisioner;
use App\Support\ActivityLogger;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * Student profiles and academic placement (spec §5): profile edits, section/roll/group changes, optional
 * subjects, status, transfer, login account.
 */
class StudentService
{
    private const SORTABLE = ['name', 'student_uid', 'admission_no', 'admission_date', 'created_at'];

    /** Student columns the admin may edit after admission. */
    private const PROFILE_FIELDS = [
        'registration_no', 'name', 'name_bn', 'date_of_birth', 'gender', 'blood_group', 'religion', 'birth_registration_no',
        'nationality', 'father_name', 'father_phone', 'mother_name', 'mother_phone', 'present_address', 'permanent_address',
        'emergency_contact_name', 'emergency_contact_phone', 'previous_school', 'previous_class', 'previous_result', 'admission_date',
    ];

    public function __construct(
        private readonly ActivityLogger $logger,
        private readonly EnrollmentService $enrollments,
        private readonly AccountProvisioner $accounts,
    ) {}

    /**
     * Students of a session (default: the current one), optionally narrowed to a class/section.
     *
     * @param  array<string, mixed>  $filters
     * @return LengthAwarePaginator<int, Student>
     */
    public function paginate(array $filters, ?string $search, string $sort, int $perPage): LengthAwarePaginator
    {
        $sessionId = ! empty($filters['academic_session_id']) ? (int) $filters['academic_session_id'] : AcademicSession::current()?->id;
        $sectionId = ! empty($filters['section_id']) ? (int) $filters['section_id'] : null;

        $query = Student::query()->with(['user', 'enrollments.section.schoolClass', 'enrollments.section.shift', 'enrollments.group', 'enrollments.academicSession'])
            ->when($search, fn (Builder $q, string $term) => $q->where(fn (Builder $inner) => $inner
                ->where('name', 'like', "%$term%")->orWhere('name_bn', 'like', "%$term%")->orWhere('student_uid', 'like', "%$term%")
                ->orWhere('admission_no', 'like', "%$term%")->orWhere('registration_no', 'like', "%$term%")
                ->orWhere('father_phone', 'like', "%$term%")->orWhere('mother_phone', 'like', "%$term%")
                ->orWhereHas('guardians', fn (Builder $g) => $g->where('guardians.phone', 'like', "%$term%"))));

        foreach (['status', 'gender'] as $column) {
            if (! empty($filters[$column])) {
                $query->where($column, $filters[$column]);
            }
        }

        // Any placement filter (session, class, section, group) narrows to students enrolled that way; the session
        // defaults to the current one. Without such a filter every student is listed.
        $placement = array_filter([
            'school_class_id' => ! empty($filters['school_class_id']) ? (int) $filters['school_class_id'] : null,
            'section_id' => $sectionId,
            'academic_group_id' => ! empty($filters['academic_group_id']) ? (int) $filters['academic_group_id'] : null,
        ]);

        if ($placement !== [] || ! empty($filters['academic_session_id'])) {
            $query->whereHas('enrollments', fn (Builder $e) => $e->where($placement + ['academic_session_id' => $sessionId]));
        }

        $column = ltrim($sort, '-');
        $direction = str_starts_with($sort, '-') ? 'desc' : 'asc';

        if ($column === 'roll' && $sectionId !== null && $sessionId !== null) {
            $query->orderBy(StudentEnrollment::query()->select('roll_no')->whereColumn('student_id', 'students.id')
                ->where('academic_session_id', $sessionId)->where('section_id', $sectionId)->limit(1), $direction);
        } elseif (in_array($column, self::SORTABLE, true)) {
            $query->orderBy($column, $direction);
        } else {
            $query->orderBy('name');
        }

        return $query->orderBy('id')->paginate($perPage);
    }

    public function find(int $id): Student
    {
        return Student::query()->with([
            'user', 'documents', 'guardians.user',
            'enrollments.section.schoolClass', 'enrollments.section.shift', 'enrollments.group', 'enrollments.academicSession', 'enrollments.subjects.subject',
            'transfers.fromSection.schoolClass', 'transfers.toSection.schoolClass',
        ])->findOrFail($id);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(Student $student, array $data): Student
    {
        DB::transaction(function () use ($student, $data): void {
            $student->fill(array_intersect_key($data, array_flip(self::PROFILE_FIELDS)))->save();

            if ($student->user !== null) {
                $student->user->forceFill(['name' => $student->name])->save();
            }
        });

        $this->logger->log('students', 'updated', $student, "Updated student {$student->student_uid}", ['fields' => array_keys($data)]);

        return $this->find($student->id);
    }

    public function storePhoto(Student $student, UploadedFile $photo): Student
    {
        $path = $photo->store('students', 'public');

        if ($path === false) {
            throw new DomainException(__('messages.upload_failed'), 'upload_failed', 500);
        }

        $old = $student->photo_path;
        $student->forceFill(['photo_path' => $path])->save();

        if ($old !== null) {
            Storage::disk('public')->delete($old);
        }

        $this->logger->log('students', 'photo_updated', $student, "Updated photo of {$student->student_uid}");

        return $this->find($student->id);
    }

    /**
     * Status controls the login: only an active student can sign in.
     */
    public function setStatus(Student $student, StudentStatus $status): Student
    {
        DB::transaction(function () use ($student, $status): void {
            $student->forceFill(['status' => $status])->save();

            if ($student->user !== null) {
                $active = $status === StudentStatus::Active;
                $student->user->forceFill(['status' => $active ? 'active' : 'inactive'])->save();

                if (! $active) {
                    $student->user->tokens()->delete();
                }
            }
        });

        $this->logger->log('students', 'status_changed', $student, "Student {$student->student_uid} is now {$status->value}");

        return $this->find($student->id);
    }

    /**
     * Change section / group / shift / roll of the current-session enrollment.
     *
     * @param  array<string, mixed>  $data  section_id, academic_group_id, shift_id, roll_no (all optional)
     */
    public function updatePlacement(Student $student, array $data): Student
    {
        $enrollment = $this->currentEnrollment($student);

        DB::transaction(function () use ($enrollment, $data): void {
            $section = isset($data['section_id']) ? Section::query()->findOrFail((int) $data['section_id']) : $enrollment->section;
            $groupId = array_key_exists('academic_group_id', $data) ? $data['academic_group_id'] : $enrollment->academic_group_id;

            if ($section->school_class_id !== $enrollment->school_class_id) {
                throw new DomainException(__('messages.section_class_mismatch'), 'section_class_mismatch', 422);
            }

            $this->enrollments->assertPlacement($section, $enrollment->school_class_id, $groupId);

            $moving = $section->id !== $enrollment->section_id;

            if ($moving) {
                $this->enrollments->assertCapacity($section, $enrollment->academic_session_id);
            }

            $roll = isset($data['roll_no']) ? (int) $data['roll_no'] : ($moving ? $this->enrollments->nextRoll($enrollment->academic_session_id, $section->id) : $enrollment->roll_no);

            if ($this->enrollments->rollTaken($enrollment->academic_session_id, $section->id, $roll, $enrollment->id)) {
                throw new DomainException(__('messages.roll_taken'), 'roll_taken', 422);
            }

            $groupChanged = $groupId !== $enrollment->academic_group_id;

            $enrollment->forceFill([
                'section_id' => $section->id,
                'academic_group_id' => $groupId,
                'shift_id' => array_key_exists('shift_id', $data) ? $data['shift_id'] : ($moving ? $section->shift_id : $enrollment->shift_id),
                'roll_no' => $roll,
            ])->save();

            if ($groupChanged) {
                $this->enrollments->syncSubjects($enrollment, []);
            }
        });

        $this->logger->log('students', 'placement_changed', $student, "Changed placement of {$student->student_uid}", ['fields' => array_keys($data)]);

        return $this->find($student->id);
    }

    /**
     * Replace the optional/fourth subjects of the current-session enrollment.
     *
     * @param  list<int>  $optionalSubjectIds
     */
    public function updateSubjects(Student $student, array $optionalSubjectIds, ?int $fourthSubjectId): Student
    {
        $enrollment = $this->currentEnrollment($student);

        DB::transaction(fn () => $this->enrollments->syncSubjects($enrollment, $optionalSubjectIds, $fourthSubjectId));

        $this->logger->log('students', 'subjects_changed', $student, "Changed subjects of {$student->student_uid}");

        return $this->find($student->id);
    }

    /**
     * Transfer between sections of the same class (`internal`) or out of the institution (`out`).
     *
     * @param  array<string, mixed>  $data  type, transfer_date, reason, to_section_id (internal), destination_school (out)
     */
    public function transfer(Student $student, array $data, User $actor): Student
    {
        $type = TransferType::from((string) $data['type']);
        $enrollment = $this->currentEnrollment($student);

        DB::transaction(function () use ($student, $data, $type, $enrollment, $actor): void {
            $from = $enrollment->section_id;
            $toId = null;

            if ($type === TransferType::Internal) {
                $to = Section::query()->findOrFail((int) $data['to_section_id']);

                if ($to->school_class_id !== $enrollment->school_class_id) {
                    throw new DomainException(__('messages.section_class_mismatch'), 'section_class_mismatch', 422);
                }

                if ($to->id === $from) {
                    throw new DomainException(__('messages.section_class_mismatch'), 'section_class_mismatch', 422);
                }

                $this->enrollments->assertCapacity($to, $enrollment->academic_session_id);
                $enrollment->forceFill([
                    'section_id' => $to->id,
                    'shift_id' => $to->shift_id ?? $enrollment->shift_id,
                    'roll_no' => $this->enrollments->nextRoll($enrollment->academic_session_id, $to->id),
                ])->save();
                $toId = $to->id;
            } else {
                $enrollment->forceFill(['status' => EnrollmentStatus::Transferred])->save();
                $student->forceFill(['status' => StudentStatus::Transferred])->save();

                if ($student->user !== null) {
                    $student->user->forceFill(['status' => 'inactive'])->save();
                    $student->user->tokens()->delete();
                }
            }

            StudentTransfer::query()->create([
                'student_id' => $student->id,
                'type' => $type,
                'from_section_id' => $from,
                'to_section_id' => $toId,
                'transfer_date' => $data['transfer_date'],
                'reason' => $data['reason'] ?? null,
                'destination_school' => $data['destination_school'] ?? null,
                'created_by' => $actor->id,
            ]);
        });

        $this->logger->log('students', 'transferred', $student, "Transferred {$student->student_uid} ({$type->value})");

        return $this->find($student->id);
    }

    public function createAccount(Student $student, string $email): Student
    {
        if ($student->user_id !== null) {
            throw new DomainException(__('messages.student_account_exists'), 'student_account_exists', 422);
        }

        $user = DB::transaction(function () use ($student, $email): User {
            $user = $this->accounts->create($student->name, $email, null, SystemRole::Student);
            $student->forceFill(['user_id' => $user->id])->save();

            return $user;
        });

        $this->accounts->notify($user, SystemRole::Student);
        $this->logger->log('students', 'account_created', $student, "Created login for {$student->student_uid}");

        return $this->find($student->id);
    }

    public function resetPassword(Student $student, string $password): void
    {
        $user = $student->user ?? throw new DomainException(__('messages.student_no_enrollment'), 'no_account', 422);
        $user->forceFill(['password' => $password, 'must_change_password' => true])->save();
        $user->tokens()->delete();

        $this->logger->log('students', 'password_reset', $student, "Reset password of {$student->student_uid}");
    }

    public function delete(Student $student): void
    {
        DB::transaction(function () use ($student): void {
            if ($student->user !== null) {
                $student->user->tokens()->delete();
                $student->user->delete();
            }

            $student->delete();
        });

        $this->logger->log('students', 'deleted', $student, "Deleted student {$student->student_uid}");
    }

    /**
     * Dropdown rows `[{value, label, label_bn}]` for students of a section.
     *
     * @return list<array{value: int, label: string, label_bn: string|null, roll_no: int}>
     */
    public function options(int $sectionId, ?int $sessionId): array
    {
        $sessionId ??= AcademicSession::current()?->id;

        return array_values(StudentEnrollment::query()->with('student')->where('section_id', $sectionId)->where('academic_session_id', $sessionId)
            ->where('status', EnrollmentStatus::Active->value)->orderBy('roll_no')->get()
            ->map(fn (StudentEnrollment $e): array => [
                'value' => $e->student_id,
                'label' => $e->roll_no.' – '.$e->student->name,
                'label_bn' => $e->roll_no.' – '.($e->student->name_bn ?? $e->student->name),
                'roll_no' => $e->roll_no,
            ])->all());
    }

    private function currentEnrollment(Student $student): StudentEnrollment
    {
        $session = AcademicSession::current() ?? throw new DomainException(__('messages.no_current_session'), 'no_current_session', 422);

        return StudentEnrollment::query()->with(['section', 'student'])
            ->where('student_id', $student->id)->where('academic_session_id', $session->id)
            ->where('status', EnrollmentStatus::Active->value)->first()
            ?? throw new DomainException(__('messages.student_no_enrollment'), 'student_no_enrollment', 422);
    }
}
