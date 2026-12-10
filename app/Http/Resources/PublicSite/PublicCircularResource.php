<?php

namespace App\Http\Resources\PublicSite;

use App\Http\Resources\Website\AdmissionCircularResource;
use App\Models\AdmissionCircular;
use App\Models\SchoolClass;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin AdmissionCircular
 */
class PublicCircularResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'title' => $this->title,
            'title_bn' => $this->title_bn,
            'description' => $this->description,
            'description_bn' => $this->description_bn,
            'academic_session' => ['id' => $this->academicSession->id, 'name' => $this->academicSession->name],
            'start_date' => $this->start_date->toDateString(),
            'end_date' => $this->end_date->toDateString(),
            'is_open' => $this->isOpen(),
            'classes' => $this->classes->map(fn (SchoolClass $class): array => [
                'id' => $class->id,
                'name' => $class->name,
                'name_bn' => $class->name_bn,
                'seats' => AdmissionCircularResource::seats($class),
            ])->values()->all(),
        ];
    }
}
