<?php

namespace App\Services\Certificates;

use App\Enums\EmploymentStatus;
use App\Enums\EnrollmentStatus;
use App\Enums\StudentStatus;
use App\Models\AcademicSession;
use App\Models\Student;
use App\Models\StudentEnrollment;
use App\Models\Teacher;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Storage;

/**
 * The data printed on student and teacher ID cards.
 */
class IdCardService
{
    private const ENROLLMENT = ['schoolClass', 'section', 'academicSession'];

    /**
     * Cards of the active students of a section (current session), in roll order.
     *
     * @return list<array<string, mixed>>
     */
    public function section(int $sectionId): array
    {
        $session = AcademicSession::current();

        if ($session === null) {
            return [];
        }

        return array_values(StudentEnrollment::query()
            ->with([...self::ENROLLMENT, 'student'])
            ->where('academic_session_id', $session->id)->where('section_id', $sectionId)->where('status', EnrollmentStatus::Active)
            ->whereHas('student', fn (Builder $q) => $q->whereNull('deleted_at')->where('status', StudentStatus::Active))
            ->orderBy('roll_no')->orderBy('id')->get()
            ->map(fn (StudentEnrollment $e): array => $this->studentCard($e->student, $e))
            ->all());
    }

    /**
     * @return array<string, mixed>
     */
    public function student(Student $student): array
    {
        $enrollment = $student->currentEnrollment() ?? $student->enrollments()->first();
        $enrollment?->load(self::ENROLLMENT);

        return $this->studentCard($student, $enrollment);
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function teachers(?int $teacherId): array
    {
        $query = Teacher::query()->with('user');

        if ($teacherId !== null) {
            $query->whereKey($teacherId);
        } else {
            $query->whereIn('employment_status', [EmploymentStatus::Active, EmploymentStatus::OnLeave]);
        }

        return array_values($query->orderBy('employee_id')->limit(500)->get()->map(fn (Teacher $t): array => $this->teacher($t))->all());
    }

    /**
     * @return array<string, mixed>
     */
    public function teacher(Teacher $teacher): array
    {
        return [
            'id' => $teacher->id,
            'name' => $teacher->user->name,
            'name_bn' => $teacher->name_bn,
            'id_no' => $teacher->employee_id,
            'class' => null,
            'section' => null,
            'roll_no' => null,
            'session' => null,
            'designation' => $teacher->designation,
            'blood_group' => $teacher->blood_group,
            'phone' => $teacher->phone,
            'photo_url' => $this->photo($teacher->photo_path),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function studentCard(Student $student, ?StudentEnrollment $enrollment): array
    {
        $class = $enrollment?->schoolClass;

        return [
            'id' => $student->id,
            'name' => $student->name,
            'name_bn' => $student->name_bn,
            'id_no' => $student->student_uid,
            'class' => $class === null ? null : ['id' => $class->id, 'name' => $class->name, 'name_bn' => $class->name_bn],
            'section' => $enrollment === null ? null : ['id' => $enrollment->section->id, 'name' => $enrollment->section->name],
            'roll_no' => $enrollment?->roll_no,
            'session' => $enrollment === null ? null : ['id' => $enrollment->academicSession->id, 'name' => $enrollment->academicSession->name],
            'designation' => null,
            'blood_group' => $student->blood_group,
            'phone' => $student->emergency_contact_phone,
            'photo_url' => $this->photo($student->photo_path),
        ];
    }

    private function photo(?string $path): ?string
    {
        return $path === null ? null : Storage::disk('public')->url($path);
    }
}
