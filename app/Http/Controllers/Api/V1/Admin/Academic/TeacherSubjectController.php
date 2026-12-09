<?php

namespace App\Http\Controllers\Api\V1\Admin\Academic;

use App\Http\Requests\Academic\TeacherSubjectRequest;
use App\Http\Resources\Academic\TeacherSubjectResource;
use App\Services\Academic\TeacherSubjectService;

class TeacherSubjectController extends CatalogController
{
    public function __construct(TeacherSubjectService $service)
    {
        parent::__construct($service);
    }

    protected function resource(): string
    {
        return TeacherSubjectResource::class;
    }

    protected function formRequest(): string
    {
        return TeacherSubjectRequest::class;
    }
}
