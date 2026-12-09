<?php

namespace App\Http\Resources\Academic;

use App\Models\SchoolClass;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin SchoolClass
 */
class SchoolClassResource extends JsonResource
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
            'level' => $this->level,
            'stage' => $this->stage->value,
            'sort_order' => $this->sort_order,
            'is_active' => $this->is_active,
            'sections_count' => $this->whenCounted('sections'),
            'groups' => $this->whenLoaded('groups', fn () => $this->groups->map(fn ($group) => ['id' => $group->id, 'name' => $group->name, 'name_bn' => $group->name_bn])->values()),
        ];
    }
}
