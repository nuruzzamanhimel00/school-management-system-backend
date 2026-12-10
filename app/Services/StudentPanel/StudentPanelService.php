<?php

namespace App\Services\StudentPanel;

use App\Models\CalendarEvent;
use App\Models\EnrollmentSubject;
use App\Models\Student;
use App\Models\StudentEnrollment;
use App\Models\TeacherSubjectAssignment;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

/**
 * Read models of the student panel (spec §6). Every method is scoped to one student.
 */
class StudentPanelService
{
    /**
     * The current-session enrollment with what the panel shows about it.
     */
    public function enrollment(Student $student): ?StudentEnrollment
    {
        return $student->currentEnrollment()?->load(['academicSession', 'section.schoolClass', 'section.shift', 'group', 'subjects.subject']);
    }

    /**
     * The student's subjects with the section's teacher of each.
     *
     * @return list<array<string, mixed>>
     */
    public function subjects(Student $student): array
    {
        $enrollment = $this->enrollment($student);

        if ($enrollment === null) {
            return [];
        }

        $teachers = TeacherSubjectAssignment::query()->with('teacher.user')
            ->where('academic_session_id', $enrollment->academic_session_id)->where('section_id', $enrollment->section_id)
            ->get()->groupBy('subject_id');

        return array_values($enrollment->subjects->map(fn (EnrollmentSubject $row): array => [
            'subject' => ['id' => $row->subject->id, 'name' => $row->subject->name, 'name_bn' => $row->subject->name_bn, 'code' => $row->subject->code],
            'is_optional' => $row->is_optional,
            'is_fourth' => $row->is_fourth_subject,
            'teachers' => $teachers->get($row->subject_id, collect())
                ->reject(fn (TeacherSubjectAssignment $a): bool => $a->teacher->trashed())
                ->map(fn (TeacherSubjectAssignment $a): array => ['id' => $a->teacher->id, 'name' => $a->teacher->user->name, 'name_bn' => $a->teacher->name_bn])
                ->values()->all(),
        ])->all());
    }

    /**
     * Current and upcoming academic calendar events.
     *
     * @return Collection<int, CalendarEvent>
     */
    public function events(?int $limit = null): Collection
    {
        $today = now()->toDateString();

        return CalendarEvent::query()
            ->where(fn (Builder $q) => $q->whereDate('end_date', '>=', $today)
                ->orWhere(fn (Builder $open) => $open->whereNull('end_date')->whereDate('start_date', '>=', $today)))
            ->orderBy('start_date')->orderBy('id')
            ->limit($limit ?? 100)
            ->get();
    }
}
