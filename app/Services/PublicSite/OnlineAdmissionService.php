<?php

namespace App\Services\PublicSite;

use App\Enums\AdmissionSource;
use App\Enums\AdmissionStatus;
use App\Exceptions\DomainException;
use App\Models\AdmissionApplication;
use App\Models\AdmissionCircular;
use App\Services\Documents\DocumentService;
use App\Services\Mail\EmailService;
use App\Services\Students\StudentAdmissionService;
use App\Services\Website\PublicImages;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * The public online admission form (spec §15) and application tracking. The application itself is recorded by
 * the same service the office uses. Only a hash of the tracking code is stored.
 */
class OnlineAdmissionService
{
    public function __construct(
        private readonly StudentAdmissionService $admissions,
        private readonly DocumentService $documents,
        private readonly PublicImages $images,
        private readonly EmailService $emails,
    ) {}

    /**
     * A circular the website may show (active and not ended).
     */
    public function circular(int $id): AdmissionCircular
    {
        return AdmissionCircular::query()->current()->with(['classes.groups'])->findOrFail($id);
    }

    /**
     * @param  array<string, mixed>  $data  validated applicant fields plus circular_id
     * @param  list<UploadedFile>  $files
     * @return array{application_no: string, token: string}
     */
    public function submit(array $data, ?UploadedFile $photo, array $files): array
    {
        $circular = AdmissionCircular::query()->with('classes')->find((int) $data['circular_id']);

        if ($circular === null || ! $circular->isOpen()) {
            throw new DomainException(__('website.circular_closed'), 'circular_closed');
        }

        if (! $circular->classes->contains('id', (int) $data['school_class_id'])) {
            throw new DomainException(__('website.class_not_in_circular'), 'class_not_in_circular', 422);
        }

        $token = Str::random(40);
        $storedFiles = [];

        try {
            $application = DB::transaction(function () use ($data, $circular, $photo, $files, $token, &$storedFiles): AdmissionApplication {
                // The session always comes from the circular, never from the applicant.
                $application = $this->admissions->create(['academic_session_id' => $circular->academic_session_id] + $data, null, AdmissionSource::Online);

                $attributes = ['tracking_token' => hash('sha256', $token)];

                if ($photo !== null) {
                    $attributes['photo_path'] = $this->images->store($photo, 'students/applicants');
                    $storedFiles[] = ['public', $attributes['photo_path']];
                }

                $application->forceFill($attributes)->save();

                foreach ($files as $file) {
                    $document = $this->documents->store($application, $file, 'admission', null, null);
                    $storedFiles[] = [$document->disk, $document->path];
                }

                $this->sendReceipt($application, $circular, $token);

                return $application;
            });
        } catch (\Throwable $exception) {
            foreach ($storedFiles as [$disk, $path]) {
                Storage::disk($disk)->delete($path);
            }

            throw $exception;
        }

        return ['application_no' => $application->application_no, 'token' => $token];
    }

    /**
     * A wrong number or code is indistinguishable from "not found".
     */
    public function track(string $applicationNo, string $token): AdmissionApplication
    {
        $application = AdmissionApplication::query()->with('schoolClass')->where('application_no', $applicationNo)->first();
        $hash = $application !== null ? (string) $application->getAttribute('tracking_token') : '';

        if ($application === null || $hash === '' || $token === '' || ! hash_equals($hash, hash('sha256', $token))) {
            throw (new ModelNotFoundException)->setModel(AdmissionApplication::class);
        }

        return $application;
    }

    public function reviewNote(AdmissionApplication $application): ?string
    {
        // Notes written while reviewing are for the office; only the reason of a rejection is told.
        return $application->status === AdmissionStatus::Rejected ? $application->review_note : null;
    }

    /**
     * The e-mail carries no text typed by the applicant, so the form cannot be used to send someone a message
     * in the school's name.
     */
    private function sendReceipt(AdmissionApplication $application, AdmissionCircular $circular, string $token): void
    {
        $addresses = array_unique(array_map('strtolower', array_filter([$application->applicant_email, $application->guardian_email])));

        foreach ($addresses as $email) {
            $this->emails->queue('application_received', $email, null, app()->getLocale(), [
                'application_id' => $application->id,
                'circular_id' => $circular->id,
                'code' => Crypt::encryptString($token),
            ], $application);
        }
    }
}
