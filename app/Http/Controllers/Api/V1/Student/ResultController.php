<?php

namespace App\Http\Controllers\Api\V1\Student;

use App\Http\Controllers\Api\V1\StudentPanelController;
use App\Http\Resources\Results\MarksheetResource;
use App\Http\Resources\Results\ResultBriefResource;
use App\Services\Results\ResultService;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

/**
 * The student's own published results.
 */
class ResultController extends StudentPanelController
{
    public function __construct(private readonly ResultService $results) {}

    public function index(Request $request): AnonymousResourceCollection
    {
        return ResultBriefResource::collection($this->results->history($this->student($request), true));
    }

    public function show(Request $request, int $id): MarksheetResource
    {
        return new MarksheetResource($this->results->publishedOf($this->student($request), $id));
    }
}
