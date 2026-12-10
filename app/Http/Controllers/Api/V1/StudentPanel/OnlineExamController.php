<?php

namespace App\Http\Controllers\Api\V1\StudentPanel;

use App\Http\Controllers\Api\V1\StudentPanelController;
use App\Http\Requests\OnlineExams\AnswersRequest;
use App\Services\OnlineExams\AttemptService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class OnlineExamController extends StudentPanelController
{
    public function index(Request $request, AttemptService $attempts): JsonResponse
    {
        return $this->data($attempts->listFor($this->student($request)));
    }

    public function show(Request $request, AttemptService $attempts, int $id): JsonResponse
    {
        return $this->data($attempts->detailFor($this->student($request), $id));
    }

    public function start(Request $request, AttemptService $attempts, int $id): JsonResponse
    {
        return $this->data($attempts->start($this->student($request), $id));
    }

    public function paper(Request $request, AttemptService $attempts, int $id): JsonResponse
    {
        return $this->data($attempts->paper($this->student($request), $id));
    }

    public function answers(AnswersRequest $request, AttemptService $attempts, int $id): JsonResponse
    {
        return $this->data($attempts->save($this->student($request), $id, $request->answers()));
    }

    public function submit(AnswersRequest $request, AttemptService $attempts, int $id): JsonResponse
    {
        return $this->data($attempts->submit($this->student($request), $id, $request->answers()));
    }

    public function result(Request $request, AttemptService $attempts, int $id): JsonResponse
    {
        return $this->data($attempts->result($this->student($request), $id));
    }

    /**
     * @param  array<array-key, mixed>  $data
     */
    private function data(array $data): JsonResponse
    {
        return response()->json(['data' => $data]);
    }
}
