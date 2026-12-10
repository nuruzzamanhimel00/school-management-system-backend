<?php

namespace App\Http\Resources\Website;

use App\Models\AdmissionCircular;
use App\Models\SchoolClass;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin AdmissionCircular
 */
class AdmissionCircularResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'academic_session_id' => $this->academic_session_id,
            'academic_session' => ['id' => $this->academicSession->id, 'name' => $this->academicSession->name],
            'title' => $this->title,
            'title_bn' => $this->title_bn,
            'description' => $this->description,
            'description_bn' => $this->description_bn,
            'start_date' => $this->start_date->toDateString(),
            'end_date' => $this->end_date->toDateString(),
            'is_active' => $this->is_active,
            'is_open' => $this->isOpen(),
            'classes' => $this->classes->map(fn (SchoolClass $class): array => [
                'school_class_id' => $class->id,
                'name' => $class->name,
                'name_bn' => $class->name_bn,
                'seats' => self::seats($class),
            ])->values()->all(),
        ];
    }

    public static function seats(SchoolClass $class): ?int
    {
        $seats = $class->getRelationValue('pivot')?->getAttribute('seats');

        return $seats !== null ? (int) $seats : null;
    }
}
