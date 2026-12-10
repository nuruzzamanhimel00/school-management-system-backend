<?php

namespace App\Console\Commands;

use App\Enums\InvoiceStatus;
use App\Models\FeeInvoice;
use App\Services\Fees\InvoiceLedger;
use App\Support\Money;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Brings the late fine of every overdue invoice up to today. Scheduled daily.
 */
#[Signature('fees:apply-fines')]
#[Description('Apply late fines to overdue fee invoices')]
class ApplyFeeFines extends Command
{
    public function handle(InvoiceLedger $ledger): int
    {
        $changed = 0;

        FeeInvoice::query()
            ->whereIn('status', [InvoiceStatus::Unpaid, InvoiceStatus::Partial])
            ->where('fine_waived', false)
            ->whereDate('due_date', '<', now()->toDateString())
            ->select(['id', 'student_id'])
            ->chunkById(200, function ($invoices) use ($ledger, &$changed): void {
                foreach ($invoices as $row) {
                    DB::transaction(function () use ($ledger, $row, &$changed): void {
                        $ledger->lockStudent($row->student_id);
                        $invoice = FeeInvoice::query()->lockForUpdate()->findOrFail($row->id);
                        $before = Money::toCents($invoice->fine_total);
                        $ledger->refreshFine($invoice, now());
                        $changed += Money::toCents($invoice->fine_total) !== $before ? 1 : 0;
                    });
                }
            });

        $this->info("Updated the fine of $changed invoice(s).");

        return self::SUCCESS;
    }
}
