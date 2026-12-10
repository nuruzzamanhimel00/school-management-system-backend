<?php

namespace App\Http\Controllers\Api\V1\Admin\Fees;

use App\Http\Controllers\Api\V1\Admin\Academic\CatalogController;
use App\Http\Requests\Fees\FeeStructureRequest;
use App\Http\Resources\Fees\FeeStructureResource;
use App\Services\Fees\FeeStructureService;

class FeeStructureController extends CatalogController
{
    public function __construct(FeeStructureService $service)
    {
        parent::__construct($service);
    }

    protected function resource(): string
    {
        return FeeStructureResource::class;
    }

    protected function formRequest(): string
    {
        return FeeStructureRequest::class;
    }
}
