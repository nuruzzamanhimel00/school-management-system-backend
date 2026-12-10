<?php

namespace App\Http\Controllers\Api\V1\StudentPanel;

use App\Http\Controllers\Api\V1\StudentPanelController;
use App\Http\Resources\OnlineExams\LiveClassResource;
use App\Services\Learning\Learner;
use App\Services\OnlineExams\LiveClassService;
use App\Support\Pagination;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class LiveClassController extends StudentPanelController
{
    public function index(Request $request, LiveClassService $classes, Learner $learner): AnonymousResourceCollection
    {
        return LiveClassResource::collection($classes->paginateFor(
            $learner->enrollment($this->student($request)),
            $request->string('when')->toString(),
            Pagination::perPage($request),
        ));
    }
}
