<?php

namespace App\Http\Controllers\Api\V1\Admin\Fees;

use App\Http\Controllers\Api\V1\Admin\Academic\CatalogController;
use App\Http\Requests\Fees\StudentDiscountRequest;
use App\Http\Resources\Fees\StudentDiscountResource;
use App\Services\Fees\StudentDiscountService;

class StudentDiscountController extends CatalogController
{
    public function __construct(StudentDiscountService $service)
    {
        parent::__construct($service);
    }

    protected function resource(): string
    {
        return StudentDiscountResource::class;
    }

    protected function formRequest(): string
    {
        return StudentDiscountRequest::class;
    }
}
