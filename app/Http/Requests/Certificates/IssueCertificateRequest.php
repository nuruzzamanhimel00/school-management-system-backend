<?php

namespace App\Http\Requests\Certificates;

use Illuminate\Foundation\Http\FormRequest;

class IssueCertificateRequest extends FormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'certificate_template_id' => ['required', 'integer', 'exists:certificate_templates,id'],
            'subject_type' => ['required', 'in:student,teacher'],
            'subject_id' => ['required', 'integer', 'exists:students,id,deleted_at,NULL'],
            'issued_date' => ['required', 'date_format:Y-m-d'],
            'transfer_reason' => ['nullable', 'string', 'max:300'],
            'destination_school' => ['nullable', 'string', 'max:200'],
            'remarks' => ['nullable', 'string', 'max:300'],
        ];
    }
}
