<?php

namespace App\Http\Controllers\Api\V1\Student;

use App\Http\Controllers\Api\V1\StudentPanelController;
use App\Http\Requests\Engagement\ComplaintRequest;
use App\Http\Resources\Engagement\ComplaintResource;
use App\Models\User;
use App\Services\Engagement\ComplaintService;
use App\Support\Pagination;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class ComplaintController extends StudentPanelController
{
    public function __construct(private readonly ComplaintService $complaints) {}

    public function index(Request $request): AnonymousResourceCollection
    {
        $this->student($request);
        /** @var User $user */
        $user = $request->user();

        return ComplaintResource::collection($this->complaints->paginate([], Pagination::perPage($request), $user));
    }

    public function store(ComplaintRequest $request): JsonResponse
    {
        $student = $this->student($request);
        /** @var User $user */
        $user = $request->user();

        return (new ComplaintResource($this->complaints->create($user, $student->id, $request->validated())))->response()->setStatusCode(201);
    }

    public function show(Request $request, int $id): ComplaintResource
    {
        $this->student($request);
        /** @var User $user */
        $user = $request->user();

        return new ComplaintResource($this->complaints->find($id, $user));
    }
}
