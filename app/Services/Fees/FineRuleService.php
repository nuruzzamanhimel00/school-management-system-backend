<?php

namespace App\Services\Fees;

use App\Models\FineRule;
use App\Services\Academic\CatalogService;

class FineRuleService extends CatalogService
{
    /** @var list<string> */
    protected array $searchable = [];

    /** @var list<string> */
    protected array $sortable = ['id'];

    protected string $defaultSort = 'id';

    /** @var array<string, string> */
    protected array $filterable = ['fee_type_id' => 'fee_type_id', 'is_active' => 'is_active'];

    /** @var list<string> */
    protected array $with = ['feeType'];

    protected function model(): string
    {
        return FineRule::class;
    }

    protected function module(): string
    {
        return 'fees';
    }

    protected function noun(): string
    {
        return 'fine rule';
    }
}
