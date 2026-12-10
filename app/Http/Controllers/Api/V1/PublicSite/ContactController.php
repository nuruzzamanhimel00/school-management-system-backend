<?php

namespace App\Http\Controllers\Api\V1\PublicSite;

use App\Http\Controllers\Controller;
use App\Http\Requests\PublicSite\ContactRequest;
use App\Services\Website\ContactMessageService;
use Illuminate\Http\JsonResponse;

class ContactController extends Controller
{
    public function __construct(private readonly ContactMessageService $messages) {}

    public function store(ContactRequest $request): JsonResponse
    {
        $this->messages->receive($request->validated(), $request->ip());

        return response()->json(['data' => ['received' => true]], 201);
    }
}
