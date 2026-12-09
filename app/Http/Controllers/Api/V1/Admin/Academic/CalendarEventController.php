<?php

namespace App\Http\Controllers\Api\V1\Admin\Academic;

use App\Http\Requests\Academic\CalendarEventRequest;
use App\Http\Resources\Academic\CalendarEventResource;
use App\Services\Academic\CalendarEventService;

class CalendarEventController extends CatalogController
{
    public function __construct(CalendarEventService $service)
    {
        parent::__construct($service);
    }

    protected function resource(): string
    {
        return CalendarEventResource::class;
    }

    protected function formRequest(): string
    {
        return CalendarEventRequest::class;
    }
}
