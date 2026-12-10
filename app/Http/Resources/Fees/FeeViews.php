<?php

namespace App\Http\Resources\Fees;

use App\Http\Resources\Results\InstitutionBrief;
use App\Models\Payment;
use App\Models\Student;
use App\Models\StudentEnrollment;
use App\Services\Fees\PaymentService;
use App\Services\Fees\StudentFeeService;

/**
 * The composed responses shared by the admin, student and parent endpoints: fee history and receipt.
 */
class FeeViews
{
    public function __construct(
        private readonly StudentFeeService $fees,
        private readonly PaymentService $payments,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function history(Student $student, bool $panel): array
    {
        $history = $this->fees->history($student, $panel);
        $data = [
            'student' => $this->student($student, $this->fees->enrollment($student)),
            'summary' => $history['summary'],
            'invoices' => InvoiceBriefResource::collection($history['invoices']),
            'payments' => PaymentResource::collection($history['payments']),
        ];

        if (! $panel) {
            $data['overrides'] = FeeOverrideResource::collection($this->fees->overrides($student));
            $data['discounts'] = StudentDiscountResource::collection($this->fees->discounts($student));
        }

        return $data;
    }

    /**
     * @return array<string, mixed>
     */
    public function receipt(Payment $payment): array
    {
        $payment = $this->payments->find($payment->id);
        $receipt = $this->fees->receipt($payment);

        return [
            'institution' => InstitutionBrief::make(),
            'payment' => new PaymentResource($payment),
            'student' => $this->student($payment->student, $receipt['enrollment']),
            'lines' => $receipt['lines'],
            'balance_due' => $receipt['balance_due'],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function student(Student $student, ?StudentEnrollment $enrollment): array
    {
        return FeeBrief::student($student) + [
            'class' => $enrollment === null ? null : FeeBrief::ref($enrollment->schoolClass),
            'section' => $enrollment === null ? null : ['id' => $enrollment->section->id, 'name' => $enrollment->section->name],
            'roll_no' => $enrollment?->roll_no,
        ];
    }
}
