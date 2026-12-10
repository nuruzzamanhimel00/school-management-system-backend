<?php

namespace App\Http\Controllers\Api\V1\Admin\Salary;

use App\Http\Controllers\Controller;
use App\Http\Requests\Salary\GenerateSalaryRequest;
use App\Http\Requests\Salary\SalaryPaymentRequest;
use App\Http\Resources\Salary\PayslipResource;
use App\Http\Resources\Salary\SalaryPaymentResource;
use App\Http\Resources\Salary\SalarySheetResource;
use App\Http\Resources\Salary\TeacherBrief;
use App\Models\User;
use App\Services\Salary\SalaryPaymentService;
use App\Services\Salary\SalarySheetService;
use App\Support\Pagination;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class SalarySheetController extends Controller
{
    public function __construct(
        private readonly SalarySheetService $sheets,
        private readonly SalaryPaymentService $payments,
    ) {}

    public function index(Request $request): AnonymousResourceCollection
    {
        $filters = $this->filters($request);
        $search = $request->string('search')->toString() ?: null;

        return SalarySheetResource::collection($this->sheets->paginate($filters, $search, Pagination::perPage($request)))
            ->additional(['meta' => ['totals' => $this->sheets->totals($filters, $search)]]);
    }

    public function show(int $id): PayslipResource
    {
        return new PayslipResource($this->sheets->find($id));
    }

    public function generate(GenerateSalaryRequest $request): JsonResponse
    {
        $teacherIds = $request->validated('teacher_ids');
        $result = $this->sheets->generate(
            (string) $request->validated('month'),
            is_array($teacherIds) ? array_values(array_map(intval(...), $teacherIds)) : null,
        );

        $result['skipped'] = array_map(
            fn (array $row): array => ['teacher' => TeacherBrief::make($row['teacher']), 'reason' => $row['reason']],
            $result['skipped'],
        );

        return response()->json(['data' => $result]);
    }

    public function approve(Request $request): JsonResponse
    {
        $data = $request->validate(['ids' => ['required', 'array', 'min:1', 'max:500'], 'ids.*' => ['integer']]);
        /** @var User $actor */
        $actor = $request->user();

        return response()->json(['data' => ['approved' => $this->sheets->approve(array_values(array_map(intval(...), $data['ids'])), $actor)]]);
    }

    public function cancel(Request $request, int $id): SalarySheetResource
    {
        return new SalarySheetResource($this->sheets->cancel($id, (bool) $request->user()?->can('salary.sheets.approve')));
    }

    public function pay(SalaryPaymentRequest $request, int $id): JsonResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        /** @var array{amount: int|float|string, payment_date: string, method: string, reference?: string|null} $data */
        $data = $request->validated();

        $this->payments->pay($id, $data, $actor);

        return (new PayslipResource($this->sheets->find($id)))->response()->setStatusCode(201);
    }

    public function payments(Request $request): AnonymousResourceCollection
    {
        $filters = $this->filters($request);
        $search = $request->string('search')->toString() ?: null;

        return SalaryPaymentResource::collection($this->payments->paginate($filters, $search, Pagination::perPage($request)))
            ->additional(['meta' => ['total_amount' => $this->payments->total($filters, $search)]]);
    }

    /**
     * @return array<string, mixed>
     */
    private function filters(Request $request): array
    {
        $filters = $request->input('filter', []);

        return is_array($filters) ? $filters : [];
    }
}
