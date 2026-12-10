<?php

use App\Enums\SystemRole;
use App\Models\Discount;
use App\Models\FeeInvoice;
use App\Models\StudentDiscount;
use App\Models\StudentFeeOverride;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Queue;

require_once __DIR__.'/helpers.php';

beforeEach(function (): void {
    Queue::fake();
    $this->travelTo('2030-06-01 09:00:00');
});

it('previews and generates invoices once per student and month, applying overrides and discounts', function () {
    $fx = feeFixture();
    signInAs(SystemRole::Accountant);
    StudentFeeOverride::query()->create(['student_id' => $fx['second']->student_id, 'academic_session_id' => $fx['session']->id, 'fee_type_id' => $fx['types']['TUI']->id, 'amount' => '800.00']);
    $discount = Discount::query()->create(['name' => 'Half', 'kind' => 'scholarship', 'calc' => 'percent', 'value' => '50.00']);
    StudentDiscount::query()->create(['student_id' => $fx['first']->student_id, 'discount_id' => $discount->id, 'academic_session_id' => $fx['session']->id]);

    $this->postJson('/api/v1/admin/invoices/preview', billPayload($fx))->assertOk()
        ->assertJsonPath('data.students', 2)->assertJsonPath('data.billable', 2)->assertJsonPath('data.subtotal', '1800.00')
        ->assertJsonPath('data.discount_total', '500.00')->assertJsonPath('data.total', '1300.00')->assertJsonPath('data.skipped_count', 0);
    expect(FeeInvoice::query()->count())->toBe(0);

    $this->postJson('/api/v1/admin/invoices/generate', billPayload($fx))->assertCreated()
        ->assertJsonPath('data.created', 2)->assertJsonPath('data.advance_applied', '0.00');

    $this->postJson('/api/v1/admin/invoices/generate', billPayload($fx))->assertCreated()
        ->assertJsonPath('data.created', 0)->assertJsonPath('data.skipped_count', 2)->assertJsonPath('data.skipped.0.reason', 'already_billed');

    // The yearly fee is still open; billing it with the month adds only what is missing.
    $this->postJson('/api/v1/admin/invoices/generate', billPayload($fx, ['fee_type_ids' => [$fx['types']['TUI']->id, $fx['types']['SES']->id]]))
        ->assertCreated()->assertJsonPath('data.created', 2)->assertJsonPath('data.subtotal', '1000.00');

    $this->getJson('/api/v1/admin/invoices?filter[billing_month]=2030-06&search=First')->assertOk()->assertJsonPath('meta.total', 1)
        ->assertJsonPath('data.0.total', '500.00')->assertJsonPath('data.0.status', 'unpaid')->assertJsonPath('data.0.roll_no', 1);
});

it('requires the month for monthly fees and skips students without an amount', function () {
    $fx = feeFixture();
    signInAs(SystemRole::Admin);

    $this->postJson('/api/v1/admin/invoices/generate', billPayload($fx, ['billing_month' => null]))
        ->assertUnprocessable()->assertJsonValidationErrors('billing_month');
    $this->postJson('/api/v1/admin/invoices/preview', billPayload($fx, ['fee_type_ids' => [$fx['types']['LAB']->id], 'billing_month' => null]))
        ->assertOk()->assertJsonPath('data.billable', 0)->assertJsonPath('data.skipped.0.reason', 'no_amount');
});

it('shows an invoice, cancels an unpaid one and bills it again', function () {
    $fx = feeFixture();
    signInAs(SystemRole::Admin);
    $this->postJson('/api/v1/admin/invoices/generate', billPayload($fx))->assertCreated();
    $invoice = FeeInvoice::query()->where('student_id', $fx['first']->student_id)->firstOrFail();

    $this->getJson("/api/v1/admin/invoices/{$invoice->id}")->assertOk()->assertJsonPath('data.items.0.net', '1000.00')
        ->assertJsonPath('data.items.0.description', 'Monthly Tuition Fee (2030-06)')->assertJsonPath('data.payments', [])
        ->assertJsonPath('data.fine_waived', false)->assertJsonStructure(['data' => ['institution' => ['name']]]);

    $this->postJson("/api/v1/admin/invoices/{$invoice->id}/cancel", ['reason' => 'Wrong class'])->assertOk()
        ->assertJsonPath('data.status', 'cancelled')->assertJsonPath('data.due_total', '0.00')->assertJsonPath('data.cancel_reason', 'Wrong class');
    $this->postJson("/api/v1/admin/invoices/{$invoice->id}/cancel", ['reason' => 'Again'])->assertStatus(409)->assertJsonPath('code', 'invoice_cancelled');

    $this->postJson('/api/v1/admin/invoices/generate', billPayload($fx))->assertCreated()->assertJsonPath('data.created', 1);
});

it('adds late fines daily and lets them be waived', function () {
    $fx = feeFixture();
    tuitionFine($fx);
    signInAs(SystemRole::Admin);
    $this->postJson('/api/v1/admin/invoices/generate', billPayload($fx))->assertCreated();
    $invoice = FeeInvoice::query()->where('student_id', $fx['first']->student_id)->firstOrFail();

    $this->travelTo('2030-06-15 00:15:00');
    Artisan::call('fees:apply-fines');
    expect($invoice->refresh()->fine_total)->toBe('60.00')->and($invoice->due_total)->toBe('1060.00');

    $this->travelTo('2030-07-20 00:15:00');
    Artisan::call('fees:apply-fines');
    expect($invoice->refresh()->fine_total)->toBe('100.00');

    $this->postJson("/api/v1/admin/invoices/{$invoice->id}/waive-fine", ['reason' => 'Illness'])->assertOk()
        ->assertJsonPath('data.fine_total', '0.00')->assertJsonPath('data.due_total', '1000.00')->assertJsonPath('data.fine_waived', true)
        ->assertJsonPath('data.is_overdue', true);
    Artisan::call('fees:apply-fines');
    expect($invoice->refresh()->fine_total)->toBe('0.00');
});

it('guards invoice actions by permission', function () {
    $fx = feeFixture();
    signInAs(SystemRole::Principal);

    $this->getJson('/api/v1/admin/invoices')->assertOk();
    $this->postJson('/api/v1/admin/invoices/generate', billPayload($fx))->assertForbidden();
});
