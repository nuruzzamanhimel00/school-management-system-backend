<?php

namespace App\Http\Controllers\Api\V1\Admin\Website;

use App\Enums\ContactStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Website\ContactStatusRequest;
use App\Http\Resources\Website\ContactMessageResource;
use App\Services\Website\ContactMessageService;
use App\Support\Pagination;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;

class ContactMessageController extends Controller
{
    public function __construct(private readonly ContactMessageService $messages) {}

    public function index(Request $request): AnonymousResourceCollection
    {
        $filters = $request->input('filter', []);

        return ContactMessageResource::collection($this->messages->paginate(
            is_array($filters) ? $filters : [],
            $request->string('search')->toString() ?: null,
            Pagination::perPage($request),
        ));
    }

    public function show(int $id): ContactMessageResource
    {
        return new ContactMessageResource($this->messages->open($id));
    }

    public function status(ContactStatusRequest $request, int $id): ContactMessageResource
    {
        return new ContactMessageResource($this->messages->setStatus($id, ContactStatus::from((string) $request->validated('status'))));
    }

    public function destroy(int $id): Response
    {
        $this->messages->delete($id);

        return response()->noContent();
    }
}
