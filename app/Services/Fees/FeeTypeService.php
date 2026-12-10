<?php

namespace App\Services\Fees;

use App\Models\FeeType;
use App\Services\Academic\CatalogService;
use Illuminate\Database\Eloquent\Model;

class FeeTypeService extends CatalogService
{
    /** @var list<string> */
    protected array $searchable = ['name', 'name_bn', 'code'];

    /** @var list<string> */
    protected array $sortable = ['id', 'name', 'code'];

    protected string $defaultSort = 'id';

    /** @var array<string, string> */
    protected array $filterable = ['frequency' => 'frequency', 'is_active' => 'is_active'];

    /** @var list<string> */
    protected array $with = [];

    protected function model(): string
    {
        return FeeType::class;
    }

    protected function module(): string
    {
        return 'fees';
    }

    protected function noun(): string
    {
        return 'fee type';
    }

    protected function usage(Model $model): array
    {
        return $this->usedBy($model, [
            'fee_structures' => ['fee_type_id', 'fee structures'],
            'student_fee_overrides' => ['fee_type_id', 'student amounts'],
            'student_discounts' => ['fee_type_id', 'student discounts'],
            'fine_rules' => ['fee_type_id', 'fine rules'],
            'fee_invoice_items' => ['fee_type_id', 'invoices'],
        ]);
    }

    public function options(array $filters): array
    {
        return array_values(FeeType::query()->where('is_active', true)->orderBy('id')->get()
            ->map(fn (FeeType $type): array => [
                'id' => $type->id,
                'value' => $type->id,
                'label' => $type->name,
                'label_bn' => $type->name_bn,
                'frequency' => $type->frequency->value,
            ])->all());
    }
}
