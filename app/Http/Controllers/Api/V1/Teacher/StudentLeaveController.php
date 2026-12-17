<?php

namespace App\Http\Controllers\Api\V1\Teacher;

use App\Http\Requests\Engagement\ReviewStudentLeaveRequest;
use App\Http\Resources\Engagement\StudentLeaveResource;
use App\Models\User;
use App\Services\Engagement\StudentLeaveService;
use App\Support\Pagination;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

/**
 * Leave of the students in the sections where the signed-in teacher is class teacher.
 */
class StudentLeaveController extends TeacherPanelController
{
    public function __construct(private readonly StudentLeaveService $leaves) {}

    public function index(Request $request): AnonymousResourceCollection
    {
        $filters = $request->input('filter', []);

        return StudentLeaveResource::collection(
            $this->leaves->paginate($this->leaves->forClassTeacher($this->teacher($request))->orderByDesc('from_date'), is_array($filters) ? $filters : [], Pagination::perPage($request)),
        );
    }

    public function review(ReviewStudentLeaveRequest $request, int $id): StudentLeaveResource
    {
        $leave = $this->leaves->forClassTeacher($this->teacher($request))->findOrFail($id);
        /** @var User $user */
        $user = $request->user();

        return new StudentLeaveResource($this->leaves->review($leave, $request->decision(), $user, $request->validated('review_note')));
    }
}
