<?php

namespace App\Http\Controllers\Api\V1\ParentPanel;

use App\Http\Requests\Engagement\ComplaintRequest;
use App\Http\Resources\Engagement\ComplaintResource;
use App\Models\User;
use App\Services\Engagement\ComplaintService;
use App\Support\Pagination;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class ComplaintController extends ParentPanelController
{
    public function __construct(private readonly ComplaintService $complaints) {}

    public function index(Request $request): AnonymousResourceCollection
    {
        $this->guardian($request);
        /** @var User $user */
        $user = $request->user();

        return ComplaintResource::collection($this->complaints->paginate([], Pagination::perPage($request), $user));
    }

    public function store(ComplaintRequest $request): JsonResponse
    {
        $this->guardian($request);
        $studentId = $request->filled('student_id') ? $this->child($request, $request->integer('student_id'))->id : null;
        /** @var User $user */
        $user = $request->user();

        return (new ComplaintResource($this->complaints->create($user, $studentId, $request->validated())))->response()->setStatusCode(201);
    }

    public function show(Request $request, int $id): ComplaintResource
    {
        $this->guardian($request);
        /** @var User $user */
        $user = $request->user();

        return new ComplaintResource($this->complaints->find($id, $user));
    }
}
