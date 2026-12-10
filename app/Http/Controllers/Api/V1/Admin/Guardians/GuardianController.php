<?php

namespace App\Http\Controllers\Api\V1\Admin\Guardians;

use App\Enums\GuardianRelation;
use App\Http\Controllers\Controller;
use App\Http\Requests\Guardians\GuardianLinkRequest;
use App\Http\Requests\Guardians\GuardianRequest;
use App\Http\Requests\Teachers\ResetTeacherPasswordRequest;
use App\Http\Resources\Guardians\GuardianResource;
use App\Models\Student;
use App\Services\Guardians\GuardianService;
use App\Support\Pagination;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;

class GuardianController extends Controller
{
    public function __construct(private readonly GuardianService $guardians) {}

    public function index(Request $request): AnonymousResourceCollection
    {
        $filters = $request->input('filter', []);
        $studentId = is_array($filters) && ! empty($filters['student_id']) ? (int) $filters['student_id'] : null;

        return GuardianResource::collection($this->guardians->paginate(
            $request->string('search')->toString() ?: null,
            $request->string('sort')->toString(),
            Pagination::perPage($request),
            $studentId,
        ));
    }

    public function store(GuardianRequest $request): JsonResponse
    {
        return (new GuardianResource($this->guardians->create($request->validated())))->response()->setStatusCode(201);
    }

    public function show(int $id): GuardianResource
    {
        return new GuardianResource($this->guardians->find($id));
    }

    public function update(GuardianRequest $request, int $id): GuardianResource
    {
        return new GuardianResource($this->guardians->update($this->guardians->find($id), $request->validated()));
    }

    public function destroy(int $id): Response
    {
        $this->guardians->delete($this->guardians->find($id));

        return response()->noContent();
    }

    public function account(int $id): GuardianResource
    {
        return new GuardianResource($this->guardians->createAccount($this->guardians->find($id)));
    }

    public function resetPassword(ResetTeacherPasswordRequest $request, int $id): Response
    {
        $this->guardians->resetPassword($this->guardians->find($id), $request->validated('password'));

        return response()->noContent();
    }

    public function link(GuardianLinkRequest $request, int $id): GuardianResource
    {
        $data = $request->validated();
        $guardian = $this->guardians->find($id);
        $this->guardians->link(
            $guardian,
            Student::query()->findOrFail((int) $data['student_id']),
            GuardianRelation::from($data['relation']),
            (bool) ($data['is_primary'] ?? false),
            (bool) ($data['can_receive_email'] ?? true),
        );

        return new GuardianResource($this->guardians->find($id));
    }

    public function unlink(int $id, int $student): GuardianResource
    {
        $this->guardians->unlink($this->guardians->find($id), Student::query()->findOrFail($student));

        return new GuardianResource($this->guardians->find($id));
    }
}
