<?php

namespace Database\Seeders;

use App\Enums\DiscountCalc;
use App\Enums\DiscountKind;
use App\Enums\FineCalc;
use App\Models\AcademicSession;
use App\Models\Discount;
use App\Models\FeeInvoice;
use App\Models\FeeStructure;
use App\Models\FeeType;
use App\Models\FineRule;
use App\Models\SchoolClass;
use App\Models\StudentDiscount;
use App\Models\StudentEnrollment;
use App\Models\User;
use App\Services\Fees\FeeStructureService;
use App\Services\Fees\InvoiceGenerator;
use App\Services\Fees\PaymentService;
use App\Support\Money;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Artisan;

/**
 * Local-only sample data for B6 fees: Class 6 amounts, a scholarship, a late fine for tuition, invoices for
 * last month (overdue) and this month, one approved partial payment and one payment waiting for approval.
 * Run after StudentDemoSeeder and FeeSeeder. No e-mails are queued.
 */
class FeeDemoSeeder extends Seeder
{
    public function run(InvoiceGenerator $generator, PaymentService $payments): void
    {
        $session = AcademicSession::current();
        $six = SchoolClass::query()->where('level', 6)->first();
        $types = FeeType::query()->get()->keyBy('code');
        $actor = User::query()->adminSide()->orderBy('id')->first();

        if ($session === null || $six === null || $actor === null || ! $types->has('TUI') || FeeStructure::query()->exists()) {
            return;
        }

        foreach ([['TUI', '1200.00', $six->id, 10], ['SES', '2500.00', $six->id, null], ['EXAM', '300.00', null, null], ['ADM', '5000.00', null, null]] as [$code, $amount, $classId, $dueDay]) {
            FeeStructure::query()->create([
                'academic_session_id' => $session->id, 'fee_type_id' => $types[$code]->id, 'school_class_id' => $classId,
                'scope_key' => FeeStructureService::scopeKey($classId, null), 'amount' => $amount, 'due_day' => $dueDay,
            ]);
        }

        $scholarship = Discount::query()->firstOrCreate(
            ['name' => 'Merit Scholarship'],
            ['name_bn' => 'মেধা বৃত্তি', 'kind' => DiscountKind::Scholarship, 'calc' => DiscountCalc::Percent, 'value' => '25.00'],
        );
        FineRule::query()->create(['fee_type_id' => $types['TUI']->id, 'calc' => FineCalc::PerDay, 'amount' => '10.00', 'grace_days' => 5, 'max_amount' => '200.00']);

        $enrollments = StudentEnrollment::query()->where('academic_session_id', $session->id)->where('school_class_id', $six->id)->orderBy('id')->get();

        if ($enrollments->isEmpty()) {
            return;
        }

        StudentDiscount::query()->create([
            'student_id' => $enrollments->last()->student_id, 'discount_id' => $scholarship->id, 'fee_type_id' => $types['TUI']->id,
            'academic_session_id' => $session->id, 'remarks' => 'Top of the class', 'approved_by' => $actor->id,
        ]);

        $last = now()->startOfMonth()->subMonth();
        $generator->generate($this->bill($session->id, $six->id, [$types['TUI']->id, $types['SES']->id], $last->format('Y-m'), $last->toDateString(), $last->copy()->day(10)->toDateString()), $actor);
        $generator->generate($this->bill($session->id, $six->id, [$types['TUI']->id], now()->format('Y-m'), now()->startOfMonth()->toDateString(), now()->endOfMonth()->toDateString()), $actor);

        // Late fines of the overdue month.
        Artisan::call('fees:apply-fines');
        $this->payments($payments, $actor, $enrollments->pluck('student_id')->take(2)->all());
    }

    /**
     * @param  array<int, int>  $typeIds
     * @return array<string, mixed>
     */
    private function bill(int $sessionId, int $classId, array $typeIds, string $month, string $issue, string $due): array
    {
        return [
            'academic_session_id' => $sessionId, 'school_class_id' => $classId, 'fee_type_ids' => $typeIds,
            'billing_month' => $month, 'issue_date' => $issue, 'due_date' => $due,
        ];
    }

    /**
     * The first student pays half of what is due in cash; the second has a bKash payment waiting.
     *
     * @param  array<int, int>  $studentIds
     */
    private function payments(PaymentService $payments, User $actor, array $studentIds): void
    {
        foreach ($studentIds as $index => $studentId) {
            $due = Money::toCents((string) FeeInvoice::query()->where('student_id', $studentId)->sum('due_total'));

            if ($due <= 0) {
                continue;
            }

            $data = ['student_id' => $studentId, 'payment_date' => now()->toDateString(), 'amount' => Money::fromCents(intdiv($due, 2))];

            if ($index === 0) {
                $payments->create($data + ['method' => 'cash'], $actor, approveNow: true, notify: false);
            } else {
                $payments->create($data + ['method' => 'bkash', 'transaction_ref' => 'DEMO9X4K2L'], $actor);
            }
        }
    }
}
