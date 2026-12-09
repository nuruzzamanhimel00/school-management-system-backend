<?php

namespace App\Http\Controllers\Api\V1\Admin\Teachers;

use App\Enums\LeaveStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Teachers\ReviewLeaveRequest;
use App\Http\Resources\Teachers\LeaveApplicationResource;
use App\Models\User;
use App\Services\Teachers\LeaveService;
use App\Support\Pagination;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class LeaveApplicationController extends Controller
{
    public function __construct(private readonly LeaveService $leaves) {}

    public function index(Request $request): AnonymousResourceCollection
    {
        $filters = $request->input('filter', []);
        $filters = is_array($filters) ? $filters : [];
        $filters['search'] = $request->string('search')->toString();

        return LeaveApplicationResource::collection($this->leaves->paginate($filters, Pagination::perPage($request)));
    }

    public function show(int $id): LeaveApplicationResource
    {
        return new LeaveApplicationResource($this->leaves->find($id));
    }

    public function approve(ReviewLeaveRequest $request, int $id): LeaveApplicationResource
    {
        return $this->review($request, $id, LeaveStatus::Approved);
    }

    public function reject(ReviewLeaveRequest $request, int $id): LeaveApplicationResource
    {
        return $this->review($request, $id, LeaveStatus::Rejected);
    }

    private function review(ReviewLeaveRequest $request, int $id, LeaveStatus $decision): LeaveApplicationResource
    {
        /** @var User $reviewer */
        $reviewer = $request->user();

        return new LeaveApplicationResource(
            $this->leaves->review($this->leaves->find($id), $decision, $reviewer, $request->validated('note')),
        );
    }
}
