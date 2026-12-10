<?php

namespace App\Http\Controllers\Api\V1\Admin\Certificates;

use App\Http\Controllers\Controller;
use App\Http\Requests\Certificates\IssueCertificateRequest;
use App\Http\Resources\Certificates\CertificateResource;
use App\Http\Resources\Results\InstitutionBrief;
use App\Models\Student;
use App\Services\Certificates\CertificateService;
use App\Services\Certificates\IdCardService;
use App\Support\Pagination;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class CertificateController extends Controller
{
    public function __construct(
        private readonly CertificateService $certificates,
        private readonly IdCardService $idCards,
    ) {}

    public function index(Request $request): AnonymousResourceCollection
    {
        $filters = $request->input('filter', []);

        return CertificateResource::collection($this->certificates->paginate(
            is_array($filters) ? $filters : [],
            $request->string('search')->toString() ?: null,
            Pagination::perPage($request),
        ));
    }

    public function show(int $id): CertificateResource
    {
        return new CertificateResource($this->certificates->find($id));
    }

    public function store(IssueCertificateRequest $request): JsonResponse
    {
        return (new CertificateResource($this->certificates->issue($request->validated(), $request->user())))->response()->setStatusCode(201);
    }

    public function revoke(Request $request, int $id): CertificateResource
    {
        $data = $request->validate(['reason' => ['required', 'string', 'min:3', 'max:255']]);

        return new CertificateResource($this->certificates->revoke($this->certificates->find($id), $data['reason']));
    }

    public function studentCards(Request $request): JsonResponse
    {
        $data = $request->validate([
            'section_id' => ['required_without:student_id', 'integer'],
            'student_id' => ['required_without:section_id', 'integer', 'exists:students,id,deleted_at,NULL'],
        ]);

        $cards = isset($data['student_id'])
            ? [$this->idCards->student(Student::query()->findOrFail((int) $data['student_id']))]
            : $this->idCards->section((int) $data['section_id']);

        return $this->cards($cards);
    }

    public function teacherCards(Request $request): JsonResponse
    {
        $data = $request->validate(['teacher_id' => ['nullable', 'integer']]);

        return $this->cards($this->idCards->teachers(isset($data['teacher_id']) ? (int) $data['teacher_id'] : null));
    }

    /**
     * @param  list<array<string, mixed>>  $cards
     */
    private function cards(array $cards): JsonResponse
    {
        return response()->json(['data' => ['institution' => InstitutionBrief::make(), 'cards' => $cards]]);
    }
}
