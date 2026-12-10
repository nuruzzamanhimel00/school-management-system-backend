<?php

namespace App\Http\Requests\Students;

/**
 * Offline admission in one step: the admission form plus where to place the student.
 */
class AdmitStudentRequest extends AdmissionApplicationRequest
{
    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return parent::rules() + PlacementRules::rules();
    }
}
