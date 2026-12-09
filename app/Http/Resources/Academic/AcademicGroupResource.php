<?php

namespace App\Http\Resources\Academic;

use App\Models\AcademicGroup;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin AcademicGroup
 */
class AcademicGroupResource extends JsonResource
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
            'is_active' => $this->is_active,
        ];
    }
}
