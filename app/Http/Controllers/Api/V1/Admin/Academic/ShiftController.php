<?php

namespace App\Http\Controllers\Api\V1\Admin\Academic;

use App\Http\Requests\Academic\ShiftRequest;
use App\Http\Resources\Academic\ShiftResource;
use App\Services\Academic\ShiftService;

class ShiftController extends CatalogController
{
    public function __construct(ShiftService $service)
    {
        parent::__construct($service);
    }

    protected function resource(): string
    {
        return ShiftResource::class;
    }

    protected function formRequest(): string
    {
        return ShiftRequest::class;
    }
}
