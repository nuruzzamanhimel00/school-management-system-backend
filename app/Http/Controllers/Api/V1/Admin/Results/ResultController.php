<?php

namespace App\Http\Controllers\Api\V1\Admin\Results;

use App\Http\Controllers\Controller;
use App\Http\Resources\Results\MarksheetResource;
use App\Http\Resources\Results\ResultBriefResource;
use App\Models\Exam;
use App\Models\Student;
use App\Services\Results\ResultProcessor;
use App\Services\Results\ResultService;
use App\Support\Pagination;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class ResultController extends Controller
{
    public function __construct(
        private readonly ResultService $results,
        private readonly ResultProcessor $processor,
    ) {}

    public function exams(): JsonResponse
    {
        return response()->json(['data' => $this->results->exams()->map(fn (Exam $exam): array => self::exam($exam))]);
    }

    public function summary(int $exam): JsonResponse
    {
        return response()->json(['data' => $this->results->summary($this->findExam($exam))]);
    }

    public function index(Request $request, int $exam): AnonymousResourceCollection
    {
        $filters = $request->input('filter', []);

        return ResultBriefResource::collection($this->results->paginate(
            $this->findExam($exam),
            is_array($filters) ? $filters : [],
            $request->string('search')->toString() ?: null,
            Pagination::perPage($request),
        ));
    }

    public function meritList(Request $request, int $exam): AnonymousResourceCollection
    {
        $data = $request->validate([
            'school_class_id' => ['required', 'integer'],
            'section_id' => ['nullable', 'integer'],
            'academic_group_id' => ['nullable', 'integer'],
        ]);

        return ResultBriefResource::collection($this->results->meritList(
            $this->findExam($exam),
            (int) $data['school_class_id'],
            isset($data['section_id']) ? (int) $data['section_id'] : null,
            isset($data['academic_group_id']) ? (int) $data['academic_group_id'] : null,
        ));
    }

    public function record(int $id): MarksheetResource
    {
        return new MarksheetResource($this->results->find($id));
    }

    public function student(int $student): AnonymousResourceCollection
    {
        return ResultBriefResource::collection($this->results->history(Student::query()->findOrFail($student), false));
    }

    public function process(Request $request, int $exam): JsonResponse
    {
        $data = $request->validate(['school_class_id' => ['nullable', 'integer']]);
        $model = $this->findExam($exam);
        $this->processor->process($model, isset($data['school_class_id']) ? (int) $data['school_class_id'] : null);

        return $this->summary($exam);
    }

    public function approve(Request $request, int $exam): JsonResponse
    {
        $this->results->approve($this->findExam($exam), $request->user());

        return $this->summary($exam);
    }

    public function publish(int $exam): JsonResponse
    {
        $this->results->publish($this->findExam($exam));

        return $this->summary($exam);
    }

    public function reopen(Request $request, int $exam): JsonResponse
    {
        $data = $request->validate(['reason' => ['required', 'string', 'min:3', 'max:500']]);
        $this->results->reopen($this->findExam($exam), $data['reason']);

        return $this->summary($exam);
    }

    /**
     * @return array<string, mixed>
     */
    public static function exam(Exam $exam): array
    {
        return [
            'id' => $exam->id,
            'name' => $exam->name,
            'name_bn' => $exam->name_bn,
            'status' => $exam->status->value,
            'academic_session' => ['id' => $exam->academicSession->id, 'name' => $exam->academicSession->name],
            'classes' => $exam->classes->map(fn ($class): array => ['id' => $class->id, 'name' => $class->name, 'name_bn' => $class->name_bn])->values(),
        ];
    }

    private function findExam(int $id): Exam
    {
        return Exam::query()->findOrFail($id);
    }
}
