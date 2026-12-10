<?php

namespace App\Http\Controllers\Api\V1\Teacher;

use App\Http\Resources\Results\InstitutionBrief;
use App\Services\Certificates\IdCardService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class IdCardController extends TeacherPanelController
{
    public function __construct(private readonly IdCardService $idCards) {}

    public function show(Request $request): JsonResponse
    {
        return response()->json(['data' => ['institution' => InstitutionBrief::make(), 'cards' => [$this->idCards->teacher($this->teacher($request))]]]);
    }
}
