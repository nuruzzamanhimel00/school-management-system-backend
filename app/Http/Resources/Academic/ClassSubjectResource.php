<?php

namespace App\Http\Resources\Academic;

use App\Models\ClassSubject;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin ClassSubject
 */
class ClassSubjectResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'school_class_id' => $this->school_class_id,
            'subject_id' => $this->subject_id,
            'academic_group_id' => $this->academic_group_id,
            'is_optional' => $this->is_optional,
            'full_marks' => $this->full_marks,
            'pass_marks' => $this->pass_marks,
            'sort_order' => $this->sort_order,
            'is_active' => $this->is_active,
            'subject' => $this->whenLoaded('subject', fn () => ['id' => $this->subject->id, 'name' => $this->subject->name, 'name_bn' => $this->subject->name_bn, 'code' => $this->subject->code, 'type' => $this->subject->type->value]),
            'group' => $this->whenLoaded('group', fn () => $this->group ? ['id' => $this->group->id, 'name' => $this->group->name, 'name_bn' => $this->group->name_bn] : null),
            'class' => $this->whenLoaded('schoolClass', fn () => ['id' => $this->schoolClass->id, 'name' => $this->schoolClass->name, 'name_bn' => $this->schoolClass->name_bn]),
        ];
    }
}
