<?php

namespace App\Http\Controllers\Api\V1\Admin\Academic;

use App\Http\Requests\Academic\AcademicSessionRequest;
use App\Http\Resources\Academic\AcademicSessionResource;
use App\Models\AcademicSession;
use App\Services\Academic\AcademicSessionService;

class AcademicSessionController extends CatalogController
{
    public function __construct(private readonly AcademicSessionService $sessions)
    {
        parent::__construct($sessions);
    }

    protected function resource(): string
    {
        return AcademicSessionResource::class;
    }

    protected function formRequest(): string
    {
        return AcademicSessionRequest::class;
    }

    public function makeCurrent(int $id): AcademicSessionResource
    {
        $session = AcademicSession::query()->findOrFail($id);

        return new AcademicSessionResource($this->sessions->makeCurrent($session));
    }
}
