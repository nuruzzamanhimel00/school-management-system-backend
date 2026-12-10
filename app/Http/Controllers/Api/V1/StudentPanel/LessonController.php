<?php

namespace App\Http\Controllers\Api\V1\StudentPanel;

use App\Http\Controllers\Api\V1\StudentPanelController;
use App\Http\Resources\Learning\LessonResource;
use App\Models\Lesson;
use App\Models\Student;
use App\Models\User;
use App\Services\Learning\Learner;
use App\Services\Learning\LessonService;
use App\Support\Pagination;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Published lessons of the signed-in student's class and section, with completion and download tracking.
 */
class LessonController extends StudentPanelController
{
    public function __construct(
        private readonly LessonService $lessons,
        private readonly Learner $learner,
    ) {}

    public function index(Request $request): AnonymousResourceCollection
    {
        $student = $this->student($request);
        $filters = $request->input('filter', []);

        return LessonResource::collection($this->lessons->paginateFor(
            $this->learner->enrollment($student),
            $student->id,
            is_array($filters) ? $filters : [],
            $request->string('search')->toString() ?: null,
            Pagination::perPage($request),
        ));
    }

    public function show(Request $request, int $id): LessonResource
    {
        return LessonResource::make($this->lesson($this->student($request), $id));
    }

    public function complete(Request $request, int $id): LessonResource
    {
        $student = $this->student($request);
        $this->lessons->complete($this->lesson($student, $id), $student->id);

        return LessonResource::make($this->lesson($student, $id));
    }

    public function uncomplete(Request $request, int $id): LessonResource
    {
        $student = $this->student($request);
        $this->lessons->uncomplete($this->lesson($student, $id), $student->id);

        return LessonResource::make($this->lesson($student, $id));
    }

    public function download(Request $request, int $id, int $material): StreamedResponse
    {
        /** @var User $user */
        $user = $request->user();
        $student = $this->student($request);
        $record = $this->lessons->material($this->lesson($student, $id), $material);
        $response = $this->lessons->download($record);
        $this->lessons->recordDownload($record, $student->id, $user);

        return $response;
    }

    private function lesson(Student $student, int $id): Lesson
    {
        return $this->lessons->findFor($this->learner->enrollment($student), $student->id, $id);
    }
}
