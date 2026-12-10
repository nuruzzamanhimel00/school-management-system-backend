<?php

namespace App\Http\Controllers\Api\V1\ParentPanel;

use App\Http\Requests\Engagement\StudentLeaveRequest;
use App\Http\Resources\Engagement\StudentLeaveResource;
use App\Models\User;
use App\Services\Engagement\StudentLeaveService;
use App\Support\Pagination;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class LeaveController extends ParentPanelController
{
    public function __construct(private readonly StudentLeaveService $leaves) {}

    public function index(Request $request): AnonymousResourceCollection
    {
        /** @var User $user */
        $user = $request->user();
        $filters = $request->input('filter', []);

        return StudentLeaveResource::collection(
            $this->leaves->paginate($this->leaves->own($user, $this->childIds($request)), is_array($filters) ? $filters : [], Pagination::perPage($request)),
        );
    }

    public function store(StudentLeaveRequest $request): JsonResponse
    {
        $child = $this->child($request, $request->integer('student_id'));
        /** @var User $user */
        $user = $request->user();

        return (new StudentLeaveResource($this->leaves->apply($child, $user, 'guardian', $request->validated())))->response()->setStatusCode(201);
    }

    public function cancel(Request $request, int $id): StudentLeaveResource
    {
        /** @var User $user */
        $user = $request->user();

        return new StudentLeaveResource($this->leaves->cancel($this->leaves->own($user, $this->childIds($request))->findOrFail($id)));
    }

    /**
     * @return list<int>
     */
    private function childIds(Request $request): array
    {
        return array_values($this->guardian($request)->students()->pluck('students.id')->map(fn (mixed $id): int => (int) $id)->all());
    }
}
