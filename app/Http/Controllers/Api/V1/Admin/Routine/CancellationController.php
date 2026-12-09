<?php

namespace App\Http\Controllers\Api\V1\Admin\Routine;

use App\Http\Controllers\Api\V1\Admin\Academic\CatalogController;
use App\Http\Requests\Routine\CancellationRequest;
use App\Http\Resources\Routine\CancellationResource;
use App\Services\Routine\CancellationService;

class CancellationController extends CatalogController
{
    public function __construct(CancellationService $service)
    {
        parent::__construct($service);
    }

    protected function resource(): string
    {
        return CancellationResource::class;
    }

    protected function formRequest(): string
    {
        return CancellationRequest::class;
    }
}
