<?php

namespace App\Http\Controllers\Api\V1\Admin\Fees;

use App\Http\Controllers\Api\V1\Admin\Academic\CatalogController;
use App\Http\Requests\Fees\FeeTypeRequest;
use App\Http\Resources\Fees\FeeTypeResource;
use App\Services\Fees\FeeTypeService;

class FeeTypeController extends CatalogController
{
    public function __construct(FeeTypeService $service)
    {
        parent::__construct($service);
    }

    protected function resource(): string
    {
        return FeeTypeResource::class;
    }

    protected function formRequest(): string
    {
        return FeeTypeRequest::class;
    }
}
