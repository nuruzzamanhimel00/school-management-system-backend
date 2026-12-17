<?php

namespace App\Http\Controllers\Api\V1\Admin\Engagement;

use App\Http\Controllers\Controller;
use App\Http\Requests\Engagement\ReviewStudentLeaveRequest;
use App\Http\Resources\Engagement\StudentLeaveResource;
use App\Models\User;
use App\Services\Engagement\StudentLeaveService;
use App\Support\Pagination;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class StudentLeaveController extends Controller
{
    public function __construct(private readonly StudentLeaveService $leaves) {}

    public function index(Request $request): AnonymousResourceCollection
    {
        $filters = $request->input('filter', []);
        $filters = is_array($filters) ? $filters : [];
        $filters['search'] = $request->string('search')->toString();

        // Reviewers read the queue by leave date; the newest application breaks a tie.
        return StudentLeaveResource::collection($this->leaves->paginate($this->leaves->query()->orderByDesc('from_date'), $filters, Pagination::perPage($request)));
    }

    public function review(ReviewStudentLeaveRequest $request, int $id): StudentLeaveResource
    {
        /** @var User $reviewer */
        $reviewer = $request->user();

        return new StudentLeaveResource(
            $this->leaves->review($this->leaves->query()->findOrFail($id), $request->decision(), $reviewer, $request->validated('review_note')),
        );
    }
}
