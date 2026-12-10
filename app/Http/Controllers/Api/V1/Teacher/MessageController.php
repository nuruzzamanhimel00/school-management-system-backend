<?php

namespace App\Http\Controllers\Api\V1\Teacher;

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

class MessageController extends TeacherPanelController
{
    public function __construct(private readonly MessageService $messages) {}

    public function contacts(Request $request): JsonResponse
    {
        return response()->json(['data' => $this->messages->teacherContacts($this->teacher($request))]);
    }

    public function index(Request $request): AnonymousResourceCollection
    {
        $this->teacher($request);
        /** @var User $user */
        $user = $request->user();

        return ThreadResource::collection($this->messages->threads($user, null, Pagination::perPage($request)));
    }

    public function store(MessageRequest $request): JsonResponse
    {
        $teacher = $this->teacher($request);
        /** @var User $user */
        $user = $request->user();

        return (new ThreadDetailResource($this->messages->startByTeacher($teacher, $user, $request->validated())))->response()->setStatusCode(201);
    }

    public function show(Request $request, int $id): ThreadDetailResource
    {
        $this->teacher($request);
        /** @var User $user */
        $user = $request->user();

        return new ThreadDetailResource($this->messages->open($user, null, $id));
    }

    public function reply(ReplyRequest $request, int $id): JsonResponse
    {
        $teacher = $this->teacher($request);
        /** @var User $user */
        $user = $request->user();
        $thread = $this->messages->replyAsTeacher($teacher, $user, $id, $request->string('body')->toString());

        return (new ThreadDetailResource($thread))->response()->setStatusCode(201);
    }
}
