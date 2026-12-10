<?php

namespace App\Http\Resources\Guardians;

use App\Http\Resources\Academic\SectionBrief;
use App\Http\Resources\Students\StudentResource;
use App\Models\Guardian;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\Storage;

/**
 * @mixin Guardian
 */
class GuardianResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'user_id' => $this->user_id,
            'name' => $this->name,
            'name_bn' => $this->name_bn,
            'phone' => $this->phone,
            'email' => $this->email,
            'nid' => $this->nid,
            'occupation' => $this->occupation,
            'address' => $this->address,
            'emergency_contact' => $this->emergency_contact,
            'photo_url' => $this->photo_path !== null ? Storage::disk('public')->url($this->photo_path) : null,
            'has_account' => $this->user_id !== null,
            'account_status' => $this->whenLoaded('user', fn () => $this->user?->status->value),
            'students_count' => $this->whenCounted('students'),
            'students' => $this->whenLoaded('students', fn () => $this->students->map(function ($student): array {
                $enrollment = $student->enrollments->first();

                return StudentResource::brief($student) + [
                    'relation' => $student->pivot->relation,
                    'is_primary' => (bool) $student->pivot->is_primary,
                    'can_receive_email' => (bool) $student->pivot->can_receive_email,
                    'status' => $student->status->value,
                    'section' => $enrollment && $enrollment->relationLoaded('section') ? SectionBrief::make($enrollment->section) : null,
                    'roll_no' => $enrollment?->roll_no,
                ];
            })->values()->all()),
        ];
    }
}
