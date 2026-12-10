<?php

namespace App\Http\Controllers\Api\V1\Admin\Communication;

use App\Http\Controllers\Controller;
use App\Services\Mail\FailedJobService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Response;

class FailedJobController extends Controller
{
    public function __construct(private readonly FailedJobService $jobs) {}

    public function index(): JsonResponse
    {
        return response()->json($this->jobs->list());
    }

    public function retry(string $uuid): Response
    {
        $this->jobs->retry($uuid);

        return response()->noContent();
    }

    public function destroy(string $uuid): Response
    {
        $this->jobs->delete($uuid);

        return response()->noContent();
    }
}
