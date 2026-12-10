<?php

namespace App\Services\Fees;

use App\Models\StudentDiscount;
use App\Services\Academic\CatalogService;
use Illuminate\Support\Facades\Auth;

class StudentDiscountService extends CatalogService
{
    /** @var list<string> */
    protected array $searchable = [];

    /** @var list<string> */
    protected array $sortable = ['id'];

    protected string $defaultSort = '-id';

    /** @var array<string, string> */
    protected array $filterable = ['student_id' => 'student_id', 'academic_session_id' => 'academic_session_id', 'discount_id' => 'discount_id'];

    /** @var list<string> */
    protected array $with = ['student', 'discount', 'academicSession', 'feeType', 'approver'];

    protected function model(): string
    {
        return StudentDiscount::class;
    }

    protected function module(): string
    {
        return 'fees';
    }

    protected function noun(): string
    {
        return 'student discount';
    }

    protected function createDefaults(): array
    {
        return ['approved_by' => Auth::id()];
    }
}
