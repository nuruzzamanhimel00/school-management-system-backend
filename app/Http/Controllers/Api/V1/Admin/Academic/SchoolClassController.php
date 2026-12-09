<?php

namespace App\Http\Controllers\Api\V1\Admin\Academic;

use App\Http\Requests\Academic\SchoolClassRequest;
use App\Http\Resources\Academic\SchoolClassResource;
use App\Services\Academic\SchoolClassService;

class SchoolClassController extends CatalogController
{
    public function __construct(SchoolClassService $service)
    {
        parent::__construct($service);
    }

    protected function resource(): string
    {
        return SchoolClassResource::class;
    }

    protected function formRequest(): string
    {
        return SchoolClassRequest::class;
    }
}
