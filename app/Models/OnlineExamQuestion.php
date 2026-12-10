<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $online_exam_id
 * @property int $question_id
 * @property string $marks
 * @property int $sort_order
 * @property-read Question $question
 */
#[Fillable(['online_exam_id', 'question_id', 'marks', 'sort_order'])]
class OnlineExamQuestion extends Model
{
    public $timestamps = false;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['marks' => 'decimal:2', 'sort_order' => 'integer'];
    }

    /**
     * @return BelongsTo<Question, $this>
     */
    public function question(): BelongsTo
    {
        return $this->belongsTo(Question::class)->withTrashed();
    }
}
