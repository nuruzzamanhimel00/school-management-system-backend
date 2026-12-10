<?php

namespace App\Services\Learning;

use App\Enums\EnrollmentStatus;
use App\Models\Student;
use App\Models\StudentEnrollment;

/**
 * The enrollment that decides what a student (or their guardian) can see.
 */
class Learner
{
    public function enrollment(Student $student): ?StudentEnrollment
    {
        $enrollment = $student->currentEnrollment();

        return $enrollment?->status === EnrollmentStatus::Active ? $enrollment : null;
    }
}
