<?php

namespace App\Services\Students;

use App\Models\AdmissionApplication;
use App\Models\Student;
use App\Support\NumberGenerator;

/**
 * Generated identifiers (spec §5: application no., admission no., student ID). Numbers that were typed in
 * by hand or seeded are skipped, soft-deleted records included.
 */
class StudentIdentifiers
{
    public function __construct(private readonly NumberGenerator $numbers) {}

    public function applicationNo(): string
    {
        do {
            $candidate = $this->numbers->format('application', 'APP', (string) now()->year);
        } while (AdmissionApplication::query()->withTrashed()->where('application_no', $candidate)->exists());

        return $candidate;
    }

    public function admissionNo(): string
    {
        do {
            $candidate = $this->numbers->format('admission', 'ADM', (string) now()->year);
        } while (Student::query()->withTrashed()->where('admission_no', $candidate)->exists());

        return $candidate;
    }

    public function studentUid(): string
    {
        do {
            $candidate = $this->numbers->format('student', 'STD', (string) now()->year, 5);
        } while (Student::query()->withTrashed()->where('student_uid', $candidate)->exists());

        return $candidate;
    }
}
