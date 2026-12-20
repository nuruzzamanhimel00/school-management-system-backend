<?php

namespace App\Services\Students;

use App\Enums\AdmissionSource;
use App\Enums\AdmissionStatus;
use App\Enums\GuardianRelation;
use App\Enums\StudentStatus;
use App\Enums\SystemRole;
use App\Exceptions\DomainException;
use App\Models\AdmissionApplication;
use App\Models\Section;
use App\Models\Student;
use App\Models\User;
use App\Services\Accounts\AccountProvisioner;
use App\Services\Guardians\GuardianService;
use App\Services\Mail\EmailService;
use App\Support\ActivityLogger;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * Admission applications (spec §5): record, review, then approve — which creates the student, enrollment,
 * subjects, guardian and (optional) logins in ONE transaction — or reject.
 */
class StudentAdmissionService
{
    /** Application columns that come straight from the validated payload. */
    private const APPLICATION_FIELDS = [
        'academic_session_id', 'school_class_id', 'academic_group_id', 'shift_id', 'applicant_name', 'name_bn', 'applicant_email',
        'date_of_birth', 'gender', 'blood_group', 'religion', 'birth_registration_no', 'father_name', 'father_phone',
        'mother_name', 'mother_phone', 'guardian_name', 'guardian_relation', 'guardian_phone', 'guardian_email', 'guardian_nid',
        'guardian_occupation', 'present_address', 'permanent_address', 'emergency_contact_name', 'emergency_contact_phone',
        'previous_school', 'previous_class', 'previous_result',
    ];

    public function __construct(
        private readonly ActivityLogger $logger,
        private readonly StudentIdentifiers $identifiers,
        private readonly EnrollmentService $enrollments,
        private readonly GuardianService $guardians,
        private readonly AccountProvisioner $accounts,
        private readonly EmailService $emails,
    ) {}

    /**
     * @param  array<string, mixed>  $filters
     * @return LengthAwarePaginator<int, AdmissionApplication>
     */
    public function paginate(array $filters, ?string $search, int $perPage): LengthAwarePaginator
    {
        $query = AdmissionApplication::query()->with(['schoolClass', 'academicSession', 'group'])
            ->when($search, fn (Builder $q, string $term) => $q->where(fn (Builder $inner) => $inner
                ->where('application_no', 'like', "%$term%")->orWhere('applicant_name', 'like', "%$term%")
                ->orWhere('guardian_phone', 'like', "%$term%")->orWhere('guardian_name', 'like', "%$term%")));

        foreach (['status', 'source', 'school_class_id', 'academic_session_id'] as $column) {
            if (! empty($filters[$column])) {
                $query->where($column, $filters[$column]);
            }
        }

        return $query->latest('id')->paginate($perPage);
    }

    public function find(int $id): AdmissionApplication
    {
        return AdmissionApplication::query()->with(['schoolClass', 'academicSession', 'group', 'shift', 'documents', 'student'])->findOrFail($id);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function create(array $data, ?User $actor, AdmissionSource $source = AdmissionSource::Offline): AdmissionApplication
    {
        $this->assertGroup($data);

        $application = AdmissionApplication::query()->create($this->fields($data) + [
            'application_no' => $this->identifiers->applicationNo(),
            'source' => $source,
            'status' => AdmissionStatus::Pending,
        ]);

        $this->logger->log('students', 'application_created', $application, "Created admission application {$application->application_no}");

        return $this->find($application->id);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(AdmissionApplication $application, array $data): AdmissionApplication
    {
        $this->assertOpen($application);
        $this->assertGroup($data);

        $application->fill($this->fields($data))->save();

        $this->logger->log('students', 'application_updated', $application, "Updated admission application {$application->application_no}");

        return $this->find($application->id);
    }

    public function delete(AdmissionApplication $application): void
    {
        $this->assertOpen($application);
        $application->delete();

        $this->logger->log('students', 'application_deleted', $application, "Deleted admission application {$application->application_no}");
    }

    public function startReview(AdmissionApplication $application, User $actor): AdmissionApplication
    {
        $this->assertOpen($application);
        $application->forceFill(['status' => AdmissionStatus::UnderReview, 'reviewed_by' => $actor->id])->save();

        $this->logger->log('students', 'application_review_started', $application, "Application {$application->application_no} under review");

        return $this->find($application->id);
    }

    public function reject(AdmissionApplication $application, string $note, User $actor): AdmissionApplication
    {
        $this->assertOpen($application);
        $application->forceFill([
            'status' => AdmissionStatus::Rejected, 'reviewed_by' => $actor->id, 'reviewed_at' => now(), 'review_note' => $note,
        ])->save();

        $this->logger->log('students', 'application_rejected', $application, "Rejected application {$application->application_no}", ['note' => $note]);

        return $this->find($application->id);
    }

    /**
     * Offline admission in one step: record the form and enroll straight away, all in one transaction —
     * if the enrollment fails (full section, clashing roll, …) the application is not kept either.
     *
     * @param  array<string, mixed>  $data  application fields
     * @param  array<string, mixed>  $placement  see {@see approve()}
     */
    public function admit(array $data, array $placement, User $actor): Student
    {
        return DB::transaction(fn (): Student => $this->approve($this->create($data, $actor), $placement, $actor));
    }

    /**
     * Approve = enroll. Everything is created in one transaction; e-mails are queued only after it commits.
     *
     * @param  array<string, mixed>  $placement  section_id, optional roll_no, admission_date, optional_subject_ids[], fourth_subject_id, registration_no, student_uid
     */
    public function approve(AdmissionApplication $application, array $placement, User $actor): Student
    {
        /** @var list<array{0: User, 1: SystemRole}> $newUsers */
        $newUsers = [];

        $student = DB::transaction(function () use ($application, $placement, $actor, &$newUsers): Student {
            /** @var AdmissionApplication $locked */
            $locked = AdmissionApplication::query()->lockForUpdate()->findOrFail($application->id);
            $this->assertOpen($locked);

            $section = Section::query()->findOrFail((int) $placement['section_id']);
            $this->enrollments->assertPlacement($section, $locked->school_class_id, $locked->academic_group_id);
            $this->enrollments->assertCapacity($section, $locked->academic_session_id);

            $user = $locked->applicant_email
                ? $this->accounts->create($locked->applicant_name, $locked->applicant_email, null, SystemRole::Student)
                : null;

            if ($user !== null) {
                $newUsers[] = [$user, SystemRole::Student];
            }

            $customUid = isset($placement['student_uid']) && trim((string) $placement['student_uid']) !== ''
                ? trim((string) $placement['student_uid'])
                : null;

            $student = Student::query()->create([
                'user_id' => $user?->id,
                'admission_no' => $this->identifiers->admissionNo(),
                'student_uid' => $customUid ?? $this->identifiers->studentUid(),
                'registration_no' => $placement['registration_no'] ?? null,
                'name' => $locked->applicant_name,
                'name_bn' => $locked->name_bn,
                'date_of_birth' => $locked->date_of_birth,
                'gender' => $locked->gender,
                'blood_group' => $locked->blood_group,
                'religion' => $locked->religion,
                'birth_registration_no' => $locked->birth_registration_no,
                'father_name' => $locked->father_name,
                'father_phone' => $locked->father_phone,
                'mother_name' => $locked->mother_name,
                'mother_phone' => $locked->mother_phone,
                'present_address' => $locked->present_address,
                'permanent_address' => $locked->permanent_address,
                'emergency_contact_name' => $locked->emergency_contact_name ?? $locked->guardian_name,
                'emergency_contact_phone' => $locked->emergency_contact_phone ?? $locked->guardian_phone,
                'previous_school' => $locked->previous_school,
                'previous_class' => $locked->previous_class,
                'previous_result' => $locked->previous_result,
                'admission_date' => $placement['admission_date'] ?? now()->toDateString(),
                'status' => StudentStatus::Active,
                'admission_application_id' => $locked->id,
            ]);

            $this->enrollments->enroll(
                $student,
                $locked->academic_session_id,
                $section,
                $locked->academic_group_id,
                $locked->shift_id,
                isset($placement['roll_no']) ? (int) $placement['roll_no'] : null,
                null,
                array_values(array_map('intval', $placement['optional_subject_ids'] ?? [])),
                isset($placement['fourth_subject_id']) ? (int) $placement['fourth_subject_id'] : null,
            );

            [$guardian, $guardianUser] = $this->guardians->resolve([
                'name' => $locked->guardian_name,
                'phone' => $locked->guardian_phone,
                'email' => $locked->guardian_email,
                'nid' => $locked->guardian_nid,
                'occupation' => $locked->guardian_occupation,
                'address' => $locked->present_address,
            ]);

            if ($guardianUser !== null) {
                $newUsers[] = [$guardianUser, SystemRole::Guardian];
            }

            $relation = GuardianRelation::tryFrom($locked->guardian_relation) ?? GuardianRelation::Guardian;
            $this->guardians->link($guardian, $student, $relation, true, $guardian->email !== null);

            $locked->forceFill([
                'status' => AdmissionStatus::Enrolled, 'student_id' => $student->id,
                'reviewed_by' => $actor->id, 'reviewed_at' => now(),
            ])->save();

            return $student;
        });

        // After the commit, so a refused enrollment leaves no file behind.
        DB::afterCommit(fn () => $this->copyPhoto($application, $student));

        $this->logger->log('students', 'admitted', $student, "Admitted {$student->name} ({$student->student_uid})");

        foreach ($newUsers as [$user, $role]) {
            $this->accounts->notify($user, $role);
        }

        $this->sendConfirmation($student);

        return $student;
    }

    /**
     * The student gets their own copy of the applicant's photo; the application keeps its record.
     */
    private function copyPhoto(AdmissionApplication $application, Student $student): void
    {
        $photo = $application->image();

        if ($photo !== null && Storage::disk($photo->disk)->exists($photo->getPathRelativeToRoot())) {
            rescue(fn () => $photo->copy($student, $student->imageCollection(), $photo->disk));
        }
    }

    private function sendConfirmation(Student $student): void
    {
        $recipients = [];

        foreach ($student->guardians()->with('user')->get() as $guardian) {
            if ($guardian->email !== null && $guardian->pivot->can_receive_email) {
                $recipients[$guardian->email] = [$guardian->name, $guardian->user->locale ?? 'en'];
            }
        }

        if ($student->user_id !== null && $student->user !== null) {
            $recipients[$student->user->email] = [$student->name, $student->user->locale];
        }

        foreach ($recipients as $email => [$name, $locale]) {
            $this->emails->queue('admission_confirmation', (string) $email, $name, $locale, ['student_id' => $student->id], $student);
        }
    }

    private function assertOpen(AdmissionApplication $application): void
    {
        if (! in_array($application->status, [AdmissionStatus::Pending, AdmissionStatus::UnderReview], true)) {
            throw new DomainException(__('messages.application_closed'), 'application_closed', 422);
        }
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function assertGroup(array $data): void
    {
        $classId = $data['school_class_id'] ?? null;
        $groupId = $data['academic_group_id'] ?? null;

        if ($classId !== null && $groupId !== null && ! DB::table('class_groups')->where('school_class_id', $classId)->where('academic_group_id', $groupId)->exists()) {
            throw new DomainException(__('messages.group_not_offered'), 'group_not_offered', 422);
        }
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function fields(array $data): array
    {
        return array_intersect_key($data, array_flip(self::APPLICATION_FIELDS));
    }
}
