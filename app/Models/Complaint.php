<?php

namespace App\Models;

use App\Enums\ComplaintCategory;
use App\Enums\ComplaintStatus;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $user_id
 * @property int|null $student_id
 * @property ComplaintCategory $category
 * @property string $subject
 * @property string $body
 * @property ComplaintStatus $status
 * @property string|null $response
 * @property int|null $responded_by
 * @property Carbon|null $responded_at
 * @property Carbon|null $created_at
 * @property-read User $user
 * @property-read Student|null $student
 * @property-read User|null $responder
 */
#[Fillable(['user_id', 'student_id', 'category', 'subject', 'body', 'status', 'response', 'responded_by', 'responded_at'])]
class Complaint extends Model
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['category' => ComplaintCategory::class, 'status' => ComplaintStatus::class, 'responded_at' => 'datetime'];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class)->withTrashed();
    }

    /**
     * @return BelongsTo<Student, $this>
     */
    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class)->withTrashed();
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function responder(): BelongsTo
    {
        return $this->belongsTo(User::class, 'responded_by')->withTrashed();
    }
}
