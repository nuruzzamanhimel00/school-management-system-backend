<?php

namespace App\Services\Academic;

use App\Enums\SessionStatus;
use App\Models\AcademicSession;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

class AcademicSessionService extends CatalogService
{
    /** @var list<string> */
    protected array $searchable = ['name'];

    /** @var list<string> */
    protected array $sortable = ['id', 'name', 'start_date', 'end_date'];

    protected string $defaultSort = '-start_date';

    /** @var array<string, string> */
    protected array $filterable = ['status' => 'status', 'is_current' => 'is_current'];

    protected function model(): string
    {
        return AcademicSession::class;
    }

    protected function noun(): string
    {
        return 'academic session';
    }

    protected function prepare(array $data): array
    {
        if (! empty($data['is_current'])) {
            $data['status'] = SessionStatus::Active->value;
        }

        return $data;
    }

    protected function afterSave(Model $model, array $data): void
    {
        assert($model instanceof AcademicSession);

        if ($model->is_current) {
            $this->clearOtherCurrent($model);
        }
    }

    protected function usage(Model $model): array
    {
        return $this->usedBy($model, [
            'online_exams' => ['academic_session_id', 'online exams'],
            'live_classes' => ['academic_session_id', 'live classes'],
            'admission_circulars' => ['academic_session_id', 'admission circulars'],
            'exams' => ['academic_session_id', 'exams'],
            'fee_structures' => ['academic_session_id', 'fee structures'],
            'fee_invoices' => ['academic_session_id', 'fee invoices'],
            'student_fee_overrides' => ['academic_session_id', 'student fee amounts'],
            'student_discounts' => ['academic_session_id', 'student discounts'],
            'lessons' => ['academic_session_id', 'lessons'],
            'homeworks' => ['academic_session_id', 'homework'],
            'class_teacher_assignments' => ['academic_session_id', 'class teachers'],
            'teacher_subject_assignments' => ['academic_session_id', 'teacher assignments'],
            'class_routines' => ['academic_session_id', 'routines'],
            'syllabi' => ['academic_session_id', 'syllabi'],
            'academic_calendar_events' => ['academic_session_id', 'calendar events'],
        ]);
    }

    protected function optionLabel(Model $model): array
    {
        return ['label' => (string) $model->getAttribute('name'), 'label_bn' => null];
    }

    /**
     * Make this the one current session (all others stop being current).
     */
    public function makeCurrent(AcademicSession $session): AcademicSession
    {
        DB::transaction(function () use ($session): void {
            $session->forceFill(['is_current' => true, 'status' => SessionStatus::Active])->save();
            $this->clearOtherCurrent($session);
        });

        $this->logger->log('academic', 'made_current', $session, "Session {$session->name} is now current");

        return $session->refresh();
    }

    private function clearOtherCurrent(AcademicSession $session): void
    {
        AcademicSession::query()->where('id', '!=', $session->id)->where('is_current', true)->update(['is_current' => false]);
    }
}
