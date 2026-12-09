<?php

namespace App\Models;

use App\Enums\HolidayType;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int|null $academic_session_id
 * @property string $title
 * @property string|null $title_bn
 * @property Carbon $start_date
 * @property Carbon $end_date
 * @property HolidayType $type
 * @property string|null $description
 */
#[Fillable(['academic_session_id', 'title', 'title_bn', 'start_date', 'end_date', 'type', 'description'])]
class Holiday extends Model
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['start_date' => 'date', 'end_date' => 'date', 'type' => HolidayType::class];
    }
}
