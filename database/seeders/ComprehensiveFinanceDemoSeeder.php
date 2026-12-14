<?php

namespace Database\Seeders;

use App\Enums\DiscountCalc;
use App\Enums\DiscountKind;
use App\Enums\ExpenseCategory;
use App\Enums\FineCalc;
use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Enums\SalaryAdjustmentType;
use App\Models\AcademicSession;
use App\Models\Discount;
use App\Models\Expense;
use App\Models\FeeInvoice;
use App\Models\FeeStructure;
use App\Models\FeeType;
use App\Models\FineRule;
use App\Models\Payment;
use App\Models\Refund;
use App\Models\SalaryAdjustment;
use App\Models\SalarySheet;
use App\Models\SalaryStructure;
use App\Models\SchoolClass;
use App\Models\Student;
use App\Models\StudentDiscount;
use App\Models\StudentEnrollment;
use App\Models\StudentFeeOverride;
use App\Models\Teacher;
use App\Models\User;
use App\Services\Fees\FeeStructureService;
use App\Services\Fees\InvoiceGenerator;
use App\Services\Fees\PaymentService;
use App\Services\Fees\RefundService;
use App\Services\Salary\SalaryAdjustmentService;
use App\Services\Salary\SalarySheetService;
use App\Support\Money;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Artisan;

/**
 * Expands fee structures, discounts, fine rules, fee overrides, multi-class invoices,
 * varied payments (cash/bKash/Nagad/bank across pending/verified/approved/rejected),
 * refunds (requested/approved/rejected/paid), 18+ expenses, and current-month payroll.
 * Safe to run repeatedly.
 */
class ComprehensiveFinanceDemoSeeder extends Seeder
{
    public function run(
        InvoiceGenerator $generator,
        PaymentService $payments,
        RefundService $refunds,
        SalaryAdjustmentService $adjustments,
        SalarySheetService $sheets,
    ): void {
        $session = AcademicSession::current();
        $admin = User::query()->where('email', 'admin@school.test')->first();

        if ($session === null || $admin === null) {
            return;
        }

        $this->seedFeeStructuresAndRules($session, $admin);
        $this->seedMultiClassInvoices($session, $generator, $admin);
        $this->seedPaymentsAndRefunds($payments, $refunds, $admin);
        $this->seedExpenses($admin);
        $this->seedCurrentMonthPayroll($adjustments, $sheets, $admin);
    }

    private function seedFeeStructuresAndRules(AcademicSession $session, User $admin): void
    {
        $types = FeeType::query()->get()->keyBy('code');

        foreach ([7 => '1400.00', 8 => '1500.00', 9 => '1800.00', 10 => '2000.00'] as $level => $tuition) {
            $class = SchoolClass::query()->where('level', $level)->first();
            if ($class === null) {
                continue;
            }

            foreach ([['TUI', $tuition, 10], ['SES', '3000.00', null], ['LAB', '600.00', null]] as [$code, $amount, $dueDay]) {
                if (! $types->has($code)) {
                    continue;
                }

                FeeStructure::query()->firstOrCreate(
                    [
                        'academic_session_id' => $session->id,
                        'fee_type_id' => $types[$code]->id,
                        'scope_key' => FeeStructureService::scopeKey($class->id, null),
                    ],
                    [
                        'school_class_id' => $class->id,
                        'amount' => $amount,
                        'due_day' => $dueDay,
                        'is_active' => true,
                    ],
                );
            }
        }

        // Additional discounts & fine rule
        $sibling = Discount::query()->firstOrCreate(
            ['name' => 'Sibling Discount'],
            ['name_bn' => 'ভাই-বোন ছাড়', 'kind' => DiscountKind::Discount->value, 'calc' => DiscountCalc::Fixed->value, 'value' => '300.00', 'is_active' => true],
        );
        $waiver = Discount::query()->firstOrCreate(
            ['name' => 'Financial Aid Waiver'],
            ['name_bn' => 'আর্থিক সহায়তা মওকুফ', 'kind' => DiscountKind::Waiver->value, 'calc' => DiscountCalc::Percent->value, 'value' => '50.00', 'is_active' => true],
        );
        Discount::query()->firstOrCreate(
            ['name' => 'Staff Ward Concession'],
            ['name_bn' => 'কর্মচারী সন্তান ছাড়', 'kind' => DiscountKind::Discount->value, 'calc' => DiscountCalc::Percent->value, 'value' => '40.00', 'is_active' => true],
        );

        if ($types->has('SES')) {
            FineRule::query()->firstOrCreate(
                ['fee_type_id' => $types['SES']->id],
                ['calc' => FineCalc::Fixed->value, 'amount' => '100.00', 'grace_days' => 7, 'max_amount' => '100.00', 'is_active' => true],
            );
        }

        if ($types->has('TUI')) {
            $s2 = Student::query()->where('student_uid', 'STD-2026-00007')->first();
            $s3 = Student::query()->where('student_uid', 'STD-2026-00017')->first();

            if ($s2 !== null) {
                StudentDiscount::query()->firstOrCreate(
                    ['student_id' => $s2->id, 'discount_id' => $sibling->id, 'academic_session_id' => $session->id],
                    ['fee_type_id' => $types['TUI']->id, 'remarks' => 'Sibling enrolled in Class 6', 'approved_by' => $admin->id],
                );
            }

            if ($s3 !== null) {
                StudentDiscount::query()->firstOrCreate(
                    ['student_id' => $s3->id, 'discount_id' => $waiver->id, 'academic_session_id' => $session->id],
                    ['fee_type_id' => $types['TUI']->id, 'remarks' => 'Approved by scholarship committee', 'approved_by' => $admin->id],
                );
            }

            // Student fee overrides (2 records)
            $overrideStudents = Student::query()->whereIn('student_uid', ['STD-2026-00014', 'STD-2026-00015'])->get();
            foreach ($overrideStudents as $idx => $stu) {
                StudentFeeOverride::query()->firstOrCreate(
                    ['student_id' => $stu->id, 'academic_session_id' => $session->id, 'fee_type_id' => $types['TUI']->id],
                    [
                        'amount' => $idx === 0 ? '900.00' : '1100.00',
                        'reason' => $idx === 0 ? 'Special principal fee concession' : 'Half-tuition assistance',
                        'created_by' => $admin->id,
                    ],
                );
            }
        }
    }

    private function seedMultiClassInvoices(AcademicSession $session, InvoiceGenerator $generator, User $admin): void
    {
        $types = FeeType::query()->get()->keyBy('code');

        if (! $types->has('TUI') || ! $types->has('SES')) {
            return;
        }

        $last = now()->startOfMonth()->subMonth();

        foreach ([7, 8, 9, 10] as $level) {
            $class = SchoolClass::query()->where('level', $level)->first();
            if ($class === null) {
                continue;
            }

            $generator->generate([
                'academic_session_id' => $session->id,
                'school_class_id' => $class->id,
                'fee_type_ids' => [$types['TUI']->id, $types['SES']->id],
                'billing_month' => $last->format('Y-m'),
                'issue_date' => $last->toDateString(),
                'due_date' => $last->copy()->day(10)->toDateString(),
            ], $admin);

            $generator->generate([
                'academic_session_id' => $session->id,
                'school_class_id' => $class->id,
                'fee_type_ids' => [$types['TUI']->id],
                'billing_month' => now()->format('Y-m'),
                'issue_date' => now()->startOfMonth()->toDateString(),
                'due_date' => now()->endOfMonth()->toDateString(),
            ], $admin);
        }

        Artisan::call('fees:apply-fines');
    }

    private function seedPaymentsAndRefunds(PaymentService $payments, RefundService $refunds, User $admin): void
    {
        // Only add our extended demo payments if fewer than 6 payments exist
        if (Payment::query()->count() < 6) {
            $studentsWithDues = FeeInvoice::query()
                ->where('due_total', '>', 0)
                ->orderBy('id')
                ->pluck('student_id')
                ->unique()
                ->values();

            $scenarios = [
                // offset, method, refPrefix, action (approved_full | approved_partial | verified | pending | rejected)
                [2, PaymentMethod::Bkash, 'BKASH-DEMO-01', 'approved_full'],
                [3, PaymentMethod::Nagad, 'NAGAD-DEMO-02', 'approved_partial'],
                [4, PaymentMethod::Bank, 'BANK-DEMO-03', 'approved_full'],
                [5, PaymentMethod::Cash, null, 'approved_partial'],
                [6, PaymentMethod::Rocket, 'RCKT-DEMO-05', 'verified'],
                [7, PaymentMethod::Bkash, 'BKASH-DEMO-06', 'pending'],
                [8, PaymentMethod::Nagad, 'NAGAD-DEMO-07', 'rejected'],
                [9, PaymentMethod::Bank, 'BANK-DEMO-08', 'approved_full'],
            ];

            foreach ($scenarios as [$idx, $method, $ref, $mode]) {
                $studentId = $studentsWithDues->get($idx) ?? $studentsWithDues->get($idx % max(1, $studentsWithDues->count()));
                if ($studentId === null) {
                    continue;
                }

                if ($ref !== null && Payment::query()->where('transaction_ref', $ref)->exists()) {
                    continue;
                }

                $dueCents = Money::toCents((string) FeeInvoice::query()->where('student_id', $studentId)->sum('due_total'));
                if ($dueCents <= 0) {
                    continue;
                }

                $payCents = str_ends_with($mode, 'full') ? $dueCents : max(10000, intdiv($dueCents, 2));
                $payCents = min($payCents, $dueCents);

                $payload = [
                    'student_id' => $studentId,
                    'payment_date' => now()->subDays($idx)->toDateString(),
                    'amount' => Money::fromCents($payCents),
                    'method' => $method->value,
                    'transaction_ref' => $ref,
                    'bank_name' => $method === PaymentMethod::Bank ? 'Islami Bank Bangladesh PLC' : null,
                    'note' => "Demo payment ({$mode})",
                ];

                $payment = $payments->create($payload, $admin, approveNow: str_starts_with($mode, 'approved'), notify: false);

                if ($mode === 'verified') {
                    $payments->verify($payment->id, $admin);
                } elseif ($mode === 'rejected') {
                    $payments->reject($payment->id, 'Transaction reference did not match bank statement.', $admin);
                }
            }
        }

        // Seed 3 refunds against approved allocated payments (`requested`, `approved`, `rejected`)
        if (! Refund::query()->exists()) {
            $approvedPayments = Payment::query()
                ->with('allocations')
                ->where('status', PaymentStatus::Approved->value)
                ->whereHas('allocations')
                ->orderBy('id')
                ->take(3)
                ->get();

            foreach ($approvedPayments as $rIdx => $payment) {
                $alloc = $payment->allocations->first();
                if ($alloc === null) {
                    continue;
                }

                $allocCents = Money::toCents((string) $alloc->amount);
                $reqCents = min($allocCents, max(5000, intdiv($allocCents, 4)));
                if ($reqCents <= 0) {
                    continue;
                }

                $refund = $refunds->request([
                    'payment_id' => $payment->id,
                    'fee_invoice_id' => $alloc->fee_invoice_id,
                    'amount' => Money::fromCents($reqCents),
                    'reason' => ['Duplicate fee deposit adjustment', 'Scholarship retroactive credit', 'Unverified guardian reversal request'][$rIdx],
                ], $admin);

                if ($rIdx === 1) {
                    $refunds->approve($refund->id, $admin);
                } elseif ($rIdx === 2) {
                    $refunds->reject($refund->id, 'Original payment already verified and utilized.');
                }
            }
        }
    }

    private function seedExpenses(User $admin): void
    {
        $items = [
            ['Internet and fiber broadband bill', ExpenseCategory::Utilities, 3500, 'bkash'],
            ['Generator diesel and servicing', ExpenseCategory::Utilities, 4200, 'cash'],
            ['Water supply pump maintenance', ExpenseCategory::Maintenance, 2800, 'cash'],
            ['Science lab glassware and reagents', ExpenseCategory::Supplies, 6750, 'bank'],
            ['A4 printing paper and toner cartridges', ExpenseCategory::Supplies, 4600, 'cash'],
            ['Library reference books purchase', ExpenseCategory::Supplies, 9200, 'bank'],
            ['Classroom ceiling fan replacement', ExpenseCategory::Maintenance, 5400, 'cash'],
            ['Annual sports day trophies and medals', ExpenseCategory::Events, 11500, 'bank'],
            ['Cultural programme stage lighting', ExpenseCategory::Events, 7800, 'cash'],
            ['School microbus fuel and toll', ExpenseCategory::Transport, 6100, 'cash'],
            ['Campus garden and sanitation supplies', ExpenseCategory::Other, 2300, 'cash'],
            ['Exam answer booklet printing', ExpenseCategory::Supplies, 8900, 'bank'],
            ['Computer lab UPS battery replacement', ExpenseCategory::Maintenance, 7400, 'bank'],
            ['Drinking water filter cartridges', ExpenseCategory::Utilities, 1950, 'cash'],
            ['First aid kit restocking', ExpenseCategory::Other, 1600, 'cash'],
        ];

        foreach ($items as $idx => [$title, $cat, $amount, $method]) {
            Expense::query()->firstOrCreate(
                ['title' => $title],
                [
                    'category' => $cat->value,
                    'amount' => $amount,
                    'expense_date' => now()->subDays(($idx % 20) + 1)->toDateString(),
                    'method' => $method,
                    'note' => 'Verified office voucher #VCH-2026-'.str_pad((string) ($idx + 10), 3, '0', STR_PAD_LEFT),
                    'created_by' => $admin->id,
                ],
            );
        }
    }

    private function seedCurrentMonthPayroll(SalaryAdjustmentService $adjustments, SalarySheetService $sheets, User $admin): void
    {
        $currentMonth = now()->format('Y-m');
        $teachers = Teacher::query()->where('employment_status', 'active')->orderBy('employee_id')->get();

        // Ensure all active teachers have salary structures so payroll generates across all 12
        foreach ($teachers as $idx => $teacher) {
            if (! SalaryStructure::query()->where('teacher_id', $teacher->id)->exists()) {
                $basic = 22000 + ($idx % 4) * 2000;
                SalaryStructure::query()->create([
                    'teacher_id' => $teacher->id,
                    'basic_salary' => $basic,
                    'house_rent' => $basic * 0.4,
                    'medical_allowance' => 1500,
                    'other_allowance' => 500,
                    'effective_from' => now()->startOfYear()->toDateString(),
                ]);
            }
        }

        // Seed 4 salary adjustments for current month (skip if current month sheet already locked)
        if (! SalaryAdjustment::query()->where('month', $currentMonth)->exists()) {
            $adjSpecs = [
                [0, SalaryAdjustmentType::Bonus, '2500.00', 'Extra exam invigilation allowance'],
                [1, SalaryAdjustmentType::FestivalBonus, '5000.00', 'Term academic excellence bonus'],
                [2, SalaryAdjustmentType::Deduction, '600.00', 'Half-day unpaid leave adjustment'],
                [3, SalaryAdjustmentType::Bonus, '1800.00', 'Science club mentoring honorarium'],
            ];

            foreach ($adjSpecs as [$tIdx, $type, $amount, $reason]) {
                $teacher = $teachers->get($tIdx);
                if ($teacher === null) {
                    continue;
                }

                $sheetLocked = SalarySheet::query()
                    ->where('teacher_id', $teacher->id)
                    ->where('month', $currentMonth)
                    ->whereIn('status', ['approved', 'paid'])
                    ->exists();

                if (! $sheetLocked) {
                    $adjustments->create([
                        'teacher_id' => $teacher->id,
                        'month' => $currentMonth,
                        'type' => $type->value,
                        'amount' => $amount,
                        'reason' => $reason,
                    ], $admin);
                }
            }
        }

        // Generate current month salary sheets (if not generated yet) and approve half so both Generated & Approved statuses are testable
        if (! SalarySheet::query()->where('month', $currentMonth)->exists()) {
            $sheets->generate($currentMonth, null);
            $generatedIds = SalarySheet::query()->where('month', $currentMonth)->orderBy('id')->take(4)->pluck('id')->map(fn ($id) => (int) $id)->all();
            if ($generatedIds !== []) {
                $sheets->approve($generatedIds, $admin);
            }
        }
    }
}
