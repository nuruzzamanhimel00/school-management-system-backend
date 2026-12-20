<?php

namespace App\Http\Controllers\Api\V1\Admin\Students;

use App\Enums\StudentStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Students\AdmitStudentRequest;
use App\Http\Requests\Students\StudentAccountRequest;
use App\Http\Requests\Students\StudentPlacementRequest;
use App\Http\Requests\Students\StudentStatusRequest;
use App\Http\Requests\Students\StudentSubjectsRequest;
use App\Http\Requests\Students\StudentTransferRequest;
use App\Http\Requests\Students\StudentUpdateRequest;
use App\Http\Requests\Teachers\ResetTeacherPasswordRequest;
use App\Http\Requests\Teachers\TeacherPhotoRequest;
use App\Http\Resources\Students\StudentResource;
use App\Models\Student;
use App\Models\User;
use App\Services\Students\StudentAdmissionService;
use App\Services\Students\StudentService;
use App\Support\Pagination;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;

class StudentController extends Controller
{
    public function __construct(
        private readonly StudentService $students,
        private readonly StudentAdmissionService $admissions,
    ) {}

    public function index(Request $request): AnonymousResourceCollection
    {
        $filters = $request->input('filter', []);

        return StudentResource::collection($this->students->paginate(
            is_array($filters) ? $filters : [],
            $request->string('search')->toString() ?: null,
            $request->string('sort')->toString(),
            Pagination::perPage($request),
        ));
    }

    /**
     * Roll-ordered dropdown rows of one section: `?section_id=` (required), `?academic_session_id=`.
     */
    public function options(Request $request): JsonResponse
    {
        $request->validate(['section_id' => ['required', 'integer'], 'academic_session_id' => ['nullable', 'integer']]);

        return response()->json(['data' => $this->students->options($request->integer('section_id'), $request->integer('academic_session_id') ?: null)]);
    }

    /**
     * Offline admission in one step: the admission form + placement.
     */
    public function store(AdmitStudentRequest $request): JsonResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        $data = $request->validated();
        $placement = array_intersect_key($data, array_flip(['section_id', 'roll_no', 'admission_date', 'registration_no', 'student_uid', 'optional_subject_ids', 'fourth_subject_id']));
        $student = $this->admissions->admit(array_diff_key($data, $placement), $placement, $actor);

        return (new StudentResource($this->students->find($student->id)))->response()->setStatusCode(201)
            ->header('Location', route('api.v1.admin.students.show', $student->id));
    }

    public function show(int $id): StudentResource
    {
        return new StudentResource($this->students->find($id));
    }

    public function update(StudentUpdateRequest $request, int $id): StudentResource
    {
        return new StudentResource($this->students->update($this->students->find($id), $request->validated()));
    }

    public function destroy(int $id): Response
    {
        $this->students->delete($this->students->find($id));

        return response()->noContent();
    }

    public function photo(TeacherPhotoRequest $request, int $id): StudentResource
    {
        return new StudentResource($this->students->storePhoto($this->students->find($id), $request->file('photo')));
    }

    public function status(StudentStatusRequest $request, int $id): StudentResource
    {
        return new StudentResource($this->students->setStatus($this->students->find($id), StudentStatus::from($request->validated('status'))));
    }

    public function placement(StudentPlacementRequest $request, int $id): StudentResource
    {
        return new StudentResource($this->students->updatePlacement($this->students->find($id), $request->validated()));
    }

    public function subjects(StudentSubjectsRequest $request, int $id): StudentResource
    {
        $data = $request->validated();

        return new StudentResource($this->students->updateSubjects(
            $this->students->find($id),
            array_values(array_map('intval', $data['optional_subject_ids'])),
            isset($data['fourth_subject_id']) ? (int) $data['fourth_subject_id'] : null,
        ));
    }

    public function transfer(StudentTransferRequest $request, int $id): StudentResource
    {
        /** @var User $actor */
        $actor = $request->user();

        return new StudentResource($this->students->transfer($this->students->find($id), $request->validated(), $actor));
    }

    public function account(StudentAccountRequest $request, int $id): StudentResource
    {
        return new StudentResource($this->students->createAccount($this->students->find($id), $request->validated('email')));
    }

    public function resetPassword(ResetTeacherPasswordRequest $request, int $id): Response
    {
        /** @var Student $student */
        $student = $this->students->find($id);
        $this->students->resetPassword($student, $request->validated('password'));

        return response()->noContent();
    }
}
