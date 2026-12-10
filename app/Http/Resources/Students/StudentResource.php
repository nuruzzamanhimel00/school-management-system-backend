<?php

namespace App\Http\Resources\Students;

use App\Http\Resources\Academic\SectionBrief;
use App\Http\Resources\DocumentResource;
use App\Models\AcademicSession;
use App\Models\Student;
use App\Models\StudentEnrollment;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\Storage;

/**
 * @mixin Student
 */
class StudentResource extends JsonResource
{
    /**
     * Compact form for lists inside other resources.
     *
     * @return array<string, mixed>
     */
    public static function brief(Student $student): array
    {
        return [
            'id' => $student->id,
            'name' => $student->name,
            'name_bn' => $student->name_bn,
            'student_uid' => $student->student_uid,
            'photo_url' => $student->photo_path !== null ? Storage::disk('public')->url($student->photo_path) : null,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function enrollment(StudentEnrollment $enrollment): array
    {
        return [
            'id' => $enrollment->id,
            'academic_session_id' => $enrollment->academic_session_id,
            'session' => $enrollment->relationLoaded('academicSession') ? ['id' => $enrollment->academicSession->id, 'name' => $enrollment->academicSession->name] : null,
            'school_class_id' => $enrollment->school_class_id,
            'section_id' => $enrollment->section_id,
            'section' => $enrollment->relationLoaded('section') ? SectionBrief::make($enrollment->section) : null,
            'academic_group_id' => $enrollment->academic_group_id,
            'group' => $enrollment->relationLoaded('group') && $enrollment->group ? ['id' => $enrollment->group->id, 'name' => $enrollment->group->name, 'name_bn' => $enrollment->group->name_bn] : null,
            'shift_id' => $enrollment->shift_id,
            'roll_no' => $enrollment->roll_no,
            'status' => $enrollment->status->value,
            'subjects' => $enrollment->relationLoaded('subjects') ? $enrollment->subjects->map(fn ($s): array => [
                'subject_id' => $s->subject_id,
                'name' => $s->subject->name,
                'name_bn' => $s->subject->name_bn,
                'code' => $s->subject->code,
                'is_optional' => $s->is_optional,
                'is_fourth_subject' => $s->is_fourth_subject,
            ])->values()->all() : null,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $enrollments = $this->relationLoaded('enrollments') ? $this->enrollments : collect();
        $currentId = AcademicSession::current()?->id;
        $current = $enrollments->firstWhere('academic_session_id', $currentId) ?? $enrollments->first();

        return [
            'id' => $this->id,
            'user_id' => $this->user_id,
            'admission_no' => $this->admission_no,
            'student_uid' => $this->student_uid,
            'registration_no' => $this->registration_no,
            'name' => $this->name,
            'name_bn' => $this->name_bn,
            'email' => $this->whenLoaded('user', fn () => $this->user?->email),
            'account_status' => $this->whenLoaded('user', fn () => $this->user?->status->value),
            'date_of_birth' => $this->date_of_birth->toDateString(),
            'gender' => $this->gender->value,
            'blood_group' => $this->blood_group,
            'religion' => $this->religion,
            'birth_registration_no' => $this->birth_registration_no,
            'nationality' => $this->nationality,
            'photo_url' => $this->photo_path !== null ? Storage::disk('public')->url($this->photo_path) : null,
            'father_name' => $this->father_name,
            'father_phone' => $this->father_phone,
            'mother_name' => $this->mother_name,
            'mother_phone' => $this->mother_phone,
            'present_address' => $this->present_address,
            'permanent_address' => $this->permanent_address,
            'emergency_contact_name' => $this->emergency_contact_name,
            'emergency_contact_phone' => $this->emergency_contact_phone,
            'previous_school' => $this->previous_school,
            'previous_class' => $this->previous_class,
            'previous_result' => $this->previous_result,
            'admission_date' => $this->admission_date->toDateString(),
            'status' => $this->status->value,
            'enrollment' => $current ? self::enrollment($current) : null,
            'enrollments' => $this->whenLoaded('enrollments', fn () => $enrollments->map(fn (StudentEnrollment $e): array => self::enrollment($e))->values()->all()),
            'guardians' => $this->whenLoaded('guardians', fn () => $this->guardians->map(fn ($g): array => [
                'id' => $g->id,
                'name' => $g->name,
                'name_bn' => $g->name_bn,
                'phone' => $g->phone,
                'email' => $g->email,
                'relation' => $g->pivot->relation,
                'is_primary' => (bool) $g->pivot->is_primary,
                'can_receive_email' => (bool) $g->pivot->can_receive_email,
                'has_account' => $g->user_id !== null,
            ])->values()->all()),
            'transfers' => $this->whenLoaded('transfers', fn () => $this->transfers->map(fn ($t): array => [
                'id' => $t->id,
                'type' => $t->type->value,
                'transfer_date' => $t->transfer_date->toDateString(),
                'from_section' => $t->fromSection ? SectionBrief::make($t->fromSection) : null,
                'to_section' => $t->toSection ? SectionBrief::make($t->toSection) : null,
                'destination_school' => $t->destination_school,
                'reason' => $t->reason,
            ])->values()->all()),
            'documents' => DocumentResource::collection($this->whenLoaded('documents')),
        ];
    }
}
