<?php

namespace App\Http\Controllers\Api\V1\Events;

use App\Http\Controllers\Controller;
use App\Http\Resources\Events\SchoolEventResource;
use App\Services\Events\SchoolEventService;
use App\Support\Pagination;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Validation\Rule;

/**
 * Published events as the Student, Teacher and Parent panels see them.
 */
class SchoolEventController extends Controller
{
    public function __construct(private readonly SchoolEventService $events) {}

    public function index(Request $request): AnonymousResourceCollection
    {
        $data = $request->validate(['when' => ['nullable', Rule::in(['upcoming', 'past'])]]);

        return SchoolEventResource::collection($this->events->published($data['when'] ?? 'upcoming', Pagination::perPage($request)));
    }

    public function show(int $id): SchoolEventResource
    {
        return new SchoolEventResource($this->events->findPublished($id));
    }
}
