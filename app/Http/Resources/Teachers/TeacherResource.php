<?php

namespace App\Http\Resources\Teachers;

use App\Http\Resources\DocumentResource;
use App\Models\Teacher;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\Storage;

/**
 * @mixin Teacher
 */
class TeacherResource extends JsonResource
{
    /**
     * Compact form used inside assignments, routines and options.
     *
     * @return array{id: int, name: string, name_bn: string|null, employee_id: string}
     */
    public static function brief(Teacher $teacher): array
    {
        return [
            'id' => $teacher->id,
            'name' => $teacher->relationLoaded('user') ? $teacher->user->name : '',
            'name_bn' => $teacher->name_bn,
            'employee_id' => $teacher->employee_id,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'user_id' => $this->user_id,
            'employee_id' => $this->employee_id,
            'name' => $this->user->name,
            'name_bn' => $this->name_bn,
            'email' => $this->user->email,
            'account_status' => $this->user->status->value,
            'phone' => $this->phone,
            'father_name' => $this->father_name,
            'mother_name' => $this->mother_name,
            'date_of_birth' => $this->date_of_birth?->toDateString(),
            'gender' => $this->gender->value,
            'blood_group' => $this->blood_group,
            'religion' => $this->religion,
            'nid' => $this->nid,
            'present_address' => $this->present_address,
            'permanent_address' => $this->permanent_address,
            'photo_url' => $this->photo_path !== null ? Storage::disk('public')->url($this->photo_path) : null,
            'joining_date' => $this->joining_date->toDateString(),
            'designation' => $this->designation,
            'department_id' => $this->department_id,
            'department' => $this->whenLoaded('department', fn () => $this->department ? ['id' => $this->department->id, 'name' => $this->department->name, 'name_bn' => $this->department->name_bn] : null),
            'teacher_type' => $this->teacher_type->value,
            'employment_status' => $this->employment_status->value,
            'qualifications' => $this->whenLoaded('qualifications', fn () => $this->qualifications->map(fn ($q) => [
                'degree' => $q->degree,
                'institution' => $q->institution,
                'board_or_university' => $q->board_or_university,
                'passing_year' => $q->passing_year,
                'result' => $q->result,
            ])->values()),
            'experiences' => $this->whenLoaded('experiences', fn () => $this->experiences->map(fn ($e) => [
                'organization' => $e->organization,
                'designation' => $e->designation,
                'from_date' => $e->from_date->toDateString(),
                'to_date' => $e->to_date?->toDateString(),
                'description' => $e->description,
            ])->values()),
            'documents' => DocumentResource::collection($this->whenLoaded('documents')),
        ];
    }
}
