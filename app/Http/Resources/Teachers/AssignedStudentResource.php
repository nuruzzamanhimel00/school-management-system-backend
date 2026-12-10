<?php

namespace App\Http\Resources\Teachers;

use App\Http\Resources\Academic\SectionBrief;
use App\Models\StudentEnrollment;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\Storage;

/**
 * What a teacher needs to recognise a student: no contact, family or other private details.
 *
 * @mixin StudentEnrollment
 */
class AssignedStudentResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->student_id,
            'name' => $this->student->name,
            'name_bn' => $this->student->name_bn,
            'student_uid' => $this->student->student_uid,
            'roll_no' => $this->roll_no,
            'class' => ['id' => $this->schoolClass->id, 'name' => $this->schoolClass->name, 'name_bn' => $this->schoolClass->name_bn],
            'section' => SectionBrief::make($this->section),
            'photo_url' => $this->student->photo_path !== null ? Storage::disk('public')->url($this->student->photo_path) : null,
        ];
    }
}
