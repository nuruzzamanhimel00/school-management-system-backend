<?php

namespace App\Http\Controllers\Api\V1\Admin\Fees;

use App\Http\Controllers\Controller;
use App\Http\Requests\Fees\RemindRequest;
use App\Http\Resources\Fees\FeeBrief;
use App\Http\Resources\Fees\FeeViews;
use App\Models\Student;
use App\Models\StudentEnrollment;
use App\Services\Fees\StudentFeeService;
use App\Support\Money;
use App\Support\Pagination;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Fee history of one student, the dues list, reminders and the headline figures.
 */
class FeeReportController extends Controller
{
    public function __construct(private readonly StudentFeeService $fees) {}

    public function student(FeeViews $views, int $student): JsonResponse
    {
        return response()->json(['data' => $views->history(Student::query()->findOrFail($student), false)]);
    }

    public function dues(Request $request): JsonResponse
    {
        [$page, $totals] = $this->fees->dues(
            (array) $request->input('filter', []),
            $request->string('search')->toString() ?: null,
            Pagination::perPage($request),
        );

        $rows = collect($page->items());
        $students = Student::query()->withTrashed()->whereIn('id', $rows->pluck('student_id'))->get()->keyBy('id');
        $enrollments = StudentEnrollment::query()->with(['schoolClass', 'section'])->whereIn('id', $rows->pluck('enrollment_id'))->get()->keyBy('id');

        $data = $rows->map(function (\stdClass $row) use ($students, $enrollments): array {
            $enrollment = $enrollments->get($row->enrollment_id);

            return [
                'student' => FeeBrief::student($students->get($row->student_id)),
                'class' => $enrollment === null ? null : FeeBrief::ref($enrollment->schoolClass),
                'section' => $enrollment === null ? null : ['id' => $enrollment->section->id, 'name' => $enrollment->section->name],
                'roll_no' => $enrollment?->roll_no,
                'invoices' => (int) $row->invoices,
                'due' => Money::fromCents(Money::toCents($row->due)),
                'overdue' => Money::fromCents(Money::toCents($row->overdue)),
                'oldest_due_date' => substr((string) $row->oldest_due_date, 0, 10),
            ];
        });

        return response()->json([
            'data' => $data->values()->all(),
            'meta' => [
                'current_page' => $page->currentPage(),
                'last_page' => $page->lastPage(),
                'per_page' => $page->perPage(),
                'total' => $page->total(),
                'totals' => $totals,
            ],
        ]);
    }

    public function remind(RemindRequest $request): JsonResponse
    {
        return response()->json(['data' => ['queued' => $this->fees->remind(array_map('intval', $request->validated()['student_ids']))]]);
    }

    public function summary(): JsonResponse
    {
        return response()->json(['data' => $this->fees->summary()]);
    }
}
