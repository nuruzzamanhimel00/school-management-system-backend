<?php

namespace App\Http\Controllers\Api\V1\Admin\Academic;

use App\Http\Requests\Academic\ClassroomRequest;
use App\Http\Resources\Academic\ClassroomResource;
use App\Services\Academic\ClassroomService;

class ClassroomController extends CatalogController
{
    public function __construct(ClassroomService $service)
    {
        parent::__construct($service);
    }

    protected function resource(): string
    {
        return ClassroomResource::class;
    }

    protected function formRequest(): string
    {
        return ClassroomRequest::class;
    }
}
