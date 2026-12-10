<?php

namespace App\Services\Students;

use App\Enums\EnrollmentStatus;
use App\Exceptions\DomainException;
use App\Models\ClassSubject;
use App\Models\EnrollmentSubject;
use App\Models\Section;
use App\Models\Student;
use App\Models\StudentEnrollment;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Rules for placing a student in a class/section for a session: capacity, roll numbers and subjects.
 */
class EnrollmentService
{
    /**
     * @throws DomainException
     */
    public function assertPlacement(Section $section, int $classId, ?int $groupId): void
    {
        if ($section->school_class_id !== $classId) {
            throw new DomainException(__('messages.section_class_mismatch'), 'section_class_mismatch', 422);
        }

        if ($groupId !== null && ! DB::table('class_groups')->where('school_class_id', $classId)->where('academic_group_id', $groupId)->exists()) {
            throw new DomainException(__('messages.group_not_offered'), 'group_not_offered', 422);
        }
    }

    /**
     * @throws DomainException
     */
    public function assertCapacity(Section $section, int $sessionId, int $incoming = 1): void
    {
        if ($section->capacity === null) {
            return;
        }

        $taken = StudentEnrollment::query()
            ->where('academic_session_id', $sessionId)->where('section_id', $section->id)
            ->where('status', EnrollmentStatus::Active->value)->count();

        if ($taken + $incoming > $section->capacity) {
            throw new DomainException(__('messages.section_full'), 'section_full', 422);
        }
    }

    /**
     * Next free roll number of the section. Runs inside the caller's transaction; the section row is locked so
     * two simultaneous admissions cannot take the same number.
     */
    public function nextRoll(int $sessionId, int $sectionId): int
    {
        Section::query()->whereKey($sectionId)->lockForUpdate()->first();

        return ((int) StudentEnrollment::query()->where('academic_session_id', $sessionId)->where('section_id', $sectionId)->max('roll_no')) + 1;
    }

    /**
     * @param  list<int>  $optionalSubjectIds
     *
     * @throws DomainException
     */
    public function enroll(
        Student $student,
        int $sessionId,
        Section $section,
        ?int $groupId,
        ?int $shiftId,
        ?int $roll,
        ?int $promotedFromEnrollmentId = null,
        array $optionalSubjectIds = [],
        ?int $fourthSubjectId = null,
    ): StudentEnrollment {
        if ($roll !== null && $this->rollTaken($sessionId, $section->id, $roll)) {
            throw new DomainException(__('messages.roll_taken'), 'roll_taken', 422);
        }

        $enrollment = StudentEnrollment::query()->create([
            'student_id' => $student->id,
            'academic_session_id' => $sessionId,
            'school_class_id' => $section->school_class_id,
            'section_id' => $section->id,
            'academic_group_id' => $groupId,
            'shift_id' => $shiftId ?? $section->shift_id,
            'roll_no' => $roll ?? $this->nextRoll($sessionId, $section->id),
            'status' => EnrollmentStatus::Active,
            'promoted_from_enrollment_id' => $promotedFromEnrollmentId,
        ]);

        $this->syncSubjects($enrollment, $optionalSubjectIds, $fourthSubjectId);

        return $enrollment;
    }

    public function rollTaken(int $sessionId, int $sectionId, int $roll, ?int $exceptEnrollmentId = null): bool
    {
        return StudentEnrollment::query()
            ->where('academic_session_id', $sessionId)->where('section_id', $sectionId)->where('roll_no', $roll)
            ->when($exceptEnrollmentId, fn ($q, int $id) => $q->whereKeyNot($id))
            ->exists();
    }

    /**
     * Compulsory subjects of the class/group are always assigned; the given optional ones are added.
     *
     * @param  list<int>  $optionalSubjectIds
     *
     * @throws DomainException
     */
    public function syncSubjects(StudentEnrollment $enrollment, array $optionalSubjectIds, ?int $fourthSubjectId = null): void
    {
        $offered = $this->offered($enrollment->school_class_id, $enrollment->academic_group_id);
        $compulsory = $offered->where('is_optional', false)->pluck('subject_id')->all();
        $optional = $offered->where('is_optional', true)->pluck('subject_id')->all();

        if (array_diff($optionalSubjectIds, $optional) !== []) {
            throw new DomainException(__('messages.optional_subject_invalid'), 'optional_subject_invalid', 422);
        }

        if ($fourthSubjectId !== null && ! in_array($fourthSubjectId, $optionalSubjectIds, true)) {
            throw new DomainException(__('messages.fourth_subject_invalid'), 'fourth_subject_invalid', 422);
        }

        $enrollment->subjects()->delete();

        foreach (array_unique($compulsory) as $subjectId) {
            EnrollmentSubject::query()->create(['student_enrollment_id' => $enrollment->id, 'subject_id' => $subjectId, 'is_optional' => false, 'is_fourth_subject' => false]);
        }

        foreach (array_values(array_unique($optionalSubjectIds)) as $subjectId) {
            EnrollmentSubject::query()->create(['student_enrollment_id' => $enrollment->id, 'subject_id' => $subjectId, 'is_optional' => true, 'is_fourth_subject' => $subjectId === $fourthSubjectId]);
        }
    }

    /**
     * Active class subjects offered to a class and (optionally) a group.
     *
     * @return Collection<int, ClassSubject>
     */
    public function offered(int $classId, ?int $groupId): Collection
    {
        return ClassSubject::query()
            ->where('school_class_id', $classId)->where('is_active', true)
            ->where(fn ($q) => $q->whereNull('academic_group_id')->when($groupId, fn ($inner) => $inner->orWhere('academic_group_id', $groupId)))
            ->orderBy('sort_order')->get();
    }
}
