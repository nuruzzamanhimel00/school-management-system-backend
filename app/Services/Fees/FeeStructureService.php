<?php

namespace App\Services\Fees;

use App\Models\FeeStructure;
use App\Services\Academic\CatalogService;

class FeeStructureService extends CatalogService
{
    /** @var list<string> */
    protected array $searchable = [];

    /** @var list<string> */
    protected array $sortable = ['id', 'amount'];

    protected string $defaultSort = 'id';

    /** @var array<string, string> */
    protected array $filterable = ['academic_session_id' => 'academic_session_id', 'fee_type_id' => 'fee_type_id', 'school_class_id' => 'school_class_id', 'academic_group_id' => 'academic_group_id', 'is_active' => 'is_active'];

    /** @var list<string> */
    protected array $with = ['academicSession', 'feeType', 'schoolClass', 'group'];

    protected function model(): string
    {
        return FeeStructure::class;
    }

    protected function module(): string
    {
        return 'fees';
    }

    protected function noun(): string
    {
        return 'fee structure';
    }

    protected function prepare(array $data): array
    {
        $data['scope_key'] = self::scopeKey($data['school_class_id'] ?? null, $data['academic_group_id'] ?? null);

        return $data;
    }

    public static function scopeKey(int|string|null $classId, int|string|null $groupId): string
    {
        return ((int) $classId).':'.((int) $groupId);
    }
}
