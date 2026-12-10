<?php

namespace App\Services\Students;

use App\Enums\EnrollmentStatus;
use App\Enums\PromotionOutcome;
use App\Enums\StudentStatus;
use App\Exceptions\DomainException;
use App\Models\AcademicSession;
use App\Models\Section;
use App\Models\StudentEnrollment;
use App\Models\StudentPromotion;
use App\Models\User;
use App\Support\ActivityLogger;
use Illuminate\Support\Facades\DB;

/**
 * Year-end promotion wizard (spec §5): moves students of a class from one session into the next one —
 * promoted to a higher class, kept in the same class (repeat), or graduated — keeping the full history.
 */
class PromotionService
{
    public function __construct(
        private readonly ActivityLogger $logger,
        private readonly EnrollmentService $enrollments,
    ) {}

    /**
     * Students to be reviewed in the wizard: active enrollments of the class (optionally one section) in the source session.
     *
     * @return list<array<string, mixed>>
     */
    public function preview(int $sessionId, int $classId, ?int $sectionId): array
    {
        return array_values(StudentEnrollment::query()->with(['student', 'section'])
            ->where('academic_session_id', $sessionId)->where('school_class_id', $classId)
            ->where('status', EnrollmentStatus::Active->value)
            ->when($sectionId, fn ($q, int $id) => $q->where('section_id', $id))
            ->orderBy('section_id')->orderBy('roll_no')->get()
            ->map(fn (StudentEnrollment $e): array => [
                'student_id' => $e->student_id,
                'enrollment_id' => $e->id,
                'name' => $e->student->name,
                'name_bn' => $e->student->name_bn,
                'student_uid' => $e->student->student_uid,
                'section' => $e->section->name,
                'roll_no' => $e->roll_no,
                'already_in_target' => false,
            ])->all());
    }

    /**
     * @param  array<string, mixed>  $data  from_session_id, to_session_id, school_class_id (source), to_school_class_id, to_section_id,
     *                                      repeat_section_id, academic_group_id, items[{student_id, outcome}]
     * @return array{promoted: int, repeated: int, graduated: int, skipped: list<array{student_id: int, reason: string}>}
     */
    public function promote(array $data, User $actor): array
    {
        $from = AcademicSession::query()->findOrFail((int) $data['from_session_id']);
        $to = AcademicSession::query()->findOrFail((int) $data['to_session_id']);

        if ($from->id === $to->id || $to->start_date->lte($from->start_date)) {
            throw new DomainException(__('messages.promotion_sessions'), 'promotion_sessions', 422);
        }

        $classId = (int) $data['school_class_id'];
        $promoteSection = isset($data['to_section_id']) ? Section::query()->findOrFail((int) $data['to_section_id']) : null;
        $repeatSection = isset($data['repeat_section_id']) ? Section::query()->findOrFail((int) $data['repeat_section_id']) : null;
        $groupId = $data['academic_group_id'] ?? null;

        if ($promoteSection !== null) {
            $this->enrollments->assertPlacement($promoteSection, (int) $data['to_school_class_id'], $groupId);
        }

        if ($repeatSection !== null) {
            $this->enrollments->assertPlacement($repeatSection, $classId, null);
        }

        /** @var array<int, string> $outcomes student_id => outcome */
        $outcomes = [];

        foreach ((array) $data['items'] as $item) {
            $outcomes[(int) $item['student_id']] = (string) $item['outcome'];
        }

        $summary = ['promoted' => 0, 'repeated' => 0, 'graduated' => 0, 'skipped' => []];

        DB::transaction(function () use ($outcomes, $from, $to, $classId, $promoteSection, $repeatSection, $groupId, $actor, &$summary): void {
            $enrollments = StudentEnrollment::query()->with('student')
                ->where('academic_session_id', $from->id)->where('school_class_id', $classId)
                ->where('status', EnrollmentStatus::Active->value)
                ->whereIn('student_id', array_keys($outcomes))
                ->orderBy('section_id')->orderBy('roll_no')->get();

            $missing = array_diff(array_keys($outcomes), $enrollments->pluck('student_id')->all());

            foreach ($missing as $studentId) {
                $summary['skipped'][] = ['student_id' => (int) $studentId, 'reason' => 'not_enrolled_in_source'];
            }

            foreach ($enrollments->chunk(100) as $chunk) {
                foreach ($chunk as $enrollment) {
                    $outcome = PromotionOutcome::from($outcomes[$enrollment->student_id]);

                    if (StudentEnrollment::query()->where('student_id', $enrollment->student_id)->where('academic_session_id', $to->id)->exists()) {
                        $summary['skipped'][] = ['student_id' => $enrollment->student_id, 'reason' => 'already_in_target'];

                        continue;
                    }

                    $this->applyOutcome($enrollment, $outcome, $to, $promoteSection, $repeatSection, $groupId, $actor);
                    $summary[$outcome->value]++;
                }
            }
        });

        $this->logger->log('students', 'promoted', null, "Promotion run {$from->name} → {$to->name}", $summary);

        return $summary;
    }

    private function applyOutcome(
        StudentEnrollment $enrollment,
        PromotionOutcome $outcome,
        AcademicSession $to,
        ?Section $promoteSection,
        ?Section $repeatSection,
        mixed $groupId,
        User $actor,
    ): void {
        $student = $enrollment->student;
        $newId = null;

        if ($outcome === PromotionOutcome::Graduated) {
            $enrollment->forceFill(['status' => EnrollmentStatus::Graduated])->save();
            $student->forceFill(['status' => StudentStatus::Graduated])->save();
        } else {
            $target = $outcome === PromotionOutcome::Promoted ? $promoteSection : $repeatSection;

            if ($target === null) {
                throw new DomainException(__('messages.promotion_target_class'), 'promotion_target_class', 422);
            }

            $this->enrollments->assertCapacity($target, $to->id);

            $new = $this->enrollments->enroll(
                $student,
                $to->id,
                $target,
                $outcome === PromotionOutcome::Promoted ? ($groupId !== null ? (int) $groupId : $enrollment->academic_group_id) : $enrollment->academic_group_id,
                $target->shift_id ?? $enrollment->shift_id,
                null,
                $enrollment->id,
            );
            $newId = $new->id;

            $enrollment->forceFill(['status' => $outcome === PromotionOutcome::Promoted ? EnrollmentStatus::Promoted : EnrollmentStatus::Repeated])->save();
        }

        StudentPromotion::query()->create([
            'student_id' => $student->id,
            'from_enrollment_id' => $enrollment->id,
            'to_enrollment_id' => $newId,
            'outcome' => $outcome->value,
            'promoted_by' => $actor->id,
            'promoted_at' => now(),
        ]);
    }
}
