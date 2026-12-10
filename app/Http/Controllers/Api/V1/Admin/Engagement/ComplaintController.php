<?php

namespace App\Http\Controllers\Api\V1\Admin\Engagement;

use App\Enums\ComplaintStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Engagement\RespondComplaintRequest;
use App\Http\Resources\Engagement\ComplaintResource;
use App\Models\User;
use App\Services\Engagement\ComplaintService;
use App\Support\Pagination;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class ComplaintController extends Controller
{
    public function __construct(private readonly ComplaintService $complaints) {}

    public function index(Request $request): AnonymousResourceCollection
    {
        $filters = $request->input('filter', []);
        $filters = is_array($filters) ? $filters : [];
        $filters['search'] = $request->string('search')->toString();

        return ComplaintResource::collection($this->complaints->paginate($filters, Pagination::perPage($request)));
    }

    public function show(int $id): ComplaintResource
    {
        return new ComplaintResource($this->complaints->find($id));
    }

    public function update(RespondComplaintRequest $request, int $id): ComplaintResource
    {
        /** @var User $actor */
        $actor = $request->user();

        return new ComplaintResource($this->complaints->respond(
            $this->complaints->find($id),
            ComplaintStatus::from($request->string('status')->toString()),
            $request->validated('response'),
            $actor,
        ));
    }
}
