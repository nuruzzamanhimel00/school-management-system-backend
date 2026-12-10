<?php

namespace App\Http\Controllers\Api\V1\ParentPanel;

use App\Http\Requests\Engagement\MessageRequest;
use App\Http\Requests\Engagement\ReplyRequest;
use App\Http\Resources\Engagement\ThreadDetailResource;
use App\Http\Resources\Engagement\ThreadResource;
use App\Models\User;
use App\Services\Engagement\MessageService;
use App\Support\Pagination;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class MessageController extends ParentPanelController
{
    public function __construct(private readonly MessageService $messages) {}

    public function contacts(Request $request): JsonResponse
    {
        return response()->json(['data' => $this->messages->guardianContacts($this->guardian($request))]);
    }

    public function index(Request $request): AnonymousResourceCollection
    {
        /** @var User $user */
        $user = $request->user();

        return ThreadResource::collection($this->messages->threads($user, $this->childIds($request), Pagination::perPage($request)));
    }

    public function store(MessageRequest $request): JsonResponse
    {
        $guardian = $this->guardian($request);
        /** @var User $user */
        $user = $request->user();

        return (new ThreadDetailResource($this->messages->startByGuardian($guardian, $user, $request->validated())))->response()->setStatusCode(201);
    }

    public function show(Request $request, int $id): ThreadDetailResource
    {
        /** @var User $user */
        $user = $request->user();

        return new ThreadDetailResource($this->messages->open($user, $this->childIds($request), $id));
    }

    public function reply(ReplyRequest $request, int $id): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $thread = $this->messages->replyAsGuardian($user, $this->childIds($request), $id, $request->string('body')->toString());

        return (new ThreadDetailResource($thread))->response()->setStatusCode(201);
    }

    /**
     * @return list<int>
     */
    private function childIds(Request $request): array
    {
        return array_values($this->guardian($request)->students()->pluck('students.id')->map(fn (mixed $id): int => (int) $id)->all());
    }
}
