<?php

namespace App\Http\Resources\OnlineExams;

use App\Http\Resources\Finance\UserBrief;
use App\Http\Resources\Learning\Brief;
use App\Models\OnlineExam;
use App\Models\OnlineExamQuestion;
use App\Models\Section;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Staff view of an online exam; `questions` only in the detail.
 *
 * @mixin OnlineExam
 */
class OnlineExamResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        /** @var OnlineExam $exam */
        $exam = $this->resource;
        $user = $request->user();

        $data = [
            'id' => $exam->id,
            'title' => $exam->title,
            'instructions' => $exam->instructions,
            'class' => Brief::of($exam->schoolClass),
            'subject' => Brief::of($exam->subject),
            'sections' => array_values($exam->sections->map(fn (Section $s): array => ['id' => $s->id, 'name' => $s->name])->all()),
            'academic_session' => ['id' => $exam->academicSession->id, 'name' => $exam->academicSession->name],
            'starts_at' => $exam->starts_at->toIso8601String(),
            'ends_at' => $exam->ends_at->toIso8601String(),
            'duration_minutes' => $exam->duration_minutes,
            'total_marks' => $exam->total_marks,
            'pass_marks' => $exam->pass_marks,
            'randomize_questions' => $exam->randomize_questions,
            'show_result' => $exam->show_result,
            'status' => $exam->status->value,
            'questions_count' => (int) $exam->getAttribute('questions_count'),
            'attempts_count' => (int) $exam->getAttribute('attempts_count'),
            'created_by' => UserBrief::make($exam->creator),
            'can_edit' => $request->routeIs('api.v1.teacher.*')
                ? $exam->created_by === $user?->id
                : (bool) $user?->can('online_exams.exams.update'),
        ];

        if ($exam->relationLoaded('examQuestions')) {
            $data['questions'] = array_values($exam->examQuestions->map(fn (OnlineExamQuestion $q): array => [
                'question_id' => $q->question_id,
                'body' => $q->question->body,
                'type' => $q->question->type->value,
                'marks' => $q->marks,
                'sort_order' => $q->sort_order,
            ])->all());
        }

        return $data;
    }
}
