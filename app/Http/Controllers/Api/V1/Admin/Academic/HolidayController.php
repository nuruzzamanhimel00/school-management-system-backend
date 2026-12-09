<?php

namespace App\Http\Controllers\Api\V1\Admin\Academic;

use App\Http\Requests\Academic\HolidayRequest;
use App\Http\Resources\Academic\HolidayResource;
use App\Services\Academic\HolidayService;

class HolidayController extends CatalogController
{
    public function __construct(HolidayService $service)
    {
        parent::__construct($service);
    }

    protected function resource(): string
    {
        return HolidayResource::class;
    }

    protected function formRequest(): string
    {
        return HolidayRequest::class;
    }
}
