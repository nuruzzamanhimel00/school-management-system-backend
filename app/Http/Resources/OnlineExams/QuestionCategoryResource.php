<?php

namespace App\Http\Resources\OnlineExams;

use App\Http\Resources\Learning\Brief;
use App\Models\QuestionCategory;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin QuestionCategory
 */
class QuestionCategoryResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        /** @var QuestionCategory $category */
        $category = $this->resource;
        $user = $request->user();

        return [
            'id' => $category->id,
            'name' => $category->name,
            'subject' => $category->subject === null ? null : Brief::of($category->subject),
            'class' => $category->schoolClass === null ? null : Brief::of($category->schoolClass),
            'questions_count' => (int) $category->getAttribute('questions_count'),
            'can_edit' => $request->routeIs('api.v1.teacher.*')
                ? $category->created_by === $user?->id
                : (bool) $user?->can('online_exams.questions.update'),
        ];
    }
}
