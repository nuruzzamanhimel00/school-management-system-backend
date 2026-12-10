<?php

namespace App\Http\Controllers\Api\V1\Student;

use App\Http\Controllers\Api\V1\StudentPanelController;
use App\Http\Resources\Academic\CalendarEventResource;
use App\Http\Resources\Notices\NoticeResource;
use App\Models\Document;
use App\Services\Documents\DocumentService;
use App\Services\Notices\NoticeService;
use App\Services\StudentPanel\StudentPanelService;
use App\Support\Pagination;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Notices and events the student may see.
 */
class NoticeController extends StudentPanelController
{
    public function __construct(
        private readonly NoticeService $notices,
        private readonly DocumentService $documents,
        private readonly StudentPanelService $panel,
    ) {}

    public function index(Request $request): AnonymousResourceCollection
    {
        return NoticeResource::collection($this->notices->visibleToStudent($this->student($request))->paginate(Pagination::perPage($request)));
    }

    public function download(Request $request, int $id, int $document): StreamedResponse
    {
        $notice = $this->notices->visibleToStudent($this->student($request))->whereKey($id)->firstOrFail();

        return $this->documents->download(Document::query()->where('documentable_type', $notice->getMorphClass())->where('documentable_id', $notice->id)->findOrFail($document));
    }

    public function events(Request $request): AnonymousResourceCollection
    {
        $this->student($request);

        return CalendarEventResource::collection($this->panel->events());
    }
}
