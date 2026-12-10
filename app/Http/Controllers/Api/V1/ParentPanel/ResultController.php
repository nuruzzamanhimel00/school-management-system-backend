<?php

namespace App\Http\Controllers\Api\V1\ParentPanel;

use App\Http\Resources\Results\MarksheetResource;
use App\Http\Resources\Results\ResultBriefResource;
use App\Services\Results\ResultService;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

/**
 * Published results of the guardian's own children.
 */
class ResultController extends ParentPanelController
{
    public function __construct(private readonly ResultService $results) {}

    public function index(Request $request, int $child): AnonymousResourceCollection
    {
        return ResultBriefResource::collection($this->results->history($this->child($request, $child), true));
    }

    public function show(Request $request, int $child, int $id): MarksheetResource
    {
        return new MarksheetResource($this->results->publishedOf($this->child($request, $child), $id));
    }
}
