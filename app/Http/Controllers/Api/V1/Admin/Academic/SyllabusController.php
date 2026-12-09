<?php

namespace App\Http\Controllers\Api\V1\Admin\Academic;

use App\Http\Requests\Academic\SyllabusRequest;
use App\Http\Resources\Academic\SyllabusResource;
use App\Services\Academic\SyllabusService;

class SyllabusController extends CatalogController
{
    public function __construct(SyllabusService $service)
    {
        parent::__construct($service);
    }

    protected function resource(): string
    {
        return SyllabusResource::class;
    }

    protected function formRequest(): string
    {
        return SyllabusRequest::class;
    }
}
