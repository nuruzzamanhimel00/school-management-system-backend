<?php

namespace App\Http\Resources\PublicSite;

use App\Models\Teacher;
use App\Services\Website\PublicImages;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Only what a school prints about its staff: no phone, e-mail, address or ID numbers.
 *
 * @mixin Teacher
 */
class PublicTeacherResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'name' => $this->user->name,
            'name_bn' => $this->name_bn,
            'designation' => $this->designation,
            'department' => $this->department !== null
                ? ['id' => $this->department->id, 'name' => $this->department->name, 'name_bn' => $this->department->name_bn]
                : null,
            'photo_url' => PublicImages::url($this->photo_path),
        ];
    }
}
