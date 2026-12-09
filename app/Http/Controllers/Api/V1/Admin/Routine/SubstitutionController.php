<?php

namespace App\Http\Controllers\Api\V1\Admin\Routine;

use App\Http\Controllers\Api\V1\Admin\Academic\CatalogController;
use App\Http\Requests\Routine\SubstitutionRequest;
use App\Http\Resources\Routine\SubstitutionResource;
use App\Services\Routine\SubstitutionService;

class SubstitutionController extends CatalogController
{
    public function __construct(SubstitutionService $service)
    {
        parent::__construct($service);
    }

    protected function resource(): string
    {
        return SubstitutionResource::class;
    }

    protected function formRequest(): string
    {
        return SubstitutionRequest::class;
    }
}
