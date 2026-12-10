<?php

namespace App\Http\Controllers\Api\V1\PublicSite;

use App\Http\Controllers\Controller;
use App\Http\Requests\PublicSite\PublicAdmissionRequest;
use App\Http\Resources\PublicSite\PublicCircularResource;
use App\Models\SchoolClass;
use App\Models\Shift;
use App\Services\PublicSite\OnlineAdmissionService;
use App\Services\PublicSite\PublicContentService;
use App\Services\Website\AdmissionCircularService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\UploadedFile;

class AdmissionController extends Controller
{
    public function __construct(private readonly OnlineAdmissionService $admissions) {}

    public function circulars(AdmissionCircularService $circulars): AnonymousResourceCollection
    {
        return PublicCircularResource::collection($circulars->current());
    }

    /**
     * The choices of the application form of one circular.
     */
    public function options(Request $request, PublicContentService $content): JsonResponse
    {
        $circular = $this->admissions->circular($request->integer('circular_id'));

        return response()->json(['data' => [
            'classes' => $circular->classes->map(fn (SchoolClass $class): array => [
                'id' => $class->id,
                'name' => $class->name,
                'name_bn' => $class->name_bn,
                'groups' => $class->groups->map(fn ($group): array => ['id' => $group->id, 'name' => $group->name, 'name_bn' => $group->name_bn])->values()->all(),
            ])->values()->all(),
            'shifts' => $content->shifts()->map(fn (Shift $shift): array => ['id' => $shift->id, 'name' => $shift->name, 'name_bn' => $shift->name_bn])->values()->all(),
        ]]);
    }

    public function store(PublicAdmissionRequest $request): JsonResponse
    {
        $data = $request->safe()->except(['photo', 'documents', 'website']);

        /** @var list<UploadedFile> $documents */
        $documents = array_values((array) $request->file('documents', []));

        return response()->json(['data' => $this->admissions->submit($data, $request->file('photo'), $documents)], 201);
    }

    /**
     * The tracking code is read from `X-Tracking-Token`, which stays out of access logs; `?token=` still works.
     */
    public function show(Request $request, string $applicationNo): JsonResponse
    {
        $token = $request->header('X-Tracking-Token') ?: $request->string('token')->toString();
        $application = $this->admissions->track($applicationNo, $token);

        return response()->json(['data' => [
            'application_no' => $application->application_no,
            'status' => $application->status->value,
            'applicant_name' => $application->applicant_name,
            'class' => ['id' => $application->schoolClass->id, 'name' => $application->schoolClass->name, 'name_bn' => $application->schoolClass->name_bn],
            'submitted_at' => $application->created_at?->toIso8601String(),
            'review_note' => $this->admissions->reviewNote($application),
        ]]);
    }
}
