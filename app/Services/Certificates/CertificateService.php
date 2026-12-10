<?php

namespace App\Services\Certificates;

use App\Enums\CertificateStatus;
use App\Enums\CertificateType;
use App\Enums\StudentStatus;
use App\Enums\TransferType;
use App\Exceptions\DomainException;
use App\Models\Certificate;
use App\Models\CertificateTemplate;
use App\Models\Student;
use App\Models\StudentTransfer;
use App\Models\User;
use App\Support\ActivityLogger;
use App\Support\NumberGenerator;
use App\Support\SettingsRepository;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Issuing and revoking student certificates. The wording is frozen into `data` at the moment of issue, so
 * later edits of a template or a student never change a certificate that was already handed out.
 */
class CertificateService
{
    public function __construct(
        private readonly NumberGenerator $numbers,
        private readonly SettingsRepository $settings,
        private readonly ActivityLogger $logger,
    ) {}

    /**
     * @param  array<string, mixed>  $filters
     * @return LengthAwarePaginator<int, Certificate>
     */
    public function paginate(array $filters, ?string $search, int $perPage): LengthAwarePaginator
    {
        $query = Certificate::query()->with('subject');

        foreach (['type', 'status'] as $column) {
            if (! empty($filters[$column])) {
                $query->where($column, $filters[$column]);
            }
        }

        if ($search !== null && $search !== '') {
            $query->where(fn (Builder $q) => $q->where('certificate_no', 'like', "%$search%")
                ->orWhere(fn (Builder $holder) => $holder->where('subject_type', (new Student)->getMorphClass())
                    ->whereIn('subject_id', Student::query()->withTrashed()->select('id')
                        ->where(fn (Builder $name) => $name->where('name', 'like', "%$search%")->orWhere('name_bn', 'like', "%$search%")))));
        }

        return $query->latest('id')->paginate($perPage);
    }

    public function find(int $id): Certificate
    {
        return Certificate::query()->findOrFail($id);
    }

    /**
     * The student's certificates that are still valid.
     *
     * @return Collection<int, Certificate>
     */
    public function issuedTo(Student $student): Collection
    {
        return $this->ofStudent($student)->latest('issued_date')->latest('id')->get();
    }

    public function issuedOne(Student $student, int $id): Certificate
    {
        return $this->ofStudent($student)->findOrFail($id);
    }

    /**
     * @param  array<string, mixed>  $data  certificate_template_id, subject_type, subject_id, issued_date, transfer_reason?, destination_school?, remarks?
     */
    public function issue(array $data, User $actor): Certificate
    {
        $template = CertificateTemplate::query()->findOrFail((int) $data['certificate_template_id']);
        $type = $template->type;

        if ($this->prefix($type) === null) {
            throw new DomainException(__('certificates.not_issuable'), 'template_not_issuable', 422);
        }

        if (! $template->is_active) {
            throw new DomainException(__('certificates.template_inactive'), 'template_inactive', 422);
        }

        if ($data['subject_type'] !== 'student') {
            throw new DomainException(__('certificates.students_only'), 'students_only', 422);
        }

        $certificate = DB::transaction(function () use ($data, $template, $type, $actor): Certificate {
            // Locking the student serialises issuing, so two requests cannot both create a TC.
            $student = Student::query()->lockForUpdate()->findOrFail((int) $data['subject_id']);
            $transfer = $type === CertificateType::TransferCertificate ? $this->outwardTransfer($student) : null;
            $issued = Carbon::parse((string) $data['issued_date']);
            $number = $this->number($type, $issued->year);
            $values = $this->values($student, $number, $issued, $data, $transfer);

            $certificate = Certificate::query()->create([
                'certificate_template_id' => $template->id,
                'type' => $type,
                'certificate_no' => $number,
                'subject_type' => $student->getMorphClass(),
                'subject_id' => $student->id,
                'issued_date' => $issued->toDateString(),
                'issued_by' => $actor->id,
                'data' => [
                    'title' => $template->title,
                    'title_bn' => $template->title_bn,
                    'body' => CertificatePlaceholders::render($template->body, $values['en']),
                    'body_bn' => $template->body_bn === null ? null : CertificatePlaceholders::render($template->body_bn, $values['bn']),
                    'signatory_title' => $template->signatory_title,
                    'holder' => ['name' => $student->name, 'name_bn' => $student->name_bn, 'id_no' => $student->student_uid],
                ],
                'status' => CertificateStatus::Issued,
            ]);

            $transfer?->forceFill(['certificate_id' => $certificate->id])->save();

            return $certificate;
        });

        $this->logger->log('certificates', 'issued', $certificate, "Issued certificate {$certificate->certificate_no}");

        return $certificate;
    }

    public function revoke(Certificate $certificate, string $reason): Certificate
    {
        if ($certificate->status === CertificateStatus::Revoked) {
            throw new DomainException(__('certificates.already_revoked'), 'already_revoked');
        }

        DB::transaction(function () use ($certificate, $reason): void {
            $certificate->forceFill(['status' => CertificateStatus::Revoked, 'revoked_reason' => $reason, 'revoked_at' => now()])->save();
            StudentTransfer::query()->where('certificate_id', $certificate->id)->update(['certificate_id' => null]);
        });

        $this->logger->log('certificates', 'revoked', $certificate, "Revoked certificate {$certificate->certificate_no}", ['reason' => $reason]);

        return $certificate;
    }

    /**
     * The number prefix of a certificate type; null for ID card templates, which are never issued.
     */
    private function prefix(CertificateType $type): ?string
    {
        return match ($type) {
            CertificateType::Testimonial => 'TST',
            CertificateType::TransferCertificate => 'TC',
            CertificateType::CharacterCertificate => 'CHR',
            CertificateType::StudentIdCard, CertificateType::TeacherIdCard => null,
        };
    }

    /**
     * @return Builder<Certificate>
     */
    private function ofStudent(Student $student): Builder
    {
        return Certificate::query()
            ->where('subject_type', $student->getMorphClass())
            ->where('subject_id', $student->id)
            ->where('status', CertificateStatus::Issued);
    }

    private function outwardTransfer(Student $student): StudentTransfer
    {
        $transfer = $student->status === StudentStatus::Transferred
            ? $student->transfers()->where('type', TransferType::Out)->first()
            : null;

        if ($transfer === null) {
            throw new DomainException(__('certificates.student_not_transferred'), 'student_not_transferred', 422);
        }

        if ($this->ofStudent($student)->where('type', CertificateType::TransferCertificate)->exists()) {
            throw new DomainException(__('certificates.certificate_exists'), 'certificate_exists');
        }

        return $transfer;
    }

    private function number(CertificateType $type, int $year): string
    {
        do {
            $number = $this->numbers->format("certificate_{$type->value}", (string) $this->prefix($type), (string) $year);
        } while (Certificate::query()->where('certificate_no', $number)->exists());

        return $number;
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array{en: array<string, string>, bn: array<string, string>}
     */
    private function values(Student $student, string $number, Carbon $issued, array $data, ?StudentTransfer $transfer): array
    {
        $enrollment = $student->enrollments()->with(['schoolClass', 'section', 'academicSession'])->first();
        $format = match ($this->settings->get('general', 'date_format')) {
            'YYYY-MM-DD' => 'Y-m-d',
            'MM/DD/YYYY' => 'm/d/Y',
            default => 'd/m/Y',
        };
        $school = (string) ($this->settings->get('institution', 'name') ?: config('app.name'));

        $values = [
            'name' => $student->name,
            'father_name' => $student->father_name,
            'mother_name' => $student->mother_name,
            'student_uid' => $student->student_uid,
            'admission_no' => $student->admission_no,
            'date_of_birth' => $student->date_of_birth->format($format),
            'class' => $enrollment?->schoolClass->name,
            'section' => $enrollment?->section->name,
            'roll_no' => $enrollment === null ? null : (string) $enrollment->roll_no,
            'session' => $enrollment?->academicSession->name,
            'institution_name' => $school,
            'certificate_no' => $number,
            'issued_date' => $issued->format($format),
            'remarks' => $data['remarks'] ?? null,
            'transfer_date' => $transfer?->transfer_date->format($format),
            'destination_school' => $data['destination_school'] ?? $transfer?->destination_school,
            'transfer_reason' => $data['transfer_reason'] ?? $transfer?->reason,
        ];

        $filled = fn (array $set): array => array_map(fn (mixed $v): string => $v === null || $v === '' ? '—' : (string) $v, $set);
        $en = $filled($values);
        $bn = $filled(array_merge($values, [
            'name' => $student->name_bn ?: $student->name,
            'class' => $enrollment?->schoolClass->name_bn ?: $enrollment?->schoolClass->name,
            'institution_name' => (string) ($this->settings->get('institution', 'name_bn') ?: $school),
        ]));

        return ['en' => $en, 'bn' => $bn];
    }
}
