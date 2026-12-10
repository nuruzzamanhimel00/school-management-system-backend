<?php

namespace App\Http\Controllers\Api\V1\StudentPanel;

use App\Http\Controllers\Api\V1\StudentPanelController;
use App\Http\Requests\Learning\SubmitHomeworkRequest;
use App\Http\Resources\Learning\HomeworkResource;
use App\Models\Homework;
use App\Models\Student;
use App\Models\User;
use App\Services\Documents\DocumentService;
use App\Services\Learning\HomeworkService;
use App\Services\Learning\Learner;
use App\Support\Pagination;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Arr;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * The signed-in student's homework: read, hand in, and read the teacher's feedback.
 */
class HomeworkController extends StudentPanelController
{
    public function __construct(
        private readonly HomeworkService $homework,
        private readonly Learner $learner,
        private readonly DocumentService $documents,
    ) {}

    public function index(Request $request): AnonymousResourceCollection
    {
        $student = $this->student($request);
        $filters = $request->input('filter', []);

        return HomeworkResource::collection($this->homework->paginateFor(
            $this->learner->enrollment($student),
            $student->id,
            is_array($filters) ? $filters : [],
            Pagination::perPage($request),
        ));
    }

    public function show(Request $request, int $id): HomeworkResource
    {
        return HomeworkResource::make($this->record($this->student($request), $id));
    }

    public function submit(SubmitHomeworkRequest $request, int $id): HomeworkResource
    {
        /** @var User $user */
        $user = $request->user();
        $student = $this->student($request);
        $this->homework->submit(
            $this->record($student, $id),
            $student->id,
            $request->validated('body'),
            array_values(Arr::wrap($request->file('files'))),
            $user,
        );

        return HomeworkResource::make($this->record($student, $id));
    }

    public function downloadDocument(Request $request, int $id, int $document): StreamedResponse
    {
        return $this->documents->download($this->homework->document($this->record($this->student($request), $id), $document));
    }

    public function downloadSubmissionDocument(Request $request, int $id, int $document): StreamedResponse
    {
        $student = $this->student($request);
        $submission = $this->record($student, $id)->submissions()->where('student_id', $student->id)->firstOrFail();

        return $this->documents->download($submission->documents()->findOrFail($document));
    }

    private function record(Student $student, int $id): Homework
    {
        return $this->homework->findFor($this->learner->enrollment($student), $student->id, $id);
    }
}
