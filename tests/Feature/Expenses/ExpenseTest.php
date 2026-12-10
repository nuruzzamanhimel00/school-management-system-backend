<?php

use App\Enums\SystemRole;

it('records, filters, totals and removes expenses', function () {
    signInAs(SystemRole::Accountant);
    $payload = ['title' => 'Electricity', 'category' => 'utilities', 'amount' => '850.50', 'expense_date' => '2030-02-10', 'method' => 'cash'];

    $id = $this->postJson('/api/v1/admin/expenses', $payload)->assertCreated()
        ->assertJsonPath('data.amount', '850.50')->assertJsonPath('data.source', null)->json('data.id');
    $this->postJson('/api/v1/admin/expenses', ['title' => 'Chalk', 'category' => 'supplies', 'amount' => 100] + $payload)->assertCreated();
    $this->postJson('/api/v1/admin/expenses', ['category' => 'rent'] + $payload)->assertStatus(422)->assertJsonValidationErrors('category');

    $this->getJson('/api/v1/admin/expenses')->assertJsonPath('meta.total', 2)->assertJsonPath('meta.total_amount', '950.50');
    $this->getJson('/api/v1/admin/expenses?filter[category]=utilities&search=Elect')->assertJsonPath('meta.total', 1)->assertJsonPath('meta.total_amount', '850.50');

    $this->putJson("/api/v1/admin/expenses/$id", ['amount' => '900'] + $payload)->assertOk()->assertJsonPath('data.amount', '900.00');
    $this->deleteJson("/api/v1/admin/expenses/$id")->assertNoContent();
});
