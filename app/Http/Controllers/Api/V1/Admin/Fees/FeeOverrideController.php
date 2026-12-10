<?php

namespace App\Http\Controllers\Api\V1\Admin\Fees;

use App\Http\Controllers\Api\V1\Admin\Academic\CatalogController;
use App\Http\Requests\Fees\FeeOverrideRequest;
use App\Http\Resources\Fees\FeeOverrideResource;
use App\Services\Fees\FeeOverrideService;

class FeeOverrideController extends CatalogController
{
    public function __construct(FeeOverrideService $service)
    {
        parent::__construct($service);
    }

    protected function resource(): string
    {
        return FeeOverrideResource::class;
    }

    protected function formRequest(): string
    {
        return FeeOverrideRequest::class;
    }
}
