<?php

namespace App\Http\Controllers\Api\V1\Teacher;

use App\Http\Resources\Engagement\MeetingResource;
use App\Services\Engagement\MeetingService;
use App\Support\Pagination;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

/**
 * The parent–teacher meetings that concern the signed-in teacher.
 */
class MeetingController extends TeacherPanelController
{
    public function __construct(private readonly MeetingService $meetings) {}

    public function index(Request $request): AnonymousResourceCollection
    {
        return MeetingResource::collection($this->meetings->forTeacher($this->teacher($request), Pagination::perPage($request)));
    }
}
