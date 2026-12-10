<?php

namespace App\Http\Controllers\Api\V1\Admin\Students;

use App\Http\Controllers\Controller;
use App\Http\Requests\Students\AdmissionApplicationRequest;
use App\Http\Requests\Students\ApproveApplicationRequest;
use App\Http\Requests\Students\RejectApplicationRequest;
use App\Http\Resources\Students\AdmissionApplicationResource;
use App\Http\Resources\Students\StudentResource;
use App\Models\User;
use App\Services\Students\StudentAdmissionService;
use App\Services\Students\StudentService;
use App\Support\Pagination;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;

class AdmissionApplicationController extends Controller
{
    public function __construct(
        private readonly StudentAdmissionService $admissions,
        private readonly StudentService $students,
    ) {}

    public function index(Request $request): AnonymousResourceCollection
    {
        $filters = $request->input('filter', []);

        return AdmissionApplicationResource::collection($this->admissions->paginate(
            is_array($filters) ? $filters : [],
            $request->string('search')->toString() ?: null,
            Pagination::perPage($request),
        ));
    }

    public function store(AdmissionApplicationRequest $request): JsonResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        $application = $this->admissions->create($request->validated(), $actor);

        return (new AdmissionApplicationResource($application))->response()->setStatusCode(201);
    }

    public function show(int $id): AdmissionApplicationResource
    {
        return new AdmissionApplicationResource($this->admissions->find($id));
    }

    public function update(AdmissionApplicationRequest $request, int $id): AdmissionApplicationResource
    {
        return new AdmissionApplicationResource($this->admissions->update($this->admissions->find($id), $request->validated()));
    }

    public function destroy(int $id): Response
    {
        $this->admissions->delete($this->admissions->find($id));

        return response()->noContent();
    }

    public function review(Request $request, int $id): AdmissionApplicationResource
    {
        /** @var User $actor */
        $actor = $request->user();

        return new AdmissionApplicationResource($this->admissions->startReview($this->admissions->find($id), $actor));
    }

    /**
     * Approve = admit: creates the student, enrollment, guardian and logins. Responds with the new student.
     */
    public function approve(ApproveApplicationRequest $request, int $id): JsonResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        $student = $this->admissions->approve($this->admissions->find($id), $request->validated(), $actor);

        return (new StudentResource($this->students->find($student->id)))->response()->setStatusCode(201);
    }

    public function reject(RejectApplicationRequest $request, int $id): AdmissionApplicationResource
    {
        /** @var User $actor */
        $actor = $request->user();

        return new AdmissionApplicationResource($this->admissions->reject($this->admissions->find($id), $request->validated('note'), $actor));
    }
}
