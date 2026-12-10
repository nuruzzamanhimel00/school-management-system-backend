<?php

namespace App\Services\Fees;

use App\Enums\DiscountCalc;
use App\Enums\EnrollmentStatus;
use App\Enums\FeeFrequency;
use App\Enums\InvoiceStatus;
use App\Enums\StudentStatus;
use App\Models\FeeInvoice;
use App\Models\FeeInvoiceItem;
use App\Models\FeeStructure;
use App\Models\FeeType;
use App\Models\StudentDiscount;
use App\Models\StudentEnrollment;
use App\Models\StudentFeeOverride;
use App\Models\User;
use App\Support\ActivityLogger;
use App\Support\Money;
use App\Support\NumberGenerator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Bills a class, section or student: works out each student's amount (override, then the most specific
 * structure), subtracts discounts, skips what was already billed and applies advance money.
 *
 * @phpstan-type Line array{type: FeeType, amount: int, discount: int}
 * @phpstan-type Plan array{enrollment: StudentEnrollment, lines: list<Line>, reason: string}
 */
class InvoiceGenerator
{
    private const SKIPPED_LIMIT = 100;

    public function __construct(
        private readonly InvoiceLedger $ledger,
        private readonly NumberGenerator $numbers,
        private readonly ActivityLogger $logger,
    ) {}

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public function preview(array $data): array
    {
        return $this->summary($this->plan($data, $this->enrollments($data)));
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed> the preview figures plus `created` and `advance_applied`
     */
    public function generate(array $data, ?User $actor): array
    {
        return DB::transaction(function () use ($data, $actor): array {
            $enrollments = $this->enrollments($data);

            foreach ($enrollments->pluck('student_id')->unique()->sort() as $studentId) {
                $this->ledger->lockStudent((int) $studentId);
            }

            // Read what is already billed only after the locks are held.
            $plan = $this->plan($data, $enrollments);
            $created = 0;
            $advance = 0;

            foreach ($plan as $row) {
                if ($row['lines'] === []) {
                    continue;
                }

                $advance += $this->ledger->applyAdvance($this->createInvoice($data, $row['enrollment'], $row['lines'], $actor));
                $created++;
            }

            if ($created > 0) {
                $this->logger->log('fees', 'invoices_generated', null, "Generated $created invoices", ['billing_month' => $data['billing_month'] ?? null, 'fee_type_ids' => $data['fee_type_ids']]);
            }

            return $this->summary($plan) + ['created' => $created, 'advance_applied' => Money::fromCents($advance)];
        });
    }

    /**
     * @param  array<string, mixed>  $data
     * @return Collection<int, StudentEnrollment>
     */
    private function enrollments(array $data): Collection
    {
        $query = StudentEnrollment::query()->with('student')
            ->where('academic_session_id', $data['academic_session_id'])
            ->where('status', EnrollmentStatus::Active)
            ->whereHas('student', fn (Builder $q) => $q->whereNull('deleted_at')->where('status', StudentStatus::Active));

        foreach (['school_class_id', 'section_id', 'student_id'] as $column) {
            if (! empty($data[$column])) {
                $query->where($column, $data[$column]);
            }
        }

        return $query->orderBy('school_class_id')->orderBy('section_id')->orderBy('roll_no')->orderBy('id')->get();
    }

    /**
     * @param  array<string, mixed>  $data
     * @param  Collection<int, StudentEnrollment>  $enrollments
     * @return list<Plan>
     */
    private function plan(array $data, Collection $enrollments): array
    {
        $types = FeeType::query()->whereIn('id', $data['fee_type_ids'])->orderBy('id')->get();
        $studentIds = $enrollments->pluck('student_id')->all();
        $session = (int) $data['academic_session_id'];

        $structures = [];

        foreach (FeeStructure::query()->where('academic_session_id', $session)->whereIn('fee_type_id', $types->modelKeys())->where('is_active', true)->get() as $structure) {
            $structures[$structure->fee_type_id][$structure->scope_key] = Money::toCents($structure->amount);
        }

        $overrides = [];

        foreach (StudentFeeOverride::query()->where('academic_session_id', $session)->whereIn('student_id', $studentIds)->get() as $override) {
            $overrides[$override->student_id][$override->fee_type_id] = Money::toCents($override->amount);
        }

        $discounts = StudentDiscount::query()->with('discount')
            ->where('academic_session_id', $session)->whereIn('student_id', $studentIds)
            ->whereHas('discount', fn (Builder $q) => $q->where('is_active', true))
            ->where(fn (Builder $q) => $q->whereNull('valid_from')->orWhereDate('valid_from', '<=', $data['issue_date']))
            ->where(fn (Builder $q) => $q->whereNull('valid_to')->orWhereDate('valid_to', '>=', $data['issue_date']))
            ->get()->groupBy('student_id');

        $billed = $this->billed($data, $types, $studentIds);
        $plan = [];

        foreach ($enrollments as $enrollment) {
            $lines = [];
            $reason = 'no_amount';

            foreach ($types as $type) {
                if (isset($billed[$enrollment->student_id.':'.$type->id])) {
                    $reason = 'already_billed';

                    continue;
                }

                $amount = $overrides[$enrollment->student_id][$type->id] ?? $this->structureAmount($structures[$type->id] ?? [], $enrollment);

                if ($amount === null || $amount <= 0) {
                    continue;
                }

                $applicable = [];

                foreach ($discounts->get($enrollment->student_id) ?? [] as $granted) {
                    if ($granted->fee_type_id === null || $granted->fee_type_id === $type->id) {
                        // Percent values are hundredths of a percent, which is what toCents() yields.
                        $applicable[] = [$granted->discount->calc, Money::toCents($granted->discount->value)];
                    }
                }

                /** @var array<int, array{0: DiscountCalc, 1: int}> $applicable */
                $lines[] = ['type' => $type, 'amount' => $amount, 'discount' => FeeCalculator::discount($amount, $applicable)];
            }

            $plan[] = ['enrollment' => $enrollment, 'lines' => $lines, 'reason' => $reason];
        }

        return $plan;
    }

    /**
     * "student:fee type" pairs that must not be billed again (cancelled invoices do not count).
     *
     * @param  array<string, mixed>  $data
     * @param  Collection<int, FeeType>  $types
     * @param  array<int, int>  $studentIds
     * @return array<string, true>
     */
    private function billed(array $data, Collection $types, array $studentIds): array
    {
        $billed = [];

        foreach ($types as $type) {
            $students = FeeInvoice::query()
                ->whereIn('student_id', $studentIds)
                ->where('status', '!=', InvoiceStatus::Cancelled)
                ->whereHas('items', fn (Builder $q) => $q->where('fee_type_id', $type->id));

            match ($type->frequency) {
                FeeFrequency::Monthly => $students->where('billing_month', $data['billing_month'] ?? null),
                FeeFrequency::Yearly => $students->where('academic_session_id', $data['academic_session_id']),
                FeeFrequency::OneTime => $students,
                FeeFrequency::PerExam, FeeFrequency::Other => $students->whereDate('issue_date', $data['issue_date']),
            };

            foreach ($students->pluck('student_id') as $studentId) {
                $billed[$studentId.':'.$type->id] = true;
            }
        }

        return $billed;
    }

    /**
     * @param  array<string, int>  $byScope  "{class|0}:{group|0}" => paisa
     */
    private function structureAmount(array $byScope, StudentEnrollment $enrollment): ?int
    {
        $class = $enrollment->school_class_id;
        $group = $enrollment->academic_group_id;
        $keys = $group === null ? ["$class:0", '0:0'] : ["$class:$group", "$class:0", "0:$group", '0:0'];

        foreach ($keys as $key) {
            if (isset($byScope[$key])) {
                return $byScope[$key];
            }
        }

        return null;
    }

    /**
     * @param  array<string, mixed>  $data
     * @param  list<Line>  $lines
     */
    private function createInvoice(array $data, StudentEnrollment $enrollment, array $lines, ?User $actor): FeeInvoice
    {
        $subtotal = array_sum(array_column($lines, 'amount'));
        $discount = array_sum(array_column($lines, 'discount'));
        $monthly = array_filter($lines, fn (array $line): bool => $line['type']->frequency === FeeFrequency::Monthly) !== [];
        $year = substr((string) $data['issue_date'], 0, 4);

        $invoice = new FeeInvoice([
            'invoice_no' => $this->numbers->format('invoice', 'INV', $year, 5),
            'student_id' => $enrollment->student_id,
            'student_enrollment_id' => $enrollment->id,
            'academic_session_id' => $enrollment->academic_session_id,
            'billing_month' => $monthly ? $data['billing_month'] : null,
            'issue_date' => $data['issue_date'],
            'due_date' => $data['due_date'],
            'subtotal' => Money::fromCents($subtotal),
            'discount_total' => Money::fromCents($discount),
            'fine_total' => Money::fromCents(0),
            'total' => Money::fromCents($subtotal - $discount),
            'paid_total' => Money::fromCents(0),
            'due_total' => Money::fromCents($subtotal - $discount),
            'status' => InvoiceStatus::Unpaid,
            'fine_waived' => false,
            'generated_by' => $actor?->id,
        ]);
        // An invoice discounted to zero is born paid.
        $this->ledger->settle($invoice);

        foreach ($lines as $line) {
            FeeInvoiceItem::query()->create([
                'fee_invoice_id' => $invoice->id,
                'fee_type_id' => $line['type']->id,
                'description' => $line['type']->frequency === FeeFrequency::Monthly ? "{$line['type']->name} ({$data['billing_month']})" : $line['type']->name,
                'amount' => Money::fromCents($line['amount']),
                'discount' => Money::fromCents($line['discount']),
                'fine' => Money::fromCents(0),
                'net' => Money::fromCents($line['amount'] - $line['discount']),
            ]);
        }

        return $invoice;
    }

    /**
     * @param  list<Plan>  $plan
     * @return array<string, mixed>
     */
    private function summary(array $plan): array
    {
        $subtotal = 0;
        $discount = 0;
        $billable = 0;
        $skipped = [];

        foreach ($plan as $row) {
            if ($row['lines'] === []) {
                $skipped[] = $row;

                continue;
            }

            $billable++;
            $subtotal += array_sum(array_column($row['lines'], 'amount'));
            $discount += array_sum(array_column($row['lines'], 'discount'));
        }

        return [
            'students' => count($plan),
            'billable' => $billable,
            'subtotal' => Money::fromCents($subtotal),
            'discount_total' => Money::fromCents($discount),
            'total' => Money::fromCents($subtotal - $discount),
            'skipped_count' => count($skipped),
            'skipped' => array_map(fn (array $row): array => [
                'student' => [
                    'id' => $row['enrollment']->student->id,
                    'name' => $row['enrollment']->student->name,
                    'name_bn' => $row['enrollment']->student->name_bn,
                    'student_uid' => $row['enrollment']->student->student_uid,
                ],
                'reason' => $row['reason'],
            ], array_slice($skipped, 0, self::SKIPPED_LIMIT)),
        ];
    }
}
