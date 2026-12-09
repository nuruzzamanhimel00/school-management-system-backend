<?php

namespace App\Http\Resources\Academic;

use App\Models\Department;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Department
 */
class DepartmentResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'name_bn' => $this->name_bn,
            'code' => $this->code,
            'description' => $this->description,
            'is_active' => $this->is_active,
            'teachers_count' => $this->whenCounted('teachers'),
        ];
    }
}
