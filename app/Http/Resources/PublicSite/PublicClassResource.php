<?php

namespace App\Http\Resources\PublicSite;

use App\Models\AcademicGroup;
use App\Models\ClassSubject;
use App\Models\SchoolClass;
use App\Models\Subject;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin SchoolClass
 */
class PublicClassResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $ref = fn (AcademicGroup|Subject $row): array => ['id' => $row->id, 'name' => $row->name, 'name_bn' => $row->name_bn];

        return [
            'id' => $this->id,
            'name' => $this->name,
            'name_bn' => $this->name_bn,
            'stage' => $this->stage->value,
            'groups' => $this->groups->map($ref)->values()->all(),
            'subjects' => $this->classSubjects->map(fn (ClassSubject $row): Subject => $row->subject)
                ->filter(fn (Subject $subject): bool => $subject->is_active)->unique('id')->map($ref)->values()->all(),
        ];
    }
}
