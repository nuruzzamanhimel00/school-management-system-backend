<?php

namespace App\Http\Controllers\Api\V1\Admin\Fees;

use App\Http\Controllers\Api\V1\Admin\Academic\CatalogController;
use App\Http\Requests\Fees\FineRuleRequest;
use App\Http\Resources\Fees\FineRuleResource;
use App\Services\Fees\FineRuleService;

class FineRuleController extends CatalogController
{
    public function __construct(FineRuleService $service)
    {
        parent::__construct($service);
    }

    protected function resource(): string
    {
        return FineRuleResource::class;
    }

    protected function formRequest(): string
    {
        return FineRuleRequest::class;
    }
}
