<?php

namespace App\Http\Controllers\Api\V1\Admin\Academic;

use App\Http\Requests\Academic\SectionRequest;
use App\Http\Resources\Academic\SectionResource;
use App\Services\Academic\SectionService;

class SectionController extends CatalogController
{
    public function __construct(SectionService $service)
    {
        parent::__construct($service);
    }

    protected function resource(): string
    {
        return SectionResource::class;
    }

    protected function formRequest(): string
    {
        return SectionRequest::class;
    }
}
