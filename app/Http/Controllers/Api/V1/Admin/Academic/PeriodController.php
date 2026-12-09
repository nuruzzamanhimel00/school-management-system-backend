<?php

namespace App\Http\Controllers\Api\V1\Admin\Academic;

use App\Http\Requests\Academic\PeriodRequest;
use App\Http\Resources\Academic\PeriodResource;
use App\Services\Academic\PeriodService;

class PeriodController extends CatalogController
{
    public function __construct(PeriodService $service)
    {
        parent::__construct($service);
    }

    protected function resource(): string
    {
        return PeriodResource::class;
    }

    protected function formRequest(): string
    {
        return PeriodRequest::class;
    }
}
