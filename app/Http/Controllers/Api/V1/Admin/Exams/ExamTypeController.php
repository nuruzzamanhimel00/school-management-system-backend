<?php

namespace App\Http\Controllers\Api\V1\Admin\Exams;

use App\Http\Controllers\Api\V1\Admin\Academic\CatalogController;
use App\Http\Requests\Exams\ExamTypeRequest;
use App\Http\Resources\Exams\ExamTypeResource;
use App\Services\Exams\ExamTypeService;

class ExamTypeController extends CatalogController
{
    public function __construct(ExamTypeService $service)
    {
        parent::__construct($service);
    }

    protected function resource(): string
    {
        return ExamTypeResource::class;
    }

    protected function formRequest(): string
    {
        return ExamTypeRequest::class;
    }
}
