<?php

namespace App\Http\Controllers\Api\V1\ParentPanel;

use App\Http\Resources\Learning\HomeworkResource;
use App\Services\Documents\DocumentService;
use App\Services\Learning\HomeworkService;
use App\Services\Learning\Learner;
use App\Support\Pagination;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * A child's homework with their submission and feedback. Read only.
 */
class HomeworkController extends ParentPanelController
{
    public function __construct(
        private readonly HomeworkService $homework,
        private readonly Learner $learner,
        private readonly DocumentService $documents,
    ) {}

    public function index(Request $request, int $child): AnonymousResourceCollection
    {
        $student = $this->child($request, $child);
        $filters = $request->input('filter', []);

        return HomeworkResource::collection($this->homework->paginateFor(
            $this->learner->enrollment($student),
            $student->id,
            is_array($filters) ? $filters : [],
            Pagination::perPage($request),
        ));
    }

    public function show(Request $request, int $child, int $id): HomeworkResource
    {
        $student = $this->child($request, $child);

        return HomeworkResource::make($this->homework->findFor($this->learner->enrollment($student), $student->id, $id));
    }

    public function downloadDocument(Request $request, int $child, int $id, int $document): StreamedResponse
    {
        $student = $this->child($request, $child);
        $record = $this->homework->findFor($this->learner->enrollment($student), $student->id, $id);

        return $this->documents->download($this->homework->document($record, $document));
    }
}
