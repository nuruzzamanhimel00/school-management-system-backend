<?php

namespace App\Services\Academic;

use App\Models\CalendarEvent;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

class CalendarEventService extends CatalogService
{
    /** @var list<string> */
    protected array $searchable = ['title', 'title_bn'];

    /** @var list<string> */
    protected array $sortable = ['id', 'title', 'start_date'];

    protected string $defaultSort = '-start_date';

    /** @var array<string, string> */
    protected array $filterable = ['type' => 'type', 'academic_session_id' => 'academic_session_id'];

    /** @var list<string> */
    protected array $with = [];

    /** @var list<string> */
    protected array $withCount = [];

    protected function model(): string
    {
        return CalendarEvent::class;
    }

    protected function noun(): string
    {
        return 'calendar event';
    }

    protected function createDefaults(): array
    {
        return ['created_by' => Auth::id()];
    }

    protected function applyExtraFilters(Builder $query, array $filters): void
    {
        if (! empty($filters['from'])) {
            $query->whereDate(DB::raw('COALESCE(end_date, start_date)'), '>=', $filters['from']);
        }

        if (! empty($filters['to'])) {
            $query->whereDate('start_date', '<=', $filters['to']);
        }
    }
}
