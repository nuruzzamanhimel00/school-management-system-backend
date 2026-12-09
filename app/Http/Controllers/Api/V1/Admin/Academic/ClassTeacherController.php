<?php

namespace App\Http\Controllers\Api\V1\Admin\Academic;

use App\Http\Requests\Academic\ClassTeacherRequest;
use App\Http\Resources\Academic\ClassTeacherResource;
use App\Services\Academic\ClassTeacherService;

class ClassTeacherController extends CatalogController
{
    public function __construct(ClassTeacherService $service)
    {
        parent::__construct($service);
    }

    protected function resource(): string
    {
        return ClassTeacherResource::class;
    }

    protected function formRequest(): string
    {
        return ClassTeacherRequest::class;
    }
}
