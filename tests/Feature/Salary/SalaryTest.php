<?php

use App\Enums\SystemRole;
use App\Models\Expense;
use App\Models\SalaryStructure;
use App\Models\Teacher;

/** @param  array<string, mixed>  $attributes */
function salaryStructure(Teacher $teacher, array $attributes = []): SalaryStructure
{
    return SalaryStructure::query()->create($attributes + [
        'teacher_id' => $teacher->id, 'basic_salary' => 20000, 'house_rent' => 8000, 'medical_allowance' => 1500,
        'other_allowance' => 500, 'effective_from' => '2030-01-01',
    ]);
}

it('generates sheets from the structure in force and the month adjustments', function () {
    $teacher = makeTeacher(['employee_id' => 'TCH-A']);
    $bare = makeTeacher(['employee_id' => 'TCH-B']);
    signInAs(SystemRole::Admin);
    salaryStructure($teacher, ['basic_salary' => 18000, 'effective_from' => '2029-01-01']);
    salaryStructure($teacher);
    salaryStructure($teacher, ['basic_salary' => 99000, 'effective_from' => '2030-04-01']);

    $this->getJson('/api/v1/admin/options/salary-teachers')->assertOk()->assertJsonPath('data.0.id', fn (int $id) => $id > 0);
    $this->postJson('/api/v1/admin/salary-adjustments', ['teacher_id' => $teacher->id, 'month' => '2030-03', 'type' => 'bonus', 'amount' => '1000'])->assertCreated();

    $this->postJson('/api/v1/admin/salary-sheets/generate', ['month' => '2030-03'])->assertOk()
        ->assertJsonPath('data.created', 1)->assertJsonPath('data.skipped.0.teacher.id', $bare->id)->assertJsonPath('data.skipped.0.reason', 'no_structure');

    $this->getJson('/api/v1/admin/salary-sheets?filter[month]=2030-03')->assertOk()
        ->assertJsonPath('data.0.basic', '20000.00')->assertJsonPath('data.0.gross', '31000.00')->assertJsonPath('data.0.net', '31000.00')
        ->assertJsonPath('meta.totals.due', '31000.00')->assertJsonPath('meta.total', 1);

    // A later adjustment reaches the sheet that is not approved yet.
    $this->postJson('/api/v1/admin/salary-adjustments', ['teacher_id' => $teacher->id, 'month' => '2030-03', 'type' => 'deduction', 'amount' => '500.50'])->assertCreated();
    $this->getJson('/api/v1/admin/salary-sheets')->assertJsonPath('data.0.deduction', '500.50')->assertJsonPath('data.0.net', '30499.50');

    $this->postJson('/api/v1/admin/salary-sheets/generate', ['month' => '2030-03'])->assertJsonPath('data.updated', 1);
});

it('runs approve, partial payment and full payment and writes expenses', function () {
    $teacher = makeTeacher();
    signInAs(SystemRole::Admin);
    salaryStructure($teacher);
    $this->postJson('/api/v1/admin/salary-sheets/generate', ['month' => '2030-03'])->assertOk();
    $sheet = $this->getJson('/api/v1/admin/salary-sheets')->json('data.0.id');
    $pay = fn (string $amount) => $this->postJson("/api/v1/admin/salary-sheets/$sheet/payments", ['amount' => $amount, 'payment_date' => '2030-04-02', 'method' => 'bank', 'reference' => 'B-1']);

    $pay('100')->assertStatus(409)->assertJsonPath('code', 'salary_not_approved');
    $this->postJson('/api/v1/admin/salary-sheets/approve', ['ids' => [$sheet]])->assertOk()->assertJsonPath('data.approved', 1);
    $this->postJson('/api/v1/admin/salary-sheets/approve', ['ids' => [$sheet]])->assertStatus(409)->assertJsonPath('code', 'salary_wrong_status');

    $this->postJson('/api/v1/admin/salary-adjustments', ['teacher_id' => $teacher->id, 'month' => '2030-03', 'type' => 'bonus', 'amount' => '10'])
        ->assertStatus(409)->assertJsonPath('code', 'salary_sheet_locked');
    $this->postJson('/api/v1/admin/salary-sheets/generate', ['month' => '2030-03'])->assertJsonPath('data.skipped.0.reason', 'locked');

    $pay('40000')->assertStatus(422)->assertJsonPath('code', 'salary_overpaid');
    $pay('10000')->assertCreated()->assertJsonPath('data.status', 'approved')->assertJsonPath('data.due_total', '20000.00');
    $this->postJson("/api/v1/admin/salary-sheets/$sheet/cancel")->assertStatus(409)->assertJsonPath('code', 'salary_has_payments');
    $pay('20000')->assertCreated()->assertJsonPath('data.status', 'paid')->assertJsonCount(2, 'data.payments')
        ->assertJsonStructure(['data' => ['institution' => ['name'], 'adjustments']]);

    $this->getJson('/api/v1/admin/salary-payments?filter[month]=2030-03')->assertJsonPath('meta.total', 2)->assertJsonPath('meta.total_amount', '30000.00');

    $expense = Expense::query()->firstOrFail();
    $this->getJson('/api/v1/admin/expenses?filter[category]=salary')->assertJsonPath('meta.total_amount', '30000.00')
        ->assertJsonPath('data.0.source', 'salary_payment');
    $this->deleteJson("/api/v1/admin/expenses/{$expense->id}")->assertStatus(409)->assertJsonPath('code', 'expense_locked');
    $this->deleteJson("/api/v1/admin/teachers/{$teacher->id}")->assertStatus(409)->assertJsonPath('code', 'in_use');
});

it('adds a bulk festival bonus as a share of the basic salary', function () {
    $first = makeTeacher();
    $second = makeTeacher();
    signInAs(SystemRole::Admin);
    salaryStructure($first);
    salaryStructure($second, ['basic_salary' => 30000]);

    $this->postJson('/api/v1/admin/salary-adjustments/bulk', ['month' => '2030-03', 'type' => 'festival_bonus', 'calc' => 'percent_of_basic', 'value' => '50'])
        ->assertCreated()->assertJsonPath('data.created', 2)->assertJsonPath('data.skipped', 0);
    $this->getJson("/api/v1/admin/salary-adjustments?filter[teacher_id]={$second->id}")->assertJsonPath('data.0.amount', '15000.00');
});

it('lets the accountant prepare but not approve salaries and keeps others out', function () {
    $teacher = makeTeacher();
    salaryStructure($teacher);

    signInAs(SystemRole::Accountant);
    $this->postJson('/api/v1/admin/salary-sheets/generate', ['month' => '2030-03'])->assertOk();
    $sheet = $this->getJson('/api/v1/admin/salary-sheets')->assertOk()->json('data.0.id');
    $this->postJson('/api/v1/admin/salary-sheets/approve', ['ids' => [$sheet]])->assertForbidden();

    signInAs(SystemRole::Principal);
    $this->postJson('/api/v1/admin/salary-sheets/approve', ['ids' => [$sheet]])->assertOk();

    signInAs(SystemRole::Accountant);
    $this->postJson("/api/v1/admin/salary-sheets/$sheet/cancel")->assertForbidden();

    signInAs(SystemRole::VicePrincipal);
    $this->getJson('/api/v1/admin/salary-sheets')->assertForbidden();
});
