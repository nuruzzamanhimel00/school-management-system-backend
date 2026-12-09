<?php

namespace App\Http\Controllers\Api\V1\Teacher;

use App\Http\Requests\Teachers\LeaveApplicationRequest;
use App\Http\Resources\Teachers\LeaveApplicationResource;
use App\Models\User;
use App\Services\Teachers\LeaveService;
use App\Support\Pagination;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class LeaveController extends TeacherPanelController
{
    public function __construct(private readonly LeaveService $leaves) {}

    public function index(Request $request): AnonymousResourceCollection
    {
        $this->teacher($request);
        /** @var User $user */
        $user = $request->user();
        $filters = $request->input('filter', []);

        return LeaveApplicationResource::collection(
            $this->leaves->paginate(is_array($filters) ? $filters : [], Pagination::perPage($request), $user),
        );
    }

    public function store(LeaveApplicationRequest $request): JsonResponse
    {
        $this->teacher($request);
        /** @var User $user */
        $user = $request->user();

        return (new LeaveApplicationResource($this->leaves->apply($user, $request->validated())))->response()->setStatusCode(201);
    }

    public function show(Request $request, int $id): LeaveApplicationResource
    {
        /** @var User $user */
        $user = $request->user();

        return new LeaveApplicationResource($this->leaves->find($id, $user));
    }

    public function cancel(Request $request, int $id): LeaveApplicationResource
    {
        /** @var User $user */
        $user = $request->user();

        return new LeaveApplicationResource($this->leaves->cancel($this->leaves->find($id, $user)));
    }
}
