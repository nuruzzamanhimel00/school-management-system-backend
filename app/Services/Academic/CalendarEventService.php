<?php

namespace App\Services\Academic;

use App\Models\CalendarEvent;
use App\Services\Mail\EmailService;
use App\Services\Notices\RecipientResolver;
use App\Support\ActivityLogger;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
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

    public function __construct(
        ActivityLogger $logger,
        private readonly EmailService $emails,
        private readonly RecipientResolver $recipients,
    ) {
        parent::__construct($logger);
    }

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

    /**
     * Notify every active teacher, student and e-mail-enabled guardian whenever an event is created or updated.
     */
    protected function afterSave(Model $model, array $data): void
    {
        assert($model instanceof CalendarEvent);

        $action = $model->wasRecentlyCreated ? 'created' : 'updated';
        $recipients = $this->recipients->merge(
            $this->recipients->teachers(),
            $this->recipients->guardians(),
            $this->recipients->students(),
        );

        foreach ($recipients as $recipient) {
            $this->emails->queue(
                'calendar_event',
                $recipient['email'],
                $recipient['name'],
                $recipient['locale'],
                [
                    'calendar_event_id' => $model->id,
                    'action' => $action,
                    'title' => $model->title,
                    'title_bn' => $model->title_bn,
                ],
                $model,
                $recipient['user_id'],
            );
        }
    }
}
