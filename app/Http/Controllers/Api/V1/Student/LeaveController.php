<?php

namespace App\Http\Controllers\Api\V1\Student;

use App\Http\Controllers\Api\V1\StudentPanelController;
use App\Http\Requests\Engagement\StudentLeaveRequest;
use App\Http\Resources\Engagement\StudentLeaveResource;
use App\Models\User;
use App\Services\Engagement\StudentLeaveService;
use App\Support\Pagination;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class LeaveController extends StudentPanelController
{
    public function __construct(private readonly StudentLeaveService $leaves) {}

    public function index(Request $request): AnonymousResourceCollection
    {
        $student = $this->student($request);
        /** @var User $user */
        $user = $request->user();
        $filters = $request->input('filter', []);

        return StudentLeaveResource::collection(
            $this->leaves->paginate($this->leaves->own($user, [$student->id]), is_array($filters) ? $filters : [], Pagination::perPage($request)),
        );
    }

    public function store(StudentLeaveRequest $request): JsonResponse
    {
        $student = $this->student($request);
        /** @var User $user */
        $user = $request->user();

        return (new StudentLeaveResource($this->leaves->apply($student, $user, 'student', $request->validated())))->response()->setStatusCode(201);
    }

    public function cancel(Request $request, int $id): StudentLeaveResource
    {
        $student = $this->student($request);
        /** @var User $user */
        $user = $request->user();

        return new StudentLeaveResource($this->leaves->cancel($this->leaves->own($user, [$student->id])->findOrFail($id)));
    }
}
