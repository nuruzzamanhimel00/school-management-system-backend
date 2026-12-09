<?php

namespace App\Models;

use App\Enums\CalendarEventType;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $academic_session_id
 * @property string $title
 * @property string|null $title_bn
 * @property CalendarEventType $type
 * @property Carbon $start_date
 * @property Carbon|null $end_date
 * @property string|null $description
 * @property int|null $created_by
 */
#[Fillable(['academic_session_id', 'title', 'title_bn', 'type', 'start_date', 'end_date', 'description', 'created_by'])]
class CalendarEvent extends Model
{
    protected $table = 'academic_calendar_events';

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['start_date' => 'date', 'end_date' => 'date', 'type' => CalendarEventType::class];
    }
}
