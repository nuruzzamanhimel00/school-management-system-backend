<?php

namespace App\Http\Controllers\Api\V1\Admin\Academic;

use App\Http\Requests\Academic\DepartmentRequest;
use App\Http\Resources\Academic\DepartmentResource;
use App\Services\Academic\DepartmentService;

class DepartmentController extends CatalogController
{
    public function __construct(DepartmentService $service)
    {
        parent::__construct($service);
    }

    protected function resource(): string
    {
        return DepartmentResource::class;
    }

    protected function formRequest(): string
    {
        return DepartmentRequest::class;
    }
}
