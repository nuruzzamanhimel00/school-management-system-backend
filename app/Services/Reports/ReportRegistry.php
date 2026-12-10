<?php

namespace App\Services\Reports;

use App\Models\User;

/**
 * The report catalogue of docs/api-spec.md §3F.6.
 */
class ReportRegistry
{
    /** @var list<ReportGroup> */
    private readonly array $groups;

    public function __construct(
        StudentReports $students,
        AttendanceReports $attendance,
        ExamReports $exams,
        FinancialReports $financial,
        TeacherReports $teachers,
    ) {
        $this->groups = [$students, $attendance, $exams, $financial, $teachers];
    }

    /**
     * @return list<ReportDefinition>
     */
    public function all(): array
    {
        return array_merge(...array_map(fn (ReportGroup $group): array => $group->definitions(), $this->groups));
    }

    public function find(string $group, string $report): ?ReportDefinition
    {
        foreach ($this->all() as $definition) {
            if ($definition->group === $group && $definition->report === $report) {
                return $definition;
            }
        }

        return null;
    }

    /**
     * @return list<ReportDefinition>
     */
    public function visibleTo(User $user): array
    {
        return array_values(array_filter($this->all(), fn (ReportDefinition $d): bool => $user->can("reports.{$d->group}.read")));
    }
}
