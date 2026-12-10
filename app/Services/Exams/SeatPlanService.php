<?php

namespace App\Services\Exams;

use App\Exceptions\DomainException;
use App\Http\Resources\Academic\SectionBrief;
use App\Models\Classroom;
use App\Models\Exam;
use App\Models\ExamSeatPlan;
use App\Models\StudentEnrollment;
use App\Support\ActivityLogger;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Which seat of which room each candidate sits in.
 */
class SeatPlanService
{
    public function __construct(
        private readonly ExamService $exams,
        private readonly ExamCandidates $candidates,
        private readonly ActivityLogger $logger,
    ) {}

    /**
     * @return list<array<string, mixed>>
     */
    public function list(Exam $exam, ?int $classroomId = null): array
    {
        $seats = ExamSeatPlan::query()->with(['student', 'classroom'])->where('exam_id', $exam->id)
            ->when($classroomId !== null, fn (Builder $q) => $q->where('classroom_id', $classroomId))
            ->get()
            ->sortBy(fn (ExamSeatPlan $seat): array => [$seat->classroom->name, $seat->seat_no])
            ->values();

        $enrollments = StudentEnrollment::query()->with(['schoolClass', 'section.schoolClass', 'section.shift'])
            ->where('academic_session_id', $exam->academic_session_id)
            ->whereIn('student_id', $seats->pluck('student_id'))
            ->get()->keyBy('student_id');

        return array_values($seats->map(function (ExamSeatPlan $seat) use ($enrollments): array {
            $enrollment = $enrollments->get($seat->student_id);

            return [
                'id' => $seat->id,
                'classroom' => ['id' => $seat->classroom->id, 'name' => $seat->classroom->name, 'room_no' => $seat->classroom->room_no],
                'seat_no' => $seat->seat_no,
                'student' => [
                    'id' => $seat->student->id,
                    'name' => $seat->student->name,
                    'name_bn' => $seat->student->name_bn,
                    'student_uid' => $seat->student->student_uid,
                ],
                'class' => $enrollment === null ? null : [
                    'id' => $enrollment->schoolClass->id,
                    'name' => $enrollment->schoolClass->name,
                    'name_bn' => $enrollment->schoolClass->name_bn,
                ],
                'section' => $enrollment === null ? null : SectionBrief::make($enrollment->section),
                'roll_no' => $enrollment?->roll_no,
            ];
        })->all());
    }

    /**
     * Fill the free seats of the rooms, in the given order, with the candidates of the classes (section and roll
     * order). Earlier seats of those classes are replaced; seats of other classes stay.
     *
     * @param  list<int>  $classIds
     * @param  list<int>  $classroomIds
     * @return list<array<string, mixed>>
     */
    public function generate(Exam $exam, array $classIds, array $classroomIds): array
    {
        $this->exams->assertNotPublished($exam);

        if ($exam->classes()->whereIn('school_classes.id', $classIds)->count() !== count($classIds)) {
            throw new DomainException(__('exams.class_not_in_exam'), 'exam_class_invalid', 422);
        }

        $rooms = Classroom::query()->whereIn('id', $classroomIds)->get()->keyBy('id');
        $ordered = [];

        foreach ($classroomIds as $id) {
            $room = $rooms->get($id);

            if ($room === null) {
                continue;
            }

            if ($room->capacity === null) {
                throw new DomainException(__('exams.room_no_capacity', ['room' => $room->name]), 'classroom_no_capacity', 422);
            }

            $ordered[] = $room;
        }

        DB::transaction(function () use ($exam, $classIds, $ordered): void {
            Exam::query()->whereKey($exam->id)->lockForUpdate()->first();

            $studentIds = [];

            foreach ($classIds as $classId) {
                foreach ($this->candidates->enrollments($exam, $classId) as $enrollment) {
                    $studentIds[] = $enrollment->student_id;
                }
            }

            $previous = StudentEnrollment::query()->where('academic_session_id', $exam->academic_session_id)
                ->whereIn('school_class_id', $classIds)->pluck('student_id');

            ExamSeatPlan::query()->where('exam_id', $exam->id)->whereIn('student_id', $previous->merge($studentIds))->delete();

            $taken = [];

            foreach (ExamSeatPlan::query()->where('exam_id', $exam->id)->get() as $seat) {
                $taken[$seat->classroom_id][$seat->seat_no] = true;
            }

            $rows = [];
            $now = now();

            foreach ($ordered as $room) {
                for ($seatNo = 1; $seatNo <= $room->capacity && count($rows) < count($studentIds); $seatNo++) {
                    if (isset($taken[$room->id][$seatNo])) {
                        continue;
                    }

                    $rows[] = [
                        'exam_id' => $exam->id,
                        'classroom_id' => $room->id,
                        'student_id' => $studentIds[count($rows)],
                        'seat_no' => $seatNo,
                        'created_at' => $now,
                        'updated_at' => $now,
                    ];
                }
            }

            if (count($rows) < count($studentIds)) {
                throw new DomainException(__('exams.not_enough_seats', ['students' => count($studentIds), 'seats' => count($rows)]), 'not_enough_seats', 422);
            }

            foreach (array_chunk($rows, 500) as $chunk) {
                ExamSeatPlan::query()->insert($chunk);
            }
        });

        $this->logger->log('exams', 'seat_plan_generated', $exam, "Generated the seat plan of exam #{$exam->id}", ['class_ids' => $classIds]);

        return $this->list($exam);
    }

    public function clear(Exam $exam): void
    {
        $this->exams->assertNotPublished($exam);
        $exam->seatPlans()->delete();

        $this->logger->log('exams', 'seat_plan_cleared', $exam, "Cleared the seat plan of exam #{$exam->id}");
    }
}
