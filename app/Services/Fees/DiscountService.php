<?php

namespace App\Services\Fees;

use App\Models\Discount;
use App\Services\Academic\CatalogService;
use Illuminate\Database\Eloquent\Model;

class DiscountService extends CatalogService
{
    /** @var list<string> */
    protected array $searchable = ['name', 'name_bn'];

    /** @var list<string> */
    protected array $sortable = ['id', 'name'];

    protected string $defaultSort = 'name';

    /** @var array<string, string> */
    protected array $filterable = ['kind' => 'kind', 'calc' => 'calc', 'is_active' => 'is_active'];

    /** @var list<string> */
    protected array $with = [];

    protected function model(): string
    {
        return Discount::class;
    }

    protected function module(): string
    {
        return 'fees';
    }

    protected function noun(): string
    {
        return 'discount';
    }

    protected function usage(Model $model): array
    {
        return $this->usedBy($model, ['student_discounts' => ['discount_id', 'student discounts']]);
    }

    /**
     * Dropdown rows; here `value` is the discount's own value, not the id.
     *
     * @return list<array{id: int, label: string, label_bn: string|null, calc: string, value: string, kind: string}>
     */
    public function choices(): array
    {
        return array_values(Discount::query()->where('is_active', true)->orderBy('name')->get()
            ->map(fn (Discount $discount): array => [
                'id' => $discount->id,
                'label' => $discount->name,
                'label_bn' => $discount->name_bn,
                'calc' => $discount->calc->value,
                'value' => $discount->value,
                'kind' => $discount->kind->value,
            ])->all());
    }
}
