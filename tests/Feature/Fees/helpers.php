<?php

use App\Models\FeeStructure;
use App\Models\FeeType;
use App\Models\FineRule;
use App\Services\Fees\FeeStructureService;
use Database\Seeders\FeeSeeder;

if (! function_exists('feeFixture')) {
    /**
     * Class/section of the routine fixture, two enrolled students, tuition 1000 and session fee 500 for the class.
     *
     * @return array<string, mixed>
     */
    function feeFixture(): array
    {
        test()->seed(FeeSeeder::class);
        $fx = routineFixture();
        $types = FeeType::query()->get()->keyBy('code');

        foreach (['TUI' => '1000.00', 'SES' => '500.00'] as $code => $amount) {
            feeStructure($fx, $types[$code], $amount, $fx['class']->id);
        }

        $first = enrollStudent($fx, ['name' => 'First'], 1);
        $second = enrollStudent($fx, ['name' => 'Second'], 2);

        return $fx + ['types' => $types, 'first' => $first, 'second' => $second];
    }

    function feeStructure(array $fx, FeeType $type, string $amount, ?int $classId = null, ?int $groupId = null): FeeStructure
    {
        return FeeStructure::query()->create([
            'academic_session_id' => $fx['session']->id, 'fee_type_id' => $type->id, 'school_class_id' => $classId,
            'academic_group_id' => $groupId, 'scope_key' => FeeStructureService::scopeKey($classId, $groupId), 'amount' => $amount,
        ]);
    }

    /**
     * Tuition for June 2030, due on the 10th.
     *
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    function billPayload(array $fx, array $overrides = []): array
    {
        return array_merge([
            'academic_session_id' => $fx['session']->id, 'school_class_id' => $fx['class']->id,
            'fee_type_ids' => [$fx['types']['TUI']->id], 'billing_month' => '2030-06',
            'issue_date' => '2030-06-01', 'due_date' => '2030-06-10',
        ], $overrides);
    }

    /** A late fine of 20 a day after 2 days of grace, at most 100, on tuition. */
    function tuitionFine(array $fx): FineRule
    {
        return FineRule::query()->create(['fee_type_id' => $fx['types']['TUI']->id, 'calc' => 'per_day', 'amount' => '20.00', 'grace_days' => 2, 'max_amount' => '100.00']);
    }
}
