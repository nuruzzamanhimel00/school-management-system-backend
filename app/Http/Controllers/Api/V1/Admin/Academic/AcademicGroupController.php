<?php

namespace App\Http\Controllers\Api\V1\Admin\Academic;

use App\Http\Requests\Academic\AcademicGroupRequest;
use App\Http\Resources\Academic\AcademicGroupResource;
use App\Services\Academic\AcademicGroupService;

class AcademicGroupController extends CatalogController
{
    public function __construct(AcademicGroupService $service)
    {
        parent::__construct($service);
    }

    protected function resource(): string
    {
        return AcademicGroupResource::class;
    }

    protected function formRequest(): string
    {
        return AcademicGroupRequest::class;
    }
}
