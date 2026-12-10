<?php

namespace App\Services\Notices;

use App\Enums\EmploymentStatus;
use App\Enums\EnrollmentStatus;
use App\Enums\StudentStatus;
use App\Models\AcademicSession;
use App\Models\Guardian;
use App\Models\Student;
use App\Models\StudentEnrollment;
use App\Models\Teacher;
use Illuminate\Database\Eloquent\Builder;

/**
 * Who receives an e-mail: teachers, guardians (who allowed e-mail) and students that have a login, narrowed
 * by class / section / explicit ids. Every method returns unique addresses.
 *
 * @phpstan-type Recipient array{email: string, name: string, locale: string, user_id: int|null}
 */
class RecipientResolver
{
    /**
     * @param  list<int>|null  $ids
     * @return list<Recipient>
     */
    public function teachers(?array $ids = null): array
    {
        $teachers = Teacher::query()->with('user')->where('employment_status', EmploymentStatus::Active->value)
            ->when($ids, fn (Builder $q, array $list) => $q->whereIn('id', $list))->get();

        return $this->unique(array_values($teachers->map(fn (Teacher $t): array => [
            'email' => $t->user->email, 'name' => $t->user->name, 'locale' => $t->user->locale, 'user_id' => $t->user_id,
        ])->all()));
    }

    /**
     * Guardians of active students, optionally of one class/section or of specific students.
     *
     * @param  list<int>|null  $studentIds
     * @return list<Recipient>
     */
    public function guardians(?int $classId = null, ?int $sectionId = null, ?array $studentIds = null): array
    {
        $guardians = Guardian::query()->with('user')->whereNotNull('email')
            ->whereHas('students', function (Builder $students) use ($classId, $sectionId, $studentIds): void {
                $students->where('students.status', StudentStatus::Active->value)
                    ->where('guardian_student.can_receive_email', true)
                    ->when($studentIds, fn (Builder $q, array $ids) => $q->whereIn('students.id', $ids))
                    ->when($classId || $sectionId, fn (Builder $q) => $q->whereIn('students.id', $this->studentIdsIn($classId, $sectionId)));
            })->get();

        return $this->unique(array_values($guardians->map(fn (Guardian $g): array => [
            'email' => (string) $g->email, 'name' => $g->name, 'locale' => $g->user->locale ?? 'en', 'user_id' => $g->user_id,
        ])->all()));
    }

    /**
     * Students that have a login, optionally of one class/section.
     *
     * @return list<Recipient>
     */
    public function students(?int $classId = null, ?int $sectionId = null): array
    {
        $students = Student::query()->with('user')->whereNotNull('user_id')->where('status', StudentStatus::Active->value)
            ->when($classId || $sectionId, fn (Builder $q) => $q->whereIn('id', $this->studentIdsIn($classId, $sectionId)))->get();

        return $this->unique(array_values($students->map(fn (Student $s): array => [
            'email' => $s->user->email, 'name' => $s->name, 'locale' => $s->user->locale, 'user_id' => $s->user_id,
        ])->all()));
    }

    /**
     * @param  list<array{email: string, name: string, locale: string, user_id: int|null}>  $rows
     * @return list<Recipient>
     */
    public function merge(array ...$rows): array
    {
        return $this->unique(array_merge(...$rows));
    }

    /**
     * @return list<int>
     */
    private function studentIdsIn(?int $classId, ?int $sectionId): array
    {
        $session = AcademicSession::current();

        if ($session === null) {
            return [];
        }

        return array_values(StudentEnrollment::query()->where('academic_session_id', $session->id)->where('status', EnrollmentStatus::Active->value)
            ->when($classId, fn (Builder $q, int $id) => $q->where('school_class_id', $id))
            ->when($sectionId, fn (Builder $q, int $id) => $q->where('section_id', $id))
            ->pluck('student_id')->map(fn (mixed $id): int => (int) $id)->all());
    }

    /**
     * @param  list<array{email: string, name: string, locale: string, user_id: int|null}>  $rows
     * @return list<Recipient>
     */
    private function unique(array $rows): array
    {
        $unique = [];

        foreach ($rows as $row) {
            $unique[strtolower($row['email'])] ??= $row;
        }

        return array_values($unique);
    }
}
