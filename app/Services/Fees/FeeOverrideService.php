<?php

namespace App\Services\Fees;

use App\Models\StudentFeeOverride;
use App\Services\Academic\CatalogService;
use Illuminate\Support\Facades\Auth;

class FeeOverrideService extends CatalogService
{
    /** @var list<string> */
    protected array $searchable = [];

    /** @var list<string> */
    protected array $sortable = ['id'];

    protected string $defaultSort = '-id';

    /** @var array<string, string> */
    protected array $filterable = ['student_id' => 'student_id', 'academic_session_id' => 'academic_session_id', 'fee_type_id' => 'fee_type_id'];

    /** @var list<string> */
    protected array $with = ['student', 'academicSession', 'feeType'];

    protected function model(): string
    {
        return StudentFeeOverride::class;
    }

    protected function module(): string
    {
        return 'fees';
    }

    protected function noun(): string
    {
        return 'student fee amount';
    }

    protected function createDefaults(): array
    {
        return ['created_by' => Auth::id()];
    }
}
