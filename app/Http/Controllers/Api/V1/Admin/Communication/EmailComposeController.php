<?php

namespace App\Http\Controllers\Api\V1\Admin\Communication;

use App\Http\Controllers\Controller;
use App\Http\Requests\Notices\ComposeEmailRequest;
use App\Services\Mail\EmailComposer;
use Illuminate\Http\JsonResponse;

class EmailComposeController extends Controller
{
    public function __construct(private readonly EmailComposer $composer) {}

    public function store(ComposeEmailRequest $request): JsonResponse
    {
        return response()->json(['data' => ['queued' => $this->composer->send($request->validated())]], 202);
    }
}
