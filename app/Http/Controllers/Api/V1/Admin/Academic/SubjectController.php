<?php

namespace App\Http\Controllers\Api\V1\Admin\Academic;

use App\Http\Requests\Academic\SubjectRequest;
use App\Http\Resources\Academic\SubjectResource;
use App\Services\Academic\SubjectService;

class SubjectController extends CatalogController
{
    public function __construct(SubjectService $service)
    {
        parent::__construct($service);
    }

    protected function resource(): string
    {
        return SubjectResource::class;
    }

    protected function formRequest(): string
    {
        return SubjectRequest::class;
    }
}
