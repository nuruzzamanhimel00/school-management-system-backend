<?php

namespace App\Http\Resources\OnlineExams;

use App\Http\Resources\Finance\UserBrief;
use App\Http\Resources\Learning\Brief;
use App\Models\Question;
use App\Models\QuestionOption;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Question
 */
class QuestionResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        /** @var Question $question */
        $question = $this->resource;
        $user = $request->user();

        return [
            'id' => $question->id,
            'category' => $question->category === null ? null : ['id' => $question->category->id, 'name' => $question->category->name],
            'class' => Brief::of($question->schoolClass),
            'subject' => Brief::of($question->subject),
            'type' => $question->type->value,
            'body' => $question->body,
            'marks' => $question->marks,
            'difficulty' => $question->difficulty->value,
            'explanation' => $question->explanation,
            'is_active' => $question->is_active,
            'options' => array_values($question->options
                ->map(fn (QuestionOption $o): array => ['id' => $o->id, 'text' => $o->text, 'is_correct' => $o->is_correct])->all()),
            'created_by' => UserBrief::make($question->creator),
            'in_use' => (bool) $question->getAttribute('used'),
            'can_edit' => $request->routeIs('api.v1.teacher.*')
                ? $question->created_by === $user?->id
                : (bool) $user?->can('online_exams.questions.update'),
        ];
    }
}
