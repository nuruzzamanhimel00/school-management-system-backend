<?php

use App\Enums\SystemRole;
use App\Mail\FeeDueMail;
use App\Mail\PaymentConfirmationMail;
use App\Models\EmailLog;
use App\Models\FeeInvoice;
use App\Models\Payment;
use App\Services\Mail\EmailService;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Laravel\Sanctum\Sanctum;

require_once __DIR__.'/helpers.php';

beforeEach(function (): void {
    Queue::fake();
    $this->travelTo('2030-06-01 09:00:00');
});

/** The fee fixture with one June tuition invoice for each student. */
function billedFixture(): array
{
    $fx = feeFixture();
    $fx['admin'] = signInAs(SystemRole::Admin);
    test()->postJson('/api/v1/admin/invoices/generate', billPayload($fx))->assertCreated();
    $fx['invoice'] = FeeInvoice::query()->where('student_id', $fx['first']->student_id)->firstOrFail();

    return $fx;
}

function cashPayload(array $fx, string $amount, array $overrides = []): array
{
    return array_merge(['student_id' => $fx['first']->student_id, 'payment_date' => now()->toDateString(), 'amount' => $amount, 'method' => 'cash'], $overrides);
}

it('records, verifies and approves a partial payment and e-mails a confirmation', function () {
    $fx = billedFixture();
    $fx['first']->student->guardians()->attach(guardianWithChild($fx)['guardian']->id, ['relation' => 'father', 'is_primary' => true, 'can_receive_email' => true]);

    $id = $this->postJson('/api/v1/admin/payments', cashPayload($fx, '400'))->assertCreated()
        ->assertJsonPath('data.status', 'pending')->assertJsonPath('data.receipt_no', null)
        ->assertJsonPath('data.allocations.0.amount', '400.00')->assertJsonPath('data.allocations.0.invoice_due_total', '1000.00')
        ->json('data.id');

    $this->getJson("/api/v1/admin/payments/{$id}/receipt")->assertStatus(409)->assertJsonPath('code', 'payment_not_approved');
    $this->postJson("/api/v1/admin/payments/{$id}/approve")->assertStatus(409)->assertJsonPath('code', 'payment_wrong_status');
    $this->getJson("/api/v1/admin/invoices/{$fx['invoice']->id}")->assertJsonPath('data.pending_total', '400.00')->assertJsonPath('data.paid_total', '0.00');
    $this->postJson("/api/v1/admin/payments/{$id}/verify")->assertOk()->assertJsonPath('data.status', 'verified');
    $this->postJson("/api/v1/admin/payments/{$id}/approve")->assertOk()->assertJsonPath('data.status', 'approved')
        ->assertJsonPath('data.receipt_no', 'RCT-2030-00001');

    $this->getJson("/api/v1/admin/invoices/{$fx['invoice']->id}")->assertJsonPath('data.status', 'partial')
        ->assertJsonPath('data.paid_total', '400.00')->assertJsonPath('data.due_total', '600.00')->assertJsonPath('data.payments.0.amount', '400.00');
    $this->getJson("/api/v1/admin/payments/{$id}/receipt")->assertOk()->assertJsonPath('data.balance_due', '600.00')
        ->assertJsonPath('data.lines.0.amount', '400.00')->assertJsonPath('data.student.roll_no', 1);

    Mail::fake();
    $log = EmailLog::query()->where('type', 'payment_confirmation')->firstOrFail();
    app(EmailService::class)->deliver($log);
    Mail::assertSent(PaymentConfirmationMail::class, fn (PaymentConfirmationMail $mail): bool => $mail->due === '600.00');
});

it('checks the transaction reference, the allocation and the approve-now permission', function () {
    $fx = billedFixture();
    $bkash = cashPayload($fx, '100', ['method' => 'bkash']);

    $this->postJson('/api/v1/admin/payments', $bkash)->assertUnprocessable()->assertJsonValidationErrors('transaction_ref');
    $first = $this->postJson('/api/v1/admin/payments', $bkash + ['transaction_ref' => 'TX1'])->assertCreated()->json('data.id');
    $this->postJson('/api/v1/admin/payments', $bkash + ['transaction_ref' => 'TX1'])->assertUnprocessable()->assertJsonPath('code', 'duplicate_transaction');
    // A rejected payment frees its reference.
    $this->postJson("/api/v1/admin/payments/{$first}/reject", ['reason' => 'Not received'])->assertOk()->assertJsonPath('data.status', 'rejected');
    $this->postJson('/api/v1/admin/payments', $bkash + ['transaction_ref' => 'TX1'])->assertCreated();

    $allocate = fn (string $amount): array => ['allocations' => [['fee_invoice_id' => $fx['invoice']->id, 'amount' => $amount]]];
    $this->postJson('/api/v1/admin/payments', cashPayload($fx, '2000', $allocate('950')))->assertUnprocessable()->assertJsonPath('code', 'allocation_too_high');
    $this->postJson('/api/v1/admin/payments', cashPayload($fx, '100', $allocate('200')))->assertUnprocessable()->assertJsonPath('code', 'allocation_exceeds_amount');

    signInWithPermissions(['fees.payments.read', 'fees.payments.create']);
    $this->postJson('/api/v1/admin/payments', cashPayload($fx, '100', ['approve_now' => true]))->assertForbidden();
});

it('keeps money left over as advance and applies it to the next invoice', function () {
    $fx = billedFixture();

    $this->postJson('/api/v1/admin/payments', cashPayload($fx, '1500', ['approve_now' => true]))->assertCreated()
        ->assertJsonPath('data.status', 'approved')->assertJsonPath('data.allocated_amount', '1000.00')->assertJsonPath('data.advance_amount', '500.00');

    $this->postJson('/api/v1/admin/invoices/generate', billPayload($fx, ['billing_month' => '2030-07', 'issue_date' => '2030-07-01', 'due_date' => '2030-07-10']))
        ->assertCreated()->assertJsonPath('data.advance_applied', '500.00');

    $this->getJson("/api/v1/admin/fees/students/{$fx['first']->student_id}")->assertOk()
        ->assertJsonPath('data.summary.billed', '2000.00')->assertJsonPath('data.summary.paid', '1500.00')
        ->assertJsonPath('data.summary.due', '500.00')->assertJsonPath('data.summary.advance', '0.00')
        ->assertJsonPath('data.invoices.0.status', 'partial')->assertJsonPath('data.overrides', [])->assertJsonPath('data.discounts', []);
});

it('charges the fine as of the payment date', function () {
    $fx = billedFixture();
    tuitionFine($fx);
    $this->travelTo('2030-06-20 10:00:00');

    // Paid on the 14th, recorded on the 20th: two chargeable days.
    $this->postJson('/api/v1/admin/payments', cashPayload($fx, '1040', ['payment_date' => '2030-06-14', 'approve_now' => true]))
        ->assertCreated()->assertJsonPath('data.allocated_amount', '1040.00')->assertJsonPath('data.advance_amount', '0.00');

    $this->getJson("/api/v1/admin/invoices/{$fx['invoice']->id}")->assertJsonPath('data.status', 'paid')->assertJsonPath('data.fine_total', '40.00');
});

it('refunds from the advance and from an invoice', function () {
    $fx = billedFixture();
    $payment = $this->postJson('/api/v1/admin/payments', cashPayload($fx, '1500', ['approve_now' => true]))->json('data.id');

    $this->postJson('/api/v1/admin/refunds', ['payment_id' => $payment, 'amount' => '600', 'reason' => 'Overpaid'])
        ->assertUnprocessable()->assertJsonPath('code', 'refund_too_high');
    $advance = $this->postJson('/api/v1/admin/refunds', ['payment_id' => $payment, 'amount' => '500', 'reason' => 'Overpaid'])
        ->assertCreated()->assertJsonPath('data.status', 'requested')->json('data.id');
    $this->postJson('/api/v1/admin/refunds', ['payment_id' => $payment, 'amount' => '1', 'reason' => 'Twice'])->assertUnprocessable();

    $this->postJson("/api/v1/admin/refunds/{$advance}/pay")->assertStatus(409)->assertJsonPath('code', 'refund_wrong_status');
    $this->postJson("/api/v1/admin/refunds/{$advance}/approve")->assertOk()->assertJsonPath('data.status', 'approved');
    $this->postJson("/api/v1/admin/refunds/{$advance}/pay")->assertOk()->assertJsonPath('data.status', 'paid');

    $partial = $this->postJson('/api/v1/admin/refunds', ['payment_id' => $payment, 'fee_invoice_id' => $fx['invoice']->id, 'amount' => '300', 'reason' => 'Fee reduced'])
        ->assertCreated()->assertJsonPath('data.invoice.invoice_no', $fx['invoice']->invoice_no)->json('data.id');
    $this->postJson("/api/v1/admin/refunds/{$partial}/approve")->assertOk();
    $this->postJson("/api/v1/admin/refunds/{$partial}/pay")->assertOk();

    $this->getJson("/api/v1/admin/invoices/{$fx['invoice']->id}")->assertJsonPath('data.paid_total', '700.00')->assertJsonPath('data.due_total', '300.00')->assertJsonPath('data.status', 'partial');
    $this->getJson("/api/v1/admin/payments/{$payment}")->assertJsonPath('data.refunded_amount', '800.00')->assertJsonPath('data.advance_amount', '0.00')->assertJsonPath('data.allocated_amount', '700.00');
    $this->postJson("/api/v1/admin/invoices/{$fx['invoice']->id}/cancel", ['reason' => 'No'])->assertStatus(409)->assertJsonPath('code', 'invoice_has_payments');
});

it('lists dues, sends reminders and sums the figures', function () {
    $fx = billedFixture();
    $second = $fx['second']->student;
    $second->guardians()->attach(guardianWithChild($fx)['guardian']->id, ['relation' => 'mother', 'is_primary' => true, 'can_receive_email' => true]);
    Sanctum::actingAs($fx['admin']);
    $this->postJson('/api/v1/admin/payments', cashPayload($fx, '1000', ['approve_now' => true]))->assertCreated();
    $this->postJson('/api/v1/admin/payments', cashPayload($fx, '50', ['student_id' => $second->id]))->assertCreated();
    $this->travelTo('2030-06-15 09:00:00');

    $this->getJson('/api/v1/admin/fees/dues')->assertOk()->assertJsonPath('meta.total', 1)->assertJsonPath('data.0.student.id', $second->id)
        ->assertJsonPath('data.0.due', '1000.00')->assertJsonPath('data.0.overdue', '1000.00')->assertJsonPath('data.0.oldest_due_date', '2030-06-10')
        ->assertJsonPath('meta.totals.due', '1000.00')->assertJsonPath('meta.totals.overdue', '1000.00');
    $this->getJson("/api/v1/admin/fees/dues?filter[overdue]=1&filter[section_id]={$fx['section']->id}&search=Second")->assertOk()->assertJsonPath('meta.total', 1);

    $this->getJson('/api/v1/admin/fees/summary')->assertOk()->assertJsonPath('data.collected_today', '0.00')
        ->assertJsonPath('data.collected_month', '1000.00')->assertJsonPath('data.pending_count', 1)->assertJsonPath('data.pending_amount', '50.00')
        ->assertJsonPath('data.due_total', '1000.00')->assertJsonPath('data.overdue_total', '1000.00');

    $this->postJson('/api/v1/admin/fees/dues/remind', ['student_ids' => [$fx['first']->student_id, $second->id]])->assertOk()->assertJsonPath('data.queued', 1);

    Mail::fake();
    app(EmailService::class)->deliver(EmailLog::query()->where('type', 'fee_due')->firstOrFail());
    Mail::assertSent(FeeDueMail::class, fn (FeeDueMail $mail): bool => $mail->due === '1000.00');
    expect(Payment::query()->count())->toBe(2);
});
