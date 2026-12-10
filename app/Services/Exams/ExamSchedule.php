<?php

namespace App\Services\Exams;

use App\Models\Exam;
use App\Models\ExamSubject;
use App\Models\StudentEnrollment;
use Illuminate\Database\Eloquent\Collection;

/**
 * The dated papers one student sits in one exam, as the schedule e-mail prints them.
 */
class ExamSchedule
{
    public function __construct(private readonly ExamCandidates $candidates) {}

    /**
     * Every dated paper of the exam, in date and time order.
     *
     * @return Collection<int, ExamSubject>
     */
    public function datedPapers(Exam $exam): Collection
    {
        return ExamSubject::query()->with(['subject', 'classroom'])
            ->where('exam_id', $exam->id)->whereNotNull('exam_date')
            ->orderBy('exam_date')->orderBy('start_time')->orderBy('id')
            ->get();
    }

    /**
     * @param  Collection<int, ExamSubject>  $papers  from {@see datedPapers()}
     * @return Collection<int, ExamSubject>
     */
    public function forEnrollment(Collection $papers, StudentEnrollment $enrollment): Collection
    {
        $subjects = $this->candidates->subjectMap($enrollment);

        return $papers
            ->filter(fn (ExamSubject $paper): bool => $paper->school_class_id === $enrollment->school_class_id
                && array_key_exists($paper->subject_id, $subjects))
            ->values();
    }
}
