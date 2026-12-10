<?php

namespace App\Http\Requests\PublicSite;

use App\Http\Requests\Students\AdmissionApplicationRequest;
use Illuminate\Validation\Rule;

/**
 * The office admission form as an anonymous visitor sends it. The academic session comes from the circular.
 */
class PublicAdmissionRequest extends AdmissionApplicationRequest
{
    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        $rules = parent::rules();
        unset($rules['academic_session_id']);

        return array_merge($rules, [
            'circular_id' => ['required', 'integer'],
            'shift_id' => ['nullable', 'integer', Rule::exists('shifts', 'id')->where('is_active', true)],
            // No "already has an account" rule here: it would tell a stranger which addresses are registered.
            // The office is told when it approves the application.
            'applicant_email' => ['nullable', 'email:rfc', 'max:190'],
            'photo' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048'],
            'documents' => ['nullable', 'array', 'max:5'],
            'documents.*' => ['file', 'mimes:pdf,jpg,jpeg,png', 'max:5120'],
            'website' => ['prohibited'],
        ]);
    }
}
