<?php

namespace App\Http\Controllers\Api\V1\Admin\Academic;

use App\Http\Requests\Academic\ClassSubjectRequest;
use App\Http\Resources\Academic\ClassSubjectResource;
use App\Services\Academic\ClassSubjectService;

class ClassSubjectController extends CatalogController
{
    public function __construct(ClassSubjectService $service)
    {
        parent::__construct($service);
    }

    protected function resource(): string
    {
        return ClassSubjectResource::class;
    }

    protected function formRequest(): string
    {
        return ClassSubjectRequest::class;
    }
}
