<?php

namespace App\Http\Controllers\Api\V1\Teacher;

use App\Http\Requests\Engagement\ClassNoticeRequest;
use App\Http\Resources\Notices\NoticeResource;
use App\Models\User;
use App\Services\Engagement\ClassNoticeService;
use App\Support\Pagination;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;

/**
 * The teacher's own class notices.
 */
class ClassNoticeController extends TeacherPanelController
{
    public function __construct(private readonly ClassNoticeService $notices) {}

    public function index(Request $request): AnonymousResourceCollection
    {
        $this->teacher($request);
        /** @var User $user */
        $user = $request->user();

        return NoticeResource::collection($this->notices->paginate($user, Pagination::perPage($request)));
    }

    public function store(ClassNoticeRequest $request): JsonResponse
    {
        $teacher = $this->teacher($request);
        /** @var User $user */
        $user = $request->user();

        return (new NoticeResource($this->notices->create($teacher, $user, $request->validated())))->response()->setStatusCode(201);
    }

    public function destroy(Request $request, int $id): Response
    {
        $this->teacher($request);
        /** @var User $user */
        $user = $request->user();
        $this->notices->delete($user, $id);

        return response()->noContent();
    }
}
