<?php

namespace App\Http\Resources\Students;

use App\Http\Resources\DocumentResource;
use App\Models\AdmissionApplication;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin AdmissionApplication
 */
class AdmissionApplicationResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'application_no' => $this->application_no,
            'source' => $this->source->value,
            'status' => $this->status->value,
            'academic_session_id' => $this->academic_session_id,
            'session' => $this->whenLoaded('academicSession', fn () => ['id' => $this->academicSession->id, 'name' => $this->academicSession->name]),
            'school_class_id' => $this->school_class_id,
            'class' => $this->whenLoaded('schoolClass', fn () => ['id' => $this->schoolClass->id, 'name' => $this->schoolClass->name, 'name_bn' => $this->schoolClass->name_bn]),
            'academic_group_id' => $this->academic_group_id,
            'group' => $this->whenLoaded('group', fn () => $this->group ? ['id' => $this->group->id, 'name' => $this->group->name, 'name_bn' => $this->group->name_bn] : null),
            'shift_id' => $this->shift_id,
            'applicant_name' => $this->applicant_name,
            'name_bn' => $this->name_bn,
            'applicant_email' => $this->applicant_email,
            'date_of_birth' => $this->date_of_birth->toDateString(),
            'gender' => $this->gender->value,
            'blood_group' => $this->blood_group,
            'religion' => $this->religion,
            'birth_registration_no' => $this->birth_registration_no,
            'father_name' => $this->father_name,
            'father_phone' => $this->father_phone,
            'mother_name' => $this->mother_name,
            'mother_phone' => $this->mother_phone,
            'guardian_name' => $this->guardian_name,
            'guardian_relation' => $this->guardian_relation,
            'guardian_phone' => $this->guardian_phone,
            'guardian_email' => $this->guardian_email,
            'guardian_nid' => $this->guardian_nid,
            'guardian_occupation' => $this->guardian_occupation,
            'present_address' => $this->present_address,
            'permanent_address' => $this->permanent_address,
            'emergency_contact_name' => $this->emergency_contact_name,
            'emergency_contact_phone' => $this->emergency_contact_phone,
            'previous_school' => $this->previous_school,
            'previous_class' => $this->previous_class,
            'previous_result' => $this->previous_result,
            'review_note' => $this->review_note,
            'reviewed_at' => $this->reviewed_at?->toIso8601String(),
            'student_id' => $this->student_id,
            'student' => $this->whenLoaded('student', fn () => $this->student ? StudentResource::brief($this->student) : null),
            'created_at' => $this->created_at?->toIso8601String(),
            'documents' => DocumentResource::collection($this->whenLoaded('documents')),
        ];
    }
}
