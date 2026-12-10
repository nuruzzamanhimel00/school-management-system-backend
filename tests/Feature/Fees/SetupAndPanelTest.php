<?php

use App\Enums\SystemRole;
use App\Models\FeeInvoice;
use App\Models\FeeType;
use App\Models\Student;
use Database\Seeders\FeeDemoSeeder;
use Database\Seeders\FeeSeeder;
use Illuminate\Support\Facades\Queue;
use Laravel\Sanctum\Sanctum;

require_once __DIR__.'/helpers.php';

beforeEach(function (): void {
    Queue::fake();
    $this->travelTo('2030-06-01 09:00:00');
});

it('manages fee setup lists and protects what is in use', function () {
    $fx = feeFixture();
    signInAs(SystemRole::Accountant);
    $this->seed(FeeSeeder::class);
    expect(FeeType::query()->count())->toBe(9);

    $type = $this->postJson('/api/v1/admin/fee-types', ['name' => 'Transport', 'code' => 'TRN', 'frequency' => 'monthly'])
        ->assertCreated()->assertJsonPath('data.is_active', true)->json('data.id');
    $this->deleteJson("/api/v1/admin/fee-types/{$type}")->assertNoContent();
    $this->deleteJson("/api/v1/admin/fee-types/{$fx['types']['TUI']->id}")->assertStatus(409)->assertJsonPath('code', 'in_use');
    $this->getJson('/api/v1/admin/options/fee-types')->assertOk()->assertJsonPath('data.1.frequency', 'monthly')->assertJsonPath('data.1.label', 'Monthly Tuition Fee');

    $structure = ['academic_session_id' => $fx['session']->id, 'fee_type_id' => $fx['types']['TUI']->id, 'school_class_id' => $fx['class']->id, 'amount' => '900'];
    $this->postJson('/api/v1/admin/fee-structures', $structure)->assertUnprocessable()->assertJsonValidationErrors('fee_type_id');
    $this->postJson('/api/v1/admin/fee-structures', ['school_class_id' => null] + $structure)->assertCreated()->assertJsonPath('data.class', null)->assertJsonPath('data.amount', '900.00');
    $this->getJson("/api/v1/admin/fee-structures?filter[fee_type_id]={$fx['types']['TUI']->id}")->assertOk()->assertJsonPath('meta.total', 2);

    $this->postJson('/api/v1/admin/discounts', ['name' => 'Too much', 'kind' => 'discount', 'calc' => 'percent', 'value' => '120'])->assertUnprocessable()->assertJsonValidationErrors('value');
    $fixed = $this->postJson('/api/v1/admin/discounts', ['name' => 'Sibling', 'kind' => 'discount', 'calc' => 'fixed', 'value' => '100'])->assertCreated()->json('data.id');
    $this->getJson('/api/v1/admin/options/discounts')->assertOk()->assertJsonPath('data.0.id', $fixed)->assertJsonPath('data.0.value', '100.00')->assertJsonPath('data.0.calc', 'fixed');

    $grant = ['student_id' => $fx['first']->student_id, 'discount_id' => $fixed, 'academic_session_id' => $fx['session']->id];
    $this->postJson('/api/v1/admin/student-discounts', $grant)->assertUnprocessable()->assertJsonValidationErrors('fee_type_id');
    $this->postJson('/api/v1/admin/student-discounts', $grant + ['fee_type_id' => $fx['types']['TUI']->id])->assertCreated()
        ->assertJsonPath('data.discount.value', '100.00')->assertJsonPath('data.student.name', 'First')->assertJsonStructure(['data' => ['approved_by' => ['id', 'name']]]);
    $this->deleteJson("/api/v1/admin/discounts/{$fixed}")->assertStatus(409);

    $override = ['student_id' => $fx['first']->student_id, 'academic_session_id' => $fx['session']->id, 'fee_type_id' => $fx['types']['TUI']->id, 'amount' => '0'];
    $this->postJson('/api/v1/admin/fee-overrides', $override)->assertCreated()->assertJsonPath('data.amount', '0.00');
    $this->postJson('/api/v1/admin/fee-overrides', $override)->assertUnprocessable()->assertJsonValidationErrors('fee_type_id');
    // Amount 0 means exempt.
    $this->postJson('/api/v1/admin/invoices/preview', billPayload($fx))->assertJsonPath('data.billable', 1)->assertJsonPath('data.skipped.0.reason', 'no_amount');

    $rule = ['calc' => 'fixed', 'amount' => '50'];
    $this->postJson('/api/v1/admin/fine-rules', $rule)->assertCreated()->assertJsonPath('data.fee_type', null)->assertJsonPath('data.grace_days', 0);
    $this->postJson('/api/v1/admin/fine-rules', $rule)->assertUnprocessable()->assertJsonValidationErrors('fee_type_id');

    signInAs(SystemRole::VicePrincipal);
    $this->getJson('/api/v1/admin/fee-types')->assertForbidden();
});

it('shows a guardian and a student only their own fees', function () {
    $fx = feeFixture();
    $family = guardianWithChild($fx);
    $studentUser = userWithRole(SystemRole::Student);
    $family['student']->forceFill(['user_id' => $studentUser->id])->save();
    $admin = signInAs(SystemRole::Admin);
    $this->postJson('/api/v1/admin/invoices/generate', billPayload($fx))->assertCreated();
    $child = $family['student']->id;
    $own = FeeInvoice::query()->where('student_id', $child)->firstOrFail();
    $other = FeeInvoice::query()->where('student_id', $fx['first']->student_id)->firstOrFail();
    $approved = $this->postJson('/api/v1/admin/payments', ['student_id' => $child, 'payment_date' => '2030-06-01', 'amount' => '300', 'method' => 'cash', 'approve_now' => true])->json('data.id');
    $rejected = $this->postJson('/api/v1/admin/payments', ['student_id' => $child, 'payment_date' => '2030-06-01', 'amount' => '100', 'method' => 'cash'])->json('data.id');
    $this->postJson("/api/v1/admin/payments/{$rejected}/reject", ['reason' => 'x'])->assertOk();

    Sanctum::actingAs($family['user']);
    $this->getJson("/api/v1/parent/children/{$child}/fees")->assertOk()->assertJsonPath('data.summary.due', '700.00')
        ->assertJsonCount(1, 'data.payments')->assertJsonMissingPath('data.overrides')->assertJsonMissingPath('data.discounts');
    $this->getJson("/api/v1/parent/children/{$child}/fees/invoices/{$own->id}")->assertOk()->assertJsonCount(1, 'data.payments');
    $this->getJson("/api/v1/parent/children/{$child}/fees/receipts/{$approved}")->assertOk()->assertJsonPath('data.balance_due', '700.00');
    $this->getJson("/api/v1/parent/children/{$child}/fees/receipts/{$rejected}")->assertNotFound();
    $this->getJson("/api/v1/parent/children/{$child}/fees/invoices/{$other->id}")->assertNotFound();
    $this->getJson("/api/v1/parent/children/{$fx['first']->student_id}/fees")->assertNotFound();
    $this->getJson('/api/v1/admin/invoices')->assertForbidden();

    Sanctum::actingAs($studentUser);
    $this->getJson('/api/v1/student/fees')->assertOk()->assertJsonPath('data.summary.paid', '300.00')->assertJsonPath('data.student.id', $child);
    $this->getJson("/api/v1/student/fees/invoices/{$own->id}")->assertOk();
    $this->getJson("/api/v1/student/fees/invoices/{$other->id}")->assertNotFound();
    $this->getJson("/api/v1/student/fees/receipts/{$approved}")->assertOk();

    expect($admin->can('fees.payments.approve'))->toBeTrue();
});

it('seeds demo fee data once', function () {
    $fx = routineFixture();
    $fx['class']->update(['level' => 6]);
    userWithRole(SystemRole::SuperAdmin);
    enrollStudent($fx);
    enrollStudent($fx);
    $this->travelTo('2030-07-20 09:00:00');

    $this->seed([FeeSeeder::class, FeeDemoSeeder::class, FeeDemoSeeder::class]);

    expect(FeeInvoice::query()->count())->toBe(4)
        ->and(Student::query()->count())->toBe(2)
        ->and(FeeInvoice::query()->where('fine_total', '>', 0)->count())->toBeGreaterThan(0);
});

it('adds fee totals to the dashboard only for roles that may see payments', function () {
    signInAs(SystemRole::Accountant);
    $this->getJson('/api/v1/admin/dashboard/summary')->assertOk()->assertJsonPath('data.fees.due_total', '0.00');

    signInAs(SystemRole::VicePrincipal);
    $this->getJson('/api/v1/admin/dashboard/summary')->assertOk()->assertJsonMissingPath('data.fees');
});
