<?php

namespace App\Http\Controllers\Api\V1\ParentPanel;

use App\Http\Resources\Learning\LessonResource;
use App\Services\Learning\Learner;
use App\Services\Learning\LessonService;
use App\Support\Pagination;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * A child's lessons, exactly as the child sees them. Read only.
 */
class LessonController extends ParentPanelController
{
    public function __construct(
        private readonly LessonService $lessons,
        private readonly Learner $learner,
    ) {}

    public function index(Request $request, int $child): AnonymousResourceCollection
    {
        $student = $this->child($request, $child);
        $filters = $request->input('filter', []);

        return LessonResource::collection($this->lessons->paginateFor(
            $this->learner->enrollment($student),
            $student->id,
            is_array($filters) ? $filters : [],
            $request->string('search')->toString() ?: null,
            Pagination::perPage($request),
        ));
    }

    public function show(Request $request, int $child, int $id): LessonResource
    {
        $student = $this->child($request, $child);

        return LessonResource::make($this->lessons->findFor($this->learner->enrollment($student), $student->id, $id));
    }

    public function download(Request $request, int $child, int $id, int $material): StreamedResponse
    {
        $student = $this->child($request, $child);
        $lesson = $this->lessons->findFor($this->learner->enrollment($student), $student->id, $id);

        return $this->lessons->download($this->lessons->material($lesson, $material));
    }
}
