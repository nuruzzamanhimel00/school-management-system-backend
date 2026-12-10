<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property int $attempt_id
 * @property int $question_id
 * @property int|null $question_option_id
 * @property string|null $answer_text
 * @property bool|null $is_correct
 * @property string|null $marks_awarded
 * @property int|null $graded_by
 */
#[Fillable(['attempt_id', 'question_id', 'question_option_id', 'answer_text', 'is_correct', 'marks_awarded', 'graded_by'])]
class OnlineExamAnswer extends Model
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['is_correct' => 'boolean', 'marks_awarded' => 'decimal:2', 'question_option_id' => 'integer'];
    }
}
