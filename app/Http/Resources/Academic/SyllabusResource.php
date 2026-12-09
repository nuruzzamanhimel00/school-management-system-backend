<?php

namespace App\Http\Resources\Academic;

use App\Http\Resources\DocumentResource;
use App\Models\Syllabus;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Syllabus
 */
class SyllabusResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'academic_session_id' => $this->academic_session_id,
            'school_class_id' => $this->school_class_id,
            'subject_id' => $this->subject_id,
            'title' => $this->title,
            'description' => $this->description,
            'nctb_reference' => $this->nctb_reference,
            'session' => $this->whenLoaded('session', fn () => ['id' => $this->session->id, 'name' => $this->session->name]),
            'class' => $this->whenLoaded('schoolClass', fn () => ['id' => $this->schoolClass->id, 'name' => $this->schoolClass->name, 'name_bn' => $this->schoolClass->name_bn]),
            'subject' => $this->whenLoaded('subject', fn () => ['id' => $this->subject->id, 'name' => $this->subject->name, 'name_bn' => $this->subject->name_bn, 'code' => $this->subject->code]),
            'documents' => DocumentResource::collection($this->whenLoaded('documents')),
        ];
    }
}
