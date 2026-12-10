<?php

namespace App\Http\Controllers\Api\V1\ParentPanel;

use App\Http\Resources\Notices\NoticeResource;
use App\Models\Document;
use App\Services\Documents\DocumentService;
use App\Services\Notices\NoticeService;
use App\Support\Pagination;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * School notices for the guardian (all, guardians, and the classes/sections of their children).
 */
class NoticeController extends ParentPanelController
{
    public function __construct(
        private readonly NoticeService $notices,
        private readonly DocumentService $documents,
    ) {}

    public function index(Request $request): AnonymousResourceCollection
    {
        return NoticeResource::collection($this->notices->visibleToGuardian($this->guardian($request))->paginate(Pagination::perPage($request)));
    }

    public function download(Request $request, int $id, int $document): StreamedResponse
    {
        $notice = $this->notices->visibleToGuardian($this->guardian($request))->whereKey($id)->firstOrFail();

        return $this->documents->download(Document::query()->where('documentable_type', $notice->getMorphClass())->where('documentable_id', $notice->id)->findOrFail($document));
    }
}
